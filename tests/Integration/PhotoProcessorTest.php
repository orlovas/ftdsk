<?php

namespace Tests\Integration;

use App\Enums\PhotoStatus;
use App\Jobs\ProcessPhoto;
use App\Models\Album;
use App\Models\Photo;
use App\Services\AlbumCreator;
use App\Services\PhotoProcessor;
use App\Services\PhotoTransitions;
use App\Services\PreviewBackfill;
use App\Storage\FolderPreviewStore;
use App\Storage\OriginalStoreUnavailable;
use App\Storage\PreviewStore;
use App\Storage\PreviewStoreUnavailable;
use App\Uploads\DeclaredFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Jcupitt\Vips\Exception as VipsException;
use Jcupitt\Vips\Image;
use Tests\Support\SyntheticImages;
use Tests\TestCase;
use UnexpectedValueException;

/**
 * Visas apdorojimas: originalas → hash, variantai saugykloje, būsena (D-029, D-043).
 * Saugyklos – atmintyje ir aplanke, vaizdai – tikras libvips.
 */
class PhotoProcessorTest extends TestCase
{
    use RefreshDatabase;

    private Album $album;

    private string $previewRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->previewRoot = sys_get_temp_dir().'/ftdsk-processor-'.bin2hex(random_bytes(4));
        $this->app->instance(PreviewStore::class, new FolderPreviewStore($this->previewRoot));
        $this->album = app(AlbumCreator::class)->createDraft($this->accountOf($this->signIn()), 'Vestuvės');
    }

    protected function tearDown(): void
    {
        foreach ($this->previewFiles() as $file) {
            unlink($file);
        }

        foreach (glob($this->previewRoot.'/p/*/*') ?: [] as $directory) {
            rmdir($directory);
        }

        foreach (glob($this->previewRoot.'/p/*') ?: [] as $directory) {
            rmdir($directory);
        }

        foreach ([$this->previewRoot.'/p', $this->previewRoot] as $directory) {
            if (is_dir($directory)) {
                rmdir($directory);
            }
        }

        parent::tearDown();
    }

    public function test_a_jpeg_becomes_ready_with_hashes_dimensions_colour_and_two_variants(): void
    {
        $bytes = SyntheticImages::jpegWithOrientation(900, 600, 6);
        $photo = $this->accepted('IMG_0001.jpg', $bytes);

        $this->process($photo);

        $photo->refresh();

        $this->assertSame(PhotoStatus::Ready, $photo->status);
        $this->assertSame(hash('sha256', $bytes), $photo->sha256);
        $this->assertSame(hash('crc32b', $bytes), $photo->crc32);
        $this->assertSame([900, 600], [$photo->width, $photo->height]);
        $this->assertMatchesRegularExpression('/^#[0-9a-f]{6}$/', (string) $photo->avg_color);

        $previews = $photo->previews()->orderBy('variant')->get();

        // D-283: trečias variantas „web“ (2048 px) – nuo šio PR apdorojimas daro tris.
        $this->assertSame(['thumb', 'view', 'web'], $previews->pluck('variant')->all());

        foreach ($previews as $preview) {
            $this->assertMatchesRegularExpression(
                '#^p/'.$photo->album_id.'/'.$photo->id.'/'.$preview->variant.'-[0-9a-f]{16}\.(webp|jpg)$#',
                $preview->key,
            );
            $this->assertFileExists($this->previewRoot.'/'.$preview->key);
            $this->assertSame($preview->bytes, filesize($this->previewRoot.'/'.$preview->key));
        }

        // Originalas saugykloje nepaliestas: tie patys baitai ir tas pats SHA-256 (D-030).
        $this->assertSame($bytes, $this->originals->contents[$photo->original_key]);
        $this->assertSame($photo->sha256, hash('sha256', $this->originals->contents[$photo->original_key]));
    }

    public function test_png_tiff_and_heic_become_ready_too(): void
    {
        $frame = SyntheticImages::upright(800, 600);

        foreach (['png' => SyntheticImages::png($frame), 'tif' => SyntheticImages::tiff16($frame), 'heic' => SyntheticImages::heic($frame)] as $extension => $bytes) {
            $photo = $this->accepted("IMG.$extension", $bytes);

            $this->process($photo);

            $photo->refresh();

            $this->assertSame(PhotoStatus::Ready, $photo->status, $extension);
            $this->assertSame([800, 600], [$photo->width, $photo->height], $extension);
            $this->assertSame(hash('sha256', $bytes), $photo->sha256, $extension);
            $this->assertSame(3, $photo->previews()->count(), $extension);
        }
    }

    public function test_a_file_that_is_not_an_image_is_rejected_and_writes_nothing(): void
    {
        $photo = $this->accepted('notes.jpg', 'Tai ne nuotrauka, tik tekstas su .jpg plėtiniu.');

        $this->process($photo);

        $this->assertSame(PhotoStatus::Rejected, $photo->refresh()->status);
        $this->assertSame(0, $photo->previews()->count());
        $this->assertSame([], $this->previewFiles());
        $this->assertSame(0, $this->album->account->refresh()->bytes_originals);
    }

    public function test_a_truncated_jpeg_is_an_error_that_ends_in_failed_after_the_last_attempt(): void
    {
        $photo = $this->accepted('broken.jpg', SyntheticImages::truncated(SyntheticImages::jpeg(SyntheticImages::upright(1600, 1066))));
        $job = new ProcessPhoto($photo->id);

        // Trys tikros klaidos (maxExceptions), kaip eilėje: kiekviena meta klaidą ir nuotrauka lieka „processing“.
        for ($attempt = 1; $attempt <= $job->maxExceptions; $attempt++) {
            try {
                $job->handle(app(PhotoProcessor::class));
                $this->fail('A truncated file must not be processed.');
            } catch (VipsException $e) {
                $this->assertSame(PhotoStatus::Processing, $photo->refresh()->status, "after attempt $attempt");
                $last = $e;
            }
        }

        $job->failed($last);

        $this->assertSame(PhotoStatus::Failed, $photo->refresh()->status);
        $this->assertSame(0, $photo->previews()->count());
        $this->assertSame([], $this->previewFiles());
    }

    public function test_one_broken_photo_does_not_stop_the_others_of_the_album(): void
    {
        $good = $this->accepted('good.jpg', SyntheticImages::jpeg(SyntheticImages::upright(800, 600)));
        $broken = $this->accepted('broken.jpg', SyntheticImages::truncated(SyntheticImages::jpeg(SyntheticImages::upright(1600, 1066))));
        $another = $this->accepted('another.jpg', SyntheticImages::jpeg(SyntheticImages::upright(640, 480)));

        try {
            $this->process($broken);
        } catch (VipsException) {
            app(PhotoTransitions::class)->failProcessing($broken, 'decoder');
        }

        $this->process($good);
        $this->process($another);

        $statuses = Photo::query()->get()->mapWithKeys(fn (Photo $photo) => [$photo->original_name => $photo->status])->all();
        ksort($statuses);

        $this->assertSame(
            ['another.jpg' => PhotoStatus::Ready, 'broken.jpg' => PhotoStatus::Failed, 'good.jpg' => PhotoStatus::Ready],
            $statuses,
        );
    }

    public function test_an_object_that_changed_after_it_was_accepted_is_not_processed(): void
    {
        $photo = $this->accepted('IMG_0001.jpg', SyntheticImages::jpeg(SyntheticImages::upright(800, 600)));
        // Pasirašyta nuoroda dar galiojo ir objektas buvo perrašytas kito dydžio failu.
        $this->originals->putContents($photo->original_key, SyntheticImages::jpeg(SyntheticImages::upright(1000, 700)));

        $this->expectException(UnexpectedValueException::class);

        try {
            $this->process($photo);
        } finally {
            $this->assertSame(PhotoStatus::Processing, $photo->refresh()->status);
            $this->assertSame([], $this->previewFiles());
        }
    }

    public function test_an_unreachable_original_store_makes_the_processor_throw(): void
    {
        $photo = $this->accepted('IMG_0001.jpg', SyntheticImages::jpeg(SyntheticImages::upright(800, 600)));
        $this->originals->down = true;

        $this->expectException(OriginalStoreUnavailable::class);

        $this->process($photo);
    }

    public function test_a_retry_after_a_failed_preview_write_leaves_exactly_the_two_variants(): void
    {
        $photo = $this->accepted('IMG_0001.jpg', SyntheticImages::jpeg(SyntheticImages::upright(1200, 800)));
        $folder = new FolderPreviewStore($this->previewRoot);

        // Pirmas variantas įrašomas, antras – ne: kaip nutrūkęs tinklas.
        $this->app->instance(PreviewStore::class, new class($folder) implements PreviewStore
        {
            private int $puts = 0;

            public function __construct(private readonly PreviewStore $inner) {}

            public function read(string $key): string
            {
                return $this->inner->read($key);
            }

            public function url(string $key): string
            {
                return $this->inner->url($key);
            }

            public function put(string $key, string $contents, string $contentType): void
            {
                if (++$this->puts === 2) {
                    throw new PreviewStoreUnavailable('connection reset');
                }

                $this->inner->put($key, $contents, $contentType);
            }

            public function erasePhoto(string $albumId, string $photoId): void
            {
                $this->inner->erasePhoto($albumId, $photoId);
            }
        });

        try {
            $this->process($photo);
            $this->fail('The second write should have failed.');
        } catch (PreviewStoreUnavailable) {
            $this->assertSame(PhotoStatus::Processing, $photo->refresh()->status);
            $this->assertSame(0, $photo->previews()->count());
        }

        $this->app->instance(PreviewStore::class, $folder);
        $this->process($photo);

        $this->assertSame(PhotoStatus::Ready, $photo->refresh()->status);
        $this->assertSame(3, $photo->previews()->count());
        $this->assertCount(3, $this->previewFiles());
    }

    public function test_an_animated_gif_becomes_ready_with_a_moving_view(): void
    {
        $photo = $this->accepted('booth.gif', SyntheticImages::gif(480, 240, 3));

        $this->process($photo);

        $this->assertSame(['gif', PhotoStatus::Ready], [$photo->refresh()->kind, $photo->status]);
        $this->assertStringEndsWith('.webp', (string) $photo->previews()->where('variant', 'view')->value('key'));
        $this->assertStringEndsWith('.jpg', (string) $photo->previews()->where('variant', 'web')->value('key'));
    }

    public function test_processing_leaves_no_temporary_files_behind(): void
    {
        $before = glob(sys_get_temp_dir().'/php??????') ?: [];

        $this->process($this->accepted('ok.jpg', SyntheticImages::jpeg(SyntheticImages::upright(800, 600))));

        try {
            $this->process($this->accepted('broken.jpg', SyntheticImages::truncated(SyntheticImages::jpeg(SyntheticImages::upright(1600, 1066)))));
        } catch (VipsException) {
            // Tikimasi: svarbu, kad laikinas failas vis tiek ištrintas.
        }

        $this->assertSame([], array_values(array_diff(glob(sys_get_temp_dir().'/php??????') ?: [], $before)));
    }

    public function test_a_photo_that_is_no_longer_processing_is_skipped_without_touching_the_store(): void
    {
        $photo = $this->accepted('IMG_0001.jpg', SyntheticImages::jpeg(SyntheticImages::upright(800, 600)));
        $this->process($photo);
        $this->originals->down = true;

        // Antras kartas (pavyzdžiui, dvigubai pastatyta užduotis) nieko nedaro ir nemeta klaidos.
        $this->process($photo->refresh());

        $this->assertSame(PhotoStatus::Ready, $photo->refresh()->status);
        $this->assertSame(3, $photo->previews()->count());
    }

    public function test_the_job_postpones_instead_of_failing_when_the_preview_store_is_down(): void
    {
        $photo = $this->accepted('IMG_0001.jpg', SyntheticImages::jpeg(SyntheticImages::upright(1200, 800)));
        $this->app->instance(PreviewStore::class, new class implements PreviewStore
        {
            public function read(string $key): string
            {
                throw new PreviewStoreUnavailable('connection reset');
            }

            public function url(string $key): string
            {
                return '/'.$key;
            }

            public function put(string $key, string $contents, string $contentType): void
            {
                throw new PreviewStoreUnavailable('connection reset');
            }

            public function erasePhoto(string $albumId, string $photoId): void
            {
                throw new PreviewStoreUnavailable('connection reset');
            }
        });

        // Užduotis + tikras apdorotojas + tikras libvips; neprieinama tik peržiūrų saugykla.
        $job = (new ProcessPhoto($photo->id))->withFakeQueueInteractions();
        $job->handle(app(PhotoProcessor::class));

        $job->assertReleased((int) config('ftdsk.processing.unavailable_release_seconds'));
        $this->assertSame(PhotoStatus::Processing, $photo->refresh()->status);
        $this->assertSame(0, $photo->previews()->count());
    }

    public function test_a_photo_processed_before_the_web_size_gets_it_without_touching_the_original_or_its_state(): void
    {
        $bytes = SyntheticImages::jpegWithOrientation(3000, 2000, 1, gps: true);
        $photo = $this->accepted('IMG_0002.jpg', $bytes);
        $this->process($photo);
        // Kaip nuotrauka, apdorota prieš D-283: be „web“ eilutės.
        $photo->previews()->where('variant', 'web')->delete();
        $photo = $photo->fresh();
        $updatedAt = $photo->updated_at?->toIso8601String();

        $this->artisan('ftdsk:backfill-previews web --dry-run')->expectsOutput('missing: 1')->assertSuccessful();
        app(PreviewBackfill::class)->add($photo, 'web');
        app(PreviewBackfill::class)->add($photo->fresh(), 'web');

        $web = $photo->previews()->where('variant', 'web')->sole();
        $contents = (string) file_get_contents($this->previewRoot.'/'.$web->key);
        $image = Image::newFromBuffer($contents);
        $this->assertSame([2048, 1365], [$image->width, $image->height]);
        foreach (['Exif', 'GPS', 'http://ns.adobe.com/xap'] as $needle) {
            $this->assertStringNotContainsString($needle, $contents);
        }
        $this->assertSame($bytes, $this->originals->contents[$photo->original_key]);
        $this->assertSame($updatedAt, $photo->fresh()?->updated_at?->toIso8601String());
        $this->assertSame(PhotoStatus::Ready, $photo->fresh()?->status);
        $this->artisan('ftdsk:backfill-previews web --dry-run')->expectsOutput('missing: 0')->assertSuccessful();
    }

    public function test_a_smaller_photo_is_not_enlarged_for_the_web_size(): void
    {
        $photo = $this->accepted('IMG_0003.jpg', SyntheticImages::jpegWithOrientation(900, 600, 1));
        $this->process($photo);

        $web = $photo->previews()->where('variant', 'web')->sole();
        $image = Image::newFromBuffer((string) file_get_contents($this->previewRoot.'/'.$web->key));
        $this->assertSame([900, 600], [$image->width, $image->height]);
    }

    /** Grandinė iki galerijos tvarkos (D-367): EXIF laikas iš failo atsiduria photos.taken_at. */
    public function test_the_shot_time_from_exif_is_saved_with_the_photo(): void
    {
        $image = SyntheticImages::upright(300, 200)->copy();
        $image->set('exif-ifd2-DateTimeOriginal', '2026:06:14 15:30:12');
        $photo = $this->accepted('IMG_0002.jpg', $image->jpegsave_buffer());

        $this->process($photo);

        $this->assertSame('2026-06-14 15:30:12', $photo->refresh()->taken_at?->format('Y-m-d H:i:s'));
    }

    private function accepted(string $name, string $bytes): Photo
    {
        $transitions = app(PhotoTransitions::class);

        $photo = $transitions->startUpload($this->album, new DeclaredFile($name, strlen($bytes)), now()->addHour());
        $this->originals->putContents($photo->original_key, $bytes);

        $photo = $transitions->verifyUpload($photo);

        $this->assertSame(PhotoStatus::Processing, $photo->status);

        return $photo;
    }

    /**
     * Tikrinamas pats PhotoProcessor: saugyklos klaidos čia turi išlėkti iš process(). Užduotis jas paverčia
     * atidėjimu (release), tai tikrina ProcessPhotoJobTest.
     */
    private function process(Photo $photo): void
    {
        app(PhotoProcessor::class)->process($photo);
    }

    /**
     * @return list<string>
     */
    private function previewFiles(): array
    {
        return glob($this->previewRoot.'/p/*/*/*') ?: [];
    }
}
