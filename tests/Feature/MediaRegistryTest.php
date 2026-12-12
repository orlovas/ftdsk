<?php

namespace Tests\Feature;

use App\Enums\PhotoStatus;
use App\Media\ImageHandler;
use App\Media\MediaRegistry;
use App\Models\Photo;
use App\Services\PhotoProcessor;
use App\Services\UploadIntake;
use App\Uploads\DeclaredFile;
use App\Uploads\Verdict;
use App\Zip\ZipPartBuilder;
use App\Zip\ZipPartTransitions;
use App\Zip\ZipPlanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Support\FakeMediaHandler;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;
use ZipArchive;

/**
 * MED1: medijos tipai iš config ftdsk.media.types. Svarbiausias testas – išgalvotas tipas, kuris be vienos eilutės
 * įkėlimo, ZIP ir saugyklos kode praeina visą kelią: įkėlimas → paruošta → galerija → atsisiuntimas → ZIP.
 */
class MediaRegistryTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    private const FAKE_TYPE = [
        'extensions' => ['xyz' => 'application/x-fake'],
        'handler' => FakeMediaHandler::class,
        'max_bytes' => 5000,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        // Prieš setUpGallery: PhotoTransitions gauna registrą su šiuo tipu.
        config(['ftdsk.media.types' => [...config('ftdsk.media.types'), 'fake' => self::FAKE_TYPE]]);
        $this->setUpGallery();
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();
        parent::tearDown();
    }

    public function test_a_new_type_goes_from_upload_to_gallery_download_and_zip_without_touching_that_code(): void
    {
        $body = 'FAKE'.random_bytes(2000);
        $photo = $this->accepted('Klipas/clip.XYZ', $body);

        // Testuose eilė netikra (TestCase): apdorojimą paleidžiame patys, kaip tai daro ProcessPhoto.
        app(PhotoProcessor::class)->process($photo->refresh());
        $photo->refresh();

        $this->assertSame('fake', $photo->kind);
        $this->assertSame(PhotoStatus::Ready, $photo->status);
        $this->assertSame([1920, 1080, '#336699'], [$photo->width, $photo->height, $photo->avg_color]);
        $this->assertSame(hash('sha256', $body), $photo->sha256);
        $this->assertSame(['thumb', 'view'], $photo->previews()->orderBy('variant')->pluck('variant')->all());
        // Originalas saugykloje nepaliestas (1 invariantas).
        $this->assertSame($body, $this->originals->contents[$photo->original_key]);

        $this->get($this->urlOf($this->album))->assertOk()->assertSee($photo->id);

        $this->getJson($this->downloadUrlOf($photo))->assertOk()->assertJson(['type' => 'application/x-fake']);

        $planned = app(ZipPlanner::class)->plan($this->album)[0];
        $row = app(ZipPartTransitions::class)->create($this->album->refresh(), $planned);
        app(ZipPartBuilder::class)->build($row);

        $file = tmpfile();
        fwrite($file, $this->originals->contents[$row->refresh()->key]);
        fflush($file);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open(stream_get_meta_data($file)['uri']));
        $this->assertSame($body, $zip->getFromName('Klipas/clip.XYZ'));
        $zip->close();
        fclose($file);
    }

    public function test_content_that_does_not_match_the_chosen_type_is_rejected_by_that_types_handler(): void
    {
        $photo = $this->accepted('clip.xyz', 'Tai ne tas formatas.');

        app(PhotoProcessor::class)->process($photo->refresh());

        $this->assertSame(PhotoStatus::Rejected, $photo->refresh()->status);
        $this->assertSame(0, $photo->previews()->count());
    }

    public function test_an_extension_belongs_to_one_type_and_only_registered_extensions_are_accepted(): void
    {
        $intake = app(UploadIntake::class);
        $verdicts = $intake->plan($this->album, [
            new DeclaredFile('a.jpg', 1000),
            new DeclaredFile('b.xyz', 1000),
            new DeclaredFile('c.exe', 1000),
        ])['verdicts'];

        $this->assertSame([Verdict::UPLOAD, Verdict::UPLOAD, Verdict::REJECTED], array_map(fn (Verdict $v) => $v->status, $verdicts));
        $this->assertSame('type', $verdicts[2]->reason);

        $opened = $intake->open($this->album, [new DeclaredFile('a.jpg', 1000), new DeclaredFile('b.xyz', 1000)]);

        $this->assertSame(['image', 'fake'], array_map(fn (array $row) => $row['photo']->kind, $opened));
    }

    public function test_a_type_with_its_own_size_limit_ignores_the_account_limit_and_others_keep_it(): void
    {
        $intake = app(UploadIntake::class);

        $verdicts = $intake->plan($this->album, [new DeclaredFile('big.xyz', 5001), new DeclaredFile('ok.xyz', 5000), new DeclaredFile('big.jpg', 5001)])['verdicts'];

        $this->assertSame(['size', null, null], array_map(fn (Verdict $v) => $v->reason, $verdicts));
    }

    public function test_the_registry_lists_extensions_and_content_types_of_every_type(): void
    {
        $registry = app(MediaRegistry::class);

        $this->assertEqualsCanonicalizing(['jpg', 'jpeg', 'heic', 'png', 'tif', 'tiff', 'gif', 'xyz'], $registry->extensions());
        $this->assertSame('image/jpeg', $registry->contentType('JPG'));
        $this->assertSame('application/x-fake', $registry->contentType('xyz'));
        $this->assertNull($registry->contentType('exe'));
        $this->assertSame('image', $registry->forExtension('HEIC')?->kind);
        $this->assertInstanceOf(ImageHandler::class, $registry->handlerFor('image'));
    }

    public function test_the_shipped_image_type_has_a_content_type_for_every_extension_and_the_account_size_limit(): void
    {
        $image = app(MediaRegistry::class)->get('image');

        $this->assertNull($image->maxBytes);

        foreach ($image->extensions as $extension => $contentType) {
            $this->assertMatchesRegularExpression('#^image/[a-z]+$#', $contentType, $extension);
        }
    }

    public function test_a_broken_registration_is_refused_when_the_registry_is_built(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new MediaRegistry(['x' => ['extensions' => ['x' => 'a/b'], 'handler' => self::class]]);
    }

    public function test_an_extension_may_not_repeat_or_be_written_in_capitals(): void
    {
        $handler = FakeMediaHandler::class;

        foreach ([
            ['a' => ['extensions' => ['x' => 'a/b'], 'handler' => $handler], 'b' => ['extensions' => ['x' => 'a/c'], 'handler' => $handler]],
            ['a' => ['extensions' => ['JPG' => 'a/b'], 'handler' => $handler]],
            ['a' => ['extensions' => [], 'handler' => $handler]],
        ] as $config) {
            try {
                new MediaRegistry($config);
                $this->fail('The registry accepted '.json_encode(array_keys($config)));
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_the_file_limit_of_a_type_is_its_own_or_the_account_one(): void
    {
        $registry = app(MediaRegistry::class);

        $this->assertSame(1234, $registry->get('image')->fileLimit(1234));
        $this->assertSame(5000, $registry->get('fake')->fileLimit(1234));
    }

    public function test_an_unknown_kind_is_an_error_not_a_guess(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(MediaRegistry::class)->get('video');
    }

    public function test_a_photo_that_was_not_yet_read_from_the_database_is_an_image(): void
    {
        $this->assertSame('image', (new Photo)->kind);
    }
}
