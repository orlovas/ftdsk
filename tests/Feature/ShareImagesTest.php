<?php

namespace Tests\Feature;

use App\Jobs\PrepareShareImages;
use App\Models\Photo;
use App\Models\Preview;
use App\Processing\ShareRenderer;
use App\Services\AlbumPublisher;
use App\Services\ShareImages;
use App\Storage\PreviewStore;
use App\Storage\PreviewStoreUnavailable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;
use UnexpectedValueException;

/**
 * Nuorodos paveikslai: kada ir iš ko jie daromi. Patys taškai – tests/Integration/ShareRendererTest (libvips).
 */
class ShareImagesTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    /** @var list<array{string, string|null}> ką gavo atvaizdavimas: view baitai ir užrašo failas */
    public array $rendered = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpGallery();
        $this->app->instance(ShareRenderer::class, new class($this) implements ShareRenderer
        {
            public function __construct(private readonly ShareImagesTest $test) {}

            public function render(string $view, ?string $label): string
            {
                $this->test->rendered[] = [$view, $label === null ? null : basename($label)];

                return 'jpeg '.count($this->test->rendered);
            }
        });
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    /** Nuotrauka, kurios „view“ saugykloje atitinka savo eilutę – kaip tikrai apdorota. */
    private function cover(string $name): Photo
    {
        $photo = $this->ready($name);
        $contents = 'view of '.$name;
        $preview = $photo->previews->firstWhere('variant', 'view');
        $preview->key = Photo::previewKey($this->album->id, $photo->id, 'view', substr(hash('sha256', $contents), 0, 16), 'jpg');
        $preview->bytes = strlen($contents);
        $preview->save();
        app(PreviewStore::class)->put($preview->key, $contents, 'image/jpeg');

        return $photo;
    }

    /**
     * @return list<string>
     */
    private function shareVariantsOf(Photo $photo): array
    {
        return Preview::query()->where('photo_id', $photo->id)->where('variant', 'like', 'share%')->orderBy('variant')->pluck('variant')->all();
    }

    private function prepare(): void
    {
        app(ShareImages::class)->prepare($this->album->fresh());
    }

    public function test_the_first_visible_photo_gets_a_clear_and_a_locked_image_in_the_account_language(): void
    {
        $first = $this->cover('a.jpg');
        $second = $this->cover('b.jpg');

        $this->prepare();

        $this->assertSame([['view of a.jpg', null], ['view of a.jpg', 'locked-lt.png']], $this->rendered);
        $this->assertSame(['share', 'share-locked-lt'], $this->shareVariantsOf($first));
        $this->assertSame([], $this->shareVariantsOf($second));
        $open = Preview::query()->where(['photo_id' => $first->id, 'variant' => 'share'])->sole();
        $this->assertSame('jpeg 1', app(PreviewStore::class)->read($open->key));

        $this->prepare();
        $this->assertCount(2, $this->rendered, 'Jau paruošti nedaromi iš naujo.');
    }

    public function test_a_chosen_cover_and_a_new_language_get_what_they_miss(): void
    {
        $this->cover('a.jpg');
        $chosen = $this->cover('b.jpg');
        $this->album->forceFill(['cover_photo_id' => $chosen->id])->save();
        $this->prepare();
        $this->assertSame(['share', 'share-locked-lt'], $this->shareVariantsOf($chosen));

        $this->account->forceFill(['locale' => 'en'])->save();
        $this->rendered = [];
        $this->prepare();

        $this->assertSame([['view of b.jpg', 'locked-en.png']], $this->rendered);
        $this->assertSame(['share', 'share-locked-en', 'share-locked-lt'], $this->shareVariantsOf($chosen));
    }

    public function test_every_language_has_its_label_file(): void
    {
        foreach (array_keys((array) config('ftdsk.locales')) as $locale) {
            $this->assertFileExists(resource_path('share/locked-'.$locale.'.png'));
            $this->assertFileExists(public_path('img/share/empty-'.$locale.'.png'));
        }
    }

    public function test_a_view_that_is_not_the_stored_one_makes_nothing(): void
    {
        $photo = $this->cover('a.jpg');
        $key = $photo->previews()->where('variant', 'view')->sole()->key;

        // Trumpesnis – saugyklos sutrikimas, kitoks – sugadintas failas.
        foreach (['view of a.j' => PreviewStoreUnavailable::class, 'VIEW of a.jpg' => UnexpectedValueException::class] as $contents => $expected) {
            app(PreviewStore::class)->put($key, $contents, 'image/jpeg');

            try {
                $this->prepare();
                $this->fail('Turėjo būti atmesta.');
            } catch (PreviewStoreUnavailable|UnexpectedValueException $failure) {
                $this->assertInstanceOf($expected, $failure);
            }
        }

        $this->assertSame([], $this->rendered);
        $this->assertSame([], $this->shareVariantsOf($photo));
    }

    public function test_an_album_without_photos_needs_nothing(): void
    {
        $this->prepare();

        $this->assertSame([], $this->rendered);
    }

    public function test_the_command_queues_only_what_is_missing_and_not_again_until_later(): void
    {
        Queue::fake();
        $this->cover('a.jpg');
        $hidden = $this->publishedAlbum('Be nuotraukų');

        $this->artisan('ftdsk:prepare-share-images')->expectsOutput('queued: 1');
        $this->artisan('ftdsk:prepare-share-images')->expectsOutput('queued: 0');

        Queue::assertPushedOn('backfill', PrepareShareImages::class, fn (PrepareShareImages $job) => $job->albumId === $this->album->id && $job->connection === 'database');
        Queue::assertNotPushed(PrepareShareImages::class, fn (PrepareShareImages $job) => $job->albumId === $hidden->id);

        $this->travel((int) config('ftdsk.share_image.retry_after_seconds') + 1)->seconds();
        $this->artisan('ftdsk:prepare-share-images')->expectsOutput('queued: 1');

        $this->prepare();
        $this->artisan('ftdsk:prepare-share-images')->expectsOutput('queued: 0');
    }

    public function test_the_command_skips_albums_guests_cannot_open(): void
    {
        Queue::fake();
        $this->cover('a.jpg');

        foreach (['published_at' => null, 'trashed_at' => now(), 'blocked_at' => now()] as $column => $value) {
            $this->album->forceFill(['published_at' => now(), 'trashed_at' => null, 'blocked_at' => null, $column => $value])->save();

            $this->artisan('ftdsk:prepare-share-images')->expectsOutput('queued: 0');
        }

        Queue::assertNotPushed(PrepareShareImages::class);
    }

    public function test_after_the_cover_is_deleted_the_next_one_gets_the_images(): void
    {
        $first = $this->cover('a.jpg');
        $second = $this->cover('b.jpg');
        $this->prepare();

        $this->transitions->delete($this->album, [$first->id]);
        $this->prepare();

        $this->assertSame(['share', 'share-locked-lt'], $this->shareVariantsOf($second));
    }

    public function test_a_job_waiting_in_backfill_does_not_swallow_the_immediate_one(): void
    {
        Queue::fake();

        PrepareShareImages::dispatch($this->album->id, 'backfill');
        PrepareShareImages::dispatch($this->album->id, 'backfill');
        PrepareShareImages::dispatch($this->album->id);

        Queue::assertPushed(PrepareShareImages::class, 2);
    }

    public function test_the_job_prepares_a_published_album_and_ignores_a_blocked_one(): void
    {
        $photo = $this->cover('a.jpg');
        $this->album->forceFill(['blocked_at' => now()])->save();
        app()->call([new PrepareShareImages($this->album->id), 'handle']);
        $this->assertSame([], $this->shareVariantsOf($photo));

        $this->album->forceFill(['blocked_at' => null])->save();
        app()->call([new PrepareShareImages($this->album->id), 'handle']);
        $this->assertSame(['share', 'share-locked-lt'], $this->shareVariantsOf($photo));
    }

    public function test_publishing_and_choosing_a_cover_ask_for_the_images_without_waiting_for_the_schedule(): void
    {
        Queue::fake();
        $photo = $this->cover('a.jpg');
        $this->album->forceFill(['published_at' => null])->save();
        $this->travel(1)->hours();

        $this->assertSame(1, app(AlbumPublisher::class)->publishFinished());
        Queue::assertPushedOn('previews', PrepareShareImages::class, fn (PrepareShareImages $job) => $job->albumId === $this->album->id);

        Queue::fake();
        app()->forgetInstance('cache.store');
        cache()->flush();
        $this->asDevice($this->ownerDevice)->post(route('app.albums.cover', ['album' => $this->album->id]), ['photo' => $photo->id])->assertRedirect();
        Queue::assertPushedOn('previews', PrepareShareImages::class, fn (PrepareShareImages $job) => $job->albumId === $this->album->id);
    }
}
