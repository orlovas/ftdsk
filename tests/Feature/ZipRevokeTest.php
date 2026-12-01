<?php

namespace Tests\Feature;

use App\Enums\ZipPartState;
use App\Models\ZipPart;
use App\Zip\ZipPartBuilder;
use App\Zip\ZipPartTransitions;
use App\Zip\ZipReconciler;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * B-02, PR 5 (5d): išsaugotas nuolatinis slaptažodis atšaukia ZIP dalis (D-129).
 */
class ZipRevokeTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGallery();
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();
        parent::tearDown();
    }

    public function test_saving_a_password_deletes_every_part_and_leaves_the_objects_in_storage(): void
    {
        config(['ftdsk.zip.max_files' => 1]);
        [$ready, $building, $stale] = $this->parts(['a.jpg', 'b.jpg', 'c.jpg']);
        app(ZipPartBuilder::class)->build($ready);
        app(ZipPartTransitions::class)->markStale($stale);
        $other = $this->publishedAlbum('Krikštynos');
        $foreign = $ready->refresh()->replicate();
        $foreign->album_id = $other->id;
        $foreign->save();

        $this->save(['mode' => 'password', 'password' => 'bandymas']);

        $this->assertSame(1, $this->epoch());
        $this->assertSame(
            [ZipPartState::Deleted, ZipPartState::Deleted, ZipPartState::Deleted],
            [$ready->refresh()->state, $building->refresh()->state, $stale->refresh()->state],
        );
        $this->assertSame($ready->bytes, $this->originals->size($ready->key));
        $this->assertSame([0, ZipPartState::Ready], [(int) $other->refresh()->epoch, $foreign->refresh()->state]);

        // Tas pats slaptažodis, išsaugotas dar kartą, – vėl keitimas.
        $this->save(['mode' => 'password', 'password' => 'bandymas']);

        $this->assertSame(2, $this->epoch());
    }

    public function test_other_saves_do_not_revoke(): void
    {
        $this->save(['mode' => 'password', 'password' => 'bandymas']);
        [$part] = $this->parts(['a.jpg']);

        $this->save(['mode' => 'password', 'password' => '']);
        $this->save(['mode' => 'open']);
        $this->save(['mode' => 'closed']);
        $this->save(['mode' => 'temporary', 'temporary_password' => 'parodymui', 'temporary_days' => '7']);
        $this->asDevice($this->ownerDevice)->post($this->action(), ['mode' => 'password', 'password' => 'abc'])
            ->assertSessionHasErrors('password');

        $this->assertSame(1, $this->epoch());
        $this->assertSame(ZipPartState::Building, $part->refresh()->state);
    }

    public function test_after_the_revocation_new_parts_reuse_the_stored_object(): void
    {
        $this->uploaded('a.jpg');
        $this->settle();
        $old = $this->reconcile()->sole();
        app(ZipPartBuilder::class)->build($old);
        $uploadedChunks = $this->originals->zipChunks;

        $this->save(['mode' => 'password', 'password' => 'bandymas']);
        $new = $this->reconcile()->sole();
        app(ZipPartBuilder::class)->build($new);

        $this->assertSame([1, $old->key, ZipPartState::Ready], [$new->refresh()->epoch, $new->key, $new->state]);
        $this->assertSame($uploadedChunks, $this->originals->zipChunks);
        $this->assertSame(ZipPartState::Deleted, $old->refresh()->state);
    }

    public function test_a_build_that_ends_after_the_password_change_does_not_make_the_part_ready(): void
    {
        $this->uploaded('a.jpg');
        $this->settle();
        $part = $this->reconcile()->sole();
        $this->originals->beforeZipStored = fn () => app(ZipPartTransitions::class)->revoke($this->album);

        app(ZipPartBuilder::class)->build($part);

        $this->assertSame(ZipPartState::Deleted, $part->refresh()->state);
    }

    /** Paskyra pirma: kitaip PostgreSQL galima abipusė aklavietė su failo priėmimu (SQLite jos neparodytų). */
    public function test_the_account_is_locked_before_the_album_is_written(): void
    {
        $outside = DB::transactionLevel();
        $inside = [];
        DB::listen(function (QueryExecuted $query) use ($outside, &$inside): void {
            if (DB::transactionLevel() > $outside) {
                $inside[] = $query->sql;
            }
        });

        $this->save(['mode' => 'password', 'password' => 'bandymas']);

        $this->assertStringContainsString('from "accounts"', $inside[0]);
    }

    /**
     * @param  list<string>  $names
     * @return list<ZipPart> su „max_files“ = 1 – po dalį kiekvienam vardui, kitaip viena
     */
    private function parts(array $names): array
    {
        foreach ($names as $name) {
            $this->uploaded($name);
        }

        $this->settle();

        return array_values($this->reconcile()->all());
    }

    private function settle(): void
    {
        $this->travel((int) config('ftdsk.publication.quiet_minutes'))->minutes();
    }

    /**
     * @return Collection<int, ZipPart>
     */
    private function reconcile(): Collection
    {
        return app(ZipReconciler::class)->reconcile($this->album);
    }

    private function epoch(): int
    {
        return (int) $this->album->refresh()->epoch;
    }

    private function action(): string
    {
        return route('app.albums.access.update', ['album' => $this->album->id]);
    }

    /**
     * @param  array<string, string>  $data
     */
    private function save(array $data): void
    {
        $this->asDevice($this->ownerDevice)->post($this->action(), $data)->assertSessionHasNoErrors();
    }
}
