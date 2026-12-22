<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Enums\ZipPartState;
use App\Enums\ZipVariant;
use App\Jobs\BuildZipPart;
use App\Models\Photo;
use App\Models\Preview;
use App\Models\ZipPart;
use App\Storage\PreviewStore;
use App\Storage\PreviewStoreUnavailable;
use App\Zip\ArchiveNames;
use App\Zip\PlannedPart;
use App\Zip\ZipOffer;
use App\Zip\ZipPartBuilder;
use App\Zip\ZipPlanner;
use App\Zip\ZipReconciler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;
use UnexpectedValueException;
use ZipArchive;

/**
 * WS2: ZIP iš web dydžio variantų. Saugykla atmintyje, peržiūros aplanke, ZIP tikras.
 */
class ZipWebSizeTest extends TestCase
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

    public function test_the_web_part_holds_the_stored_web_files_under_jpg_names(): void
    {
        $heic = $this->withWebSize($this->uploaded('Ceremonija/Žiedai.heic', 3000), 'small-heic');
        $jpeg = $this->withWebSize($this->uploaded('b.JPEG', 2000), 'small-jpeg');
        $this->settle();

        $building = app(ZipReconciler::class)->reconcile($this->album->refresh());

        // Originalų dalis statoma pirma.
        $this->assertSame([ZipVariant::Original, ZipVariant::Web], $building->pluck('variant')->all());
        $web = $building->last();
        $this->assertStringEndsWith('-web.zip', $web->key);

        app(ZipPartBuilder::class)->build($web);

        $this->assertSame(ZipPartState::Ready, $web->refresh()->state);
        $zip = $this->originals->contents[$web->key];
        $this->assertSame($web->bytes, strlen($zip));
        $this->assertSame(
            ['Ceremonija/Žiedai.jpg' => $this->contentsHash($heic), 'b.JPEG' => $this->contentsHash($jpeg)],
            $this->unzipped($zip),
        );

        // Pasiūlymas skiria rūšis: web dalis paruošta, originalų – dar ne.
        $this->assertSame($web->id, app(ZipOffer::class)->of($this->album, ZipVariant::Web)[0]['part']?->id);
        $this->assertNull(app(ZipOffer::class)->of($this->album)[0]['part']);
        $this->assertCount(1, app(ZipReconciler::class)->reconcile($this->album));
    }

    public function test_a_guest_chooses_web_size_and_downloads_it_under_a_web_name(): void
    {
        $this->withWebSize($this->uploaded('a.jpg'), 'small');
        $web = $this->webRow();
        app(ZipPartBuilder::class)->build($web);
        $address = ['photographer' => 'jonas', 'gallery' => $this->album->slug];
        $page = route('gallery.zip', $address);
        $part = route('gallery.zip.download', $address + ['part' => $web->id, 'size' => 'web']);

        $this->get($page)->assertOk()
            ->assertSee('href="'.$page.'?size=web"', false)
            ->assertDontSee($part, false);
        $this->get($page.'?size=web')->assertOk()
            ->assertSee('href="'.$part.'"', false)
            ->assertSeeInOrder(['href="'.$page.'?size=web"', 'aria-current="page"'], false);
        $this->assertStringContainsString('name='.$this->album->slug.'-web.zip', (string) $this->get($part)->headers->get('Location'));

        // Be ?size ta pati eilutė originalų sąraše nerandama: grąžina į sąrašą.
        $this->get(route('gallery.zip.download', $address + ['part' => $web->id]))->assertRedirect($page);
    }

    public function test_a_stale_web_part_returns_to_the_web_list_and_a_view_only_guest_to_the_gallery(): void
    {
        $this->withWebSize($this->uploaded('a.jpg'), 'small');
        $address = ['photographer' => 'jonas', 'gallery' => $this->album->slug];
        $page = route('gallery.zip', $address);

        $this->get(route('gallery.zip.download', $address + ['part' => strtolower((string) Str::ulid()), 'size' => 'web']))
            ->assertRedirect($page.'?size=web');

        $this->album->forceFill([
            'access_mode' => AccessMode::Temporary,
            'temp_password_hash' => Hash::make('rodyti'),
            'temp_password_expires_at' => now()->addDay(),
        ])->save();
        $gallery = route('gallery.show', $address);

        $this->get($page.'?size=web')->assertRedirect($gallery);
        $this->post($gallery, ['password' => 'rodyti'])->assertRedirect($gallery);
    }

    public function test_the_size_choice_is_absent_until_every_visible_photo_has_the_web_size(): void
    {
        $this->uploaded('a.jpg');
        $this->settle();
        $page = route('gallery.zip', ['photographer' => 'jonas', 'gallery' => $this->album->slug]);

        // Adresas su ?size=web puslapyje lieka (kalbos forma grąžina į jį), todėl tikrinama, kad nėra paties pasirinkimo.
        $this->get($page.'?size=web')->assertOk()
            ->assertDontSee('gallery__sizes', false)
            ->assertSee(__('ftdsk.gallery.zip.single'));
    }

    public function test_a_web_part_is_queued_only_when_no_original_part_is_waiting(): void
    {
        $this->withWebSize($this->uploaded('a.jpg'), 'small');
        $this->settle();

        $this->artisan('ftdsk:reconcile-zips')->assertSuccessful();
        $original = ZipPart::query()->where('variant', ZipVariant::Original)->sole();
        Queue::assertPushed(BuildZipPart::class, 1);
        Queue::assertPushed(BuildZipPart::class, fn (BuildZipPart $job) => $job->partId === $original->id);

        app(ZipPartBuilder::class)->build($original);
        $this->artisan('ftdsk:reconcile-zips')->assertSuccessful();

        $web = ZipPart::query()->where('variant', ZipVariant::Web)->sole();
        Queue::assertPushed(BuildZipPart::class, 2);
        Queue::assertPushed(BuildZipPart::class, fn (BuildZipPart $job) => $job->partId === $web->id);
    }

    public function test_there_is_no_web_part_while_a_visible_photo_lacks_the_web_size(): void
    {
        $this->withWebSize($this->uploaded('a.jpg'), 'small');
        $this->uploaded('senas.jpg');
        $this->settle();

        $this->assertSame([], app(ZipPlanner::class)->plan($this->album, ZipVariant::Web));
        $this->assertSame([ZipVariant::Original], app(ZipReconciler::class)->reconcile($this->album->refresh())->pluck('variant')->all());
    }

    public function test_a_replaced_web_size_makes_the_web_part_stale_and_keeps_the_original_one(): void
    {
        $photo = $this->withWebSize($this->uploaded('a.jpg'), 'small');
        $this->settle();
        app(ZipReconciler::class)->reconcile($this->album->refresh())
            ->each(fn (ZipPart $part) => app(ZipPartBuilder::class)->build($part));

        $this->withWebSize($photo, 'smaller');
        app(ZipReconciler::class)->reconcile($this->album);

        $states = ZipPart::query()->orderBy('variant')->orderBy('created_at')->get()
            ->map(fn (ZipPart $part) => $part->variant->value.' '.$part->state->value)->sort()->values()->all();
        $this->assertSame(['original ready', 'web building', 'web stale'], $states);
    }

    public function test_a_web_file_that_is_not_the_stored_one_is_not_packed(): void
    {
        $photo = $this->withWebSize($this->uploaded('a.jpg'), 'small');
        $row = $this->webRow();
        $key = $photo->previews()->where('variant', 'web')->firstOrFail()->key;

        app(PreviewStore::class)->put($key, 'SMALL', 'image/jpeg');
        $this->assertThrows(fn () => app(ZipPartBuilder::class)->build($row), UnexpectedValueException::class);

        // Trumpesnis, nei įrašyta: skaitymas nutrūko, verta bandyti dar.
        app(PreviewStore::class)->put($key, 'sm', 'image/jpeg');
        $this->assertThrows(fn () => app(ZipPartBuilder::class)->build($row), PreviewStoreUnavailable::class);

        $this->assertSame(ZipPartState::Building, $row->refresh()->state);
        $this->assertArrayNotHasKey($row->key, $this->originals->contents);
    }

    public function test_an_invisible_photo_keeps_its_name_but_takes_no_place_in_a_web_part(): void
    {
        $first = $this->withWebSize($this->uploaded('a.heic'), 'one');
        $second = $this->withWebSize($this->uploaded('a.jpg'), 'two');
        $first->forceFill(['width' => 0])->save();

        $parts = app(ZipPlanner::class)->plan($this->album->refresh(), ZipVariant::Web);

        $this->assertSame(
            [['a (2).jpg']],
            array_map(fn (PlannedPart $part) => array_column($part->files, 'name'), $parts),
        );
        $this->assertSame($second->id, $parts[0]->files[0]->photoId);
    }

    public function test_only_a_different_type_changes_the_extension(): void
    {
        $names = new ArchiveNames;

        $this->assertSame('IMG.JPG', $names->nameFor('IMG.JPG', 'jpg'));
        $this->assertSame('kita.jpg', $names->nameFor('kita.png', 'jpg'));
        $this->assertSame('be-pletinio.jpg', $names->nameFor('be-pletinio', 'jpg'));
        $this->assertSame('IMG (2).jpg', $names->nameFor('IMG.heic', 'jpg'));
    }

    private function settle(): void
    {
        $this->travel((int) config('ftdsk.publication.quiet_minutes'))->minutes();
    }

    private function webRow(): ZipPart
    {
        $this->settle();

        return app(ZipReconciler::class)->reconcile($this->album->refresh())
            ->firstOrFail(fn (ZipPart $part) => $part->variant === ZipVariant::Web);
    }

    private function withWebSize(Photo $photo, string $contents): Photo
    {
        $key = Photo::previewKey($this->album->id, $photo->id, 'web', substr(hash('sha256', $contents), 0, 16), 'jpg');
        app(PreviewStore::class)->put($key, $contents, 'image/jpeg');

        $preview = Preview::query()->where('photo_id', $photo->id)->where('variant', 'web')->first() ?? new Preview;
        $preview->photo_id = $photo->id;
        $preview->variant = 'web';
        $preview->key = $key;
        $preview->bytes = strlen($contents);
        $preview->save();

        return $photo;
    }

    private function contentsHash(Photo $photo): string
    {
        $key = $photo->previews()->where('variant', 'web')->firstOrFail()->key;

        return hash('sha256', app(PreviewStore::class)->read($key));
    }

    /**
     * @return array<string, string> vardas => turinio SHA-256
     */
    private function unzipped(string $bytes): array
    {
        $file = tmpfile();
        fwrite($file, $bytes);
        fflush($file);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open(stream_get_meta_data($file)['uri']));

        $contents = [];

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $contents[(string) $zip->getNameIndex($index)] = hash('sha256', (string) $zip->getFromIndex($index));
        }

        $zip->close();
        fclose($file);

        return $contents;
    }
}
