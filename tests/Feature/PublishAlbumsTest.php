<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Album;
use App\Models\Photo;
use App\Processing\ProcessingResult;
use App\Services\AlbumCreator;
use App\Services\AlbumPublisher;
use App\Services\PhotoTransitions;
use App\Uploads\DeclaredFile;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * B-02, PR 4: galerija skelbiama pati, kai įkėlimas ir apdorojimas baigėsi (D-074), ir tik paskyrai su adresu ir paštu (D-073).
 */
class PublishAlbumsTest extends TestCase
{
    use RefreshDatabase;

    private string $device;

    private Account $account;

    private Album $album;

    private PhotoTransitions $transitions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-23 12:00:00');

        $this->device = $this->signIn();
        $this->account = $this->accountOf($this->device);
        $this->account->slug = 'jonas';
        $this->account->email = 'jonas@example.com';
        $this->account->save();

        $this->transitions = app(PhotoTransitions::class);
        $this->album = app(AlbumCreator::class)->createDraft($this->account, 'Vestuvės');
    }

    public function test_a_finished_album_is_published_only_after_the_quiet_period(): void
    {
        $this->ready('a.jpg');

        $this->assertSame(0, $this->publish(), 'Naujausia veikla dar per šviežia: gali ateiti kita porcija.');
        $this->assertNull($this->album->fresh()->published_at);

        $this->travel(119)->seconds();
        $this->assertSame(0, $this->publish(), 'Ribos dar nepasiekė: 1 min. 59 s < 2 min.');

        $this->travel(1)->seconds();
        $this->assertSame(1, $this->publish(), 'Lygiai po 2 min. jau galima.');
        $this->assertTrue(now()->equalTo($this->album->fresh()->published_at));
    }

    public function test_a_published_album_keeps_its_first_publication_time(): void
    {
        $this->ready('a.jpg');
        $this->travel(3)->minutes();
        $this->publish();
        $first = $this->album->fresh()->published_at;

        $this->travel(10)->minutes();

        $this->assertSame(0, $this->publish());
        $this->assertTrue($first->equalTo($this->album->fresh()->published_at));
    }

    public function test_an_album_with_photos_still_uploading_is_not_published(): void
    {
        $this->ready('a.jpg');
        $this->transitions->startUpload($this->album, new DeclaredFile('b.jpg', 1000), now()->addHour());

        $this->travel(30)->minutes();

        $this->assertSame(0, $this->publish());
    }

    public function test_an_album_with_photos_still_processing_is_not_published(): void
    {
        $this->ready('a.jpg');
        $this->accepted('b.jpg');

        $this->travel(30)->minutes();

        $this->assertSame(0, $this->publish());
    }

    public function test_an_album_without_a_ready_photo_is_not_published(): void
    {
        $this->transitions->failProcessing($this->accepted('a.jpg'), 'broken');

        $this->travel(30)->minutes();

        $this->assertSame(0, $this->publish());
    }

    public function test_an_account_without_an_address_or_an_email_cannot_publish(): void
    {
        $this->ready('a.jpg');
        $this->travel(3)->minutes();

        $this->account->forceFill(['slug' => null])->save();
        $this->assertSame(0, $this->publish());

        $this->account->forceFill(['slug' => 'jonas', 'email' => null])->save();
        $this->assertSame(0, $this->publish());

        $this->account->forceFill(['email' => 'jonas@example.com'])->save();
        $this->assertSame(1, $this->publish());
    }

    public function test_a_trashed_album_is_not_published(): void
    {
        $this->ready('a.jpg');
        $this->travel(3)->minutes();
        $this->album->forceFill(['trashed_at' => now()])->save();

        $this->assertSame(0, $this->publish());
    }

    public function test_only_the_given_accounts_albums_are_published_when_one_is_named(): void
    {
        $this->ready('a.jpg');
        $other = $this->accountOf($this->signIn());
        $other->forceFill(['slug' => 'ona', 'email' => 'ona@example.com'])->save();
        $otherAlbum = app(AlbumCreator::class)->createDraft($other, 'Krikštynos');
        $this->ready('b.jpg', $otherAlbum);
        $this->travel(3)->minutes();

        $this->assertSame(1, app(AlbumPublisher::class)->publishFinished($this->account));
        $this->assertNotNull($this->album->fresh()->published_at);
        $this->assertNull($otherAlbum->fresh()->published_at);
    }

    public function test_without_a_named_account_the_finished_albums_of_every_account_are_published(): void
    {
        $this->ready('a.jpg');
        $other = $this->accountOf($this->signIn());
        $other->forceFill(['slug' => 'ona', 'email' => 'ona@example.com'])->save();
        $otherAlbum = app(AlbumCreator::class)->createDraft($other, 'Krikštynos');
        $this->ready('b.jpg', $otherAlbum);
        $this->travel(3)->minutes();

        $this->assertSame(2, $this->publish());
        $this->assertNotNull($this->album->fresh()->published_at);
        $this->assertNotNull($otherAlbum->fresh()->published_at);
        $this->assertSame(0, $this->publish());
    }

    public function test_the_command_publishes_and_is_scheduled(): void
    {
        $this->ready('a.jpg');
        $this->travel(3)->minutes();

        $this->artisan('ftdsk:publish-albums')->expectsOutput('published: 1')->assertSuccessful();
    }

    public function test_the_command_runs_every_configured_number_of_minutes_and_cannot_block_itself_for_a_day(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command, 'ftdsk:publish-albums'));

        $this->assertNotNull($event);
        $this->assertSame('*/'.config('ftdsk.publication.check_every_minutes').' * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertSame(10, $event->expiresAt);
    }

    public function test_a_failed_photo_does_not_hold_back_the_publication_of_the_ready_ones(): void
    {
        $this->ready('a.jpg');
        $this->transitions->failProcessing($this->accepted('b.jpg'), 'sugadintas failas');
        $this->travel(3)->minutes();

        $this->assertSame(1, $this->publish());
    }

    // ------------------------------------------------------------ el. paštas

    public function test_the_albums_page_asks_for_an_email_until_one_is_given(): void
    {
        $this->account->forceFill(['email' => null])->save();

        $this->asDevice($this->device)->get(route('app.albums'))
            ->assertOk()
            ->assertSee(__('ftdsk.email.label'));

        $this->account->forceFill(['email' => 'jonas@example.com'])->save();

        $this->asDevice($this->device)->get(route('app.albums'))
            ->assertOk()
            ->assertDontSee(__('ftdsk.email.label'));
    }

    public function test_giving_an_email_saves_it_in_lower_case_and_publishes_finished_albums_at_once(): void
    {
        $this->account->forceFill(['email' => null])->save();
        $this->ready('a.jpg');
        $this->travel(3)->minutes();

        $this->asDevice($this->device)
            ->post(route('app.account.email'), ['email' => '  Jonas@Example.COM '])
            ->assertRedirect(route('app.albums'));

        $this->assertSame('jonas@example.com', $this->account->fresh()->email);
        $this->assertNotNull($this->album->fresh()->published_at);
    }

    public function test_a_bad_or_taken_email_is_refused(): void
    {
        $this->account->forceFill(['email' => null])->save();
        $this->accountOf($this->signIn())->forceFill(['email' => 'ona@example.com'])->save();

        foreach (['', 'not-an-email', 'ona@example.com', ['a@example.com'], str_repeat('a', 250).'@example.com'] as $email) {
            $this->asDevice($this->device)
                ->from(route('app.albums'))
                ->post(route('app.account.email'), ['email' => $email])
                ->assertRedirect(route('app.albums'))
                ->assertSessionHasErrors('email');
        }

        $this->assertNull($this->account->fresh()->email);
    }

    public function test_the_error_messages_are_the_lithuanian_ones(): void
    {
        $this->account->forceFill(['email' => null])->save();
        $this->accountOf($this->signIn())->forceFill(['email' => 'ona@example.com'])->save();

        $this->asDevice($this->device)->from(route('app.albums'))
            ->post(route('app.account.email'), ['email' => 'ona@example.com'])
            ->assertSessionHasErrors(['email' => __('ftdsk.email.taken')]);

        $this->asDevice($this->device)->from(route('app.albums'))
            ->post(route('app.account.email'), ['email' => 'bloga'])
            ->assertSessionHasErrors(['email' => __('ftdsk.email.invalid')]);
    }

    public function test_an_email_that_is_already_set_cannot_be_replaced_here(): void
    {
        $this->asDevice($this->device)
            ->post(route('app.account.email'), ['email' => 'kitas@example.com'])
            ->assertStatus(409);

        $this->assertSame('jonas@example.com', $this->account->fresh()->email);
    }

    public function test_the_email_route_requires_a_connected_device(): void
    {
        $this->asNewBrowser()
            ->post(route('app.account.email'), ['email' => 'jonas@example.com'])
            ->assertUnauthorized();
    }

    public function test_the_albums_list_marks_published_albums(): void
    {
        $this->ready('a.jpg');
        $this->travel(3)->minutes();

        $this->asDevice($this->device)->get(route('app.albums'))
            ->assertDontSee(__('ftdsk.albums.published'));

        $this->publish();

        $this->asDevice($this->device)->get(route('app.albums'))
            ->assertSee(__('ftdsk.albums.published'));
    }

    // ------------------------------------------------------------ pagalbinės

    private function publish(): int
    {
        return app(AlbumPublisher::class)->publishFinished();
    }

    private function accepted(string $name, ?Album $album = null): Photo
    {
        $photo = $this->transitions->startUpload($album ?? $this->album, new DeclaredFile($name, 1000), now()->addHour());
        $this->originals->put($photo->original_key, 1000);

        return $this->transitions->verifyUpload($photo);
    }

    private function ready(string $name, ?Album $album = null): Photo
    {
        return $this->transitions->markReady(
            $this->accepted($name, $album),
            new ProcessingResult('1c291ca3', str_repeat('ab', 32), 6000, 4000, '#807a4e', []),
        );
    }
}
