<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Models\Account;
use App\Models\Album;
use App\Models\Photo;
use App\Processing\ProcessingResult;
use App\Processing\StoredPreview;
use App\Services\AlbumCreator;
use App\Services\PhotoTransitions;
use App\Storage\PreviewStore;
use App\Uploads\DeclaredFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * B-02, PR 4: viešas galerijos puslapis (D-121, D-127). Peržiūros čia – tikras aplankas, ne Bunny.
 */
class GalleryTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    private Account $account;

    private Album $album;

    private PhotoTransitions $transitions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = sys_get_temp_dir().'/ftdsk-gallery-'.bin2hex(random_bytes(4));
        config(['ftdsk.previews.folder.path' => $this->root]);

        $this->account = $this->accountOf($this->signIn());
        $this->account->slug = 'jonas';
        $this->account->email = 'jonas@example.com';
        $this->account->save();

        $this->transitions = app(PhotoTransitions::class);
        $this->album = $this->publishedAlbum('Vestuvės');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    public function test_a_published_open_gallery_shows_the_title_the_count_and_a_noindex_marker(): void
    {
        $this->ready('a.jpg');
        $this->ready('b.jpg');

        $this->get($this->urlOf($this->album))
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex')
            ->assertSee('<meta name="robots" content="noindex">', false)
            ->assertSee('Vestuvės')
            ->assertSee('2 nuotraukos')
            ->assertSee('Fotografas: jonas');
    }

    public function test_the_lithuanian_plural_forms_of_the_count_are_right(): void
    {
        $forms = [1 => 'nuotrauka', 2 => 'nuotraukos', 11 => 'nuotraukų', 21 => 'nuotrauka', 22 => 'nuotraukos'];

        foreach ($forms as $count => $word) {
            $this->assertSame($count.' '.$word, trans_choice('ftdsk.gallery.count', $count, ['count' => $count]));
        }
    }

    public function test_the_first_photo_is_the_cover_and_the_grid_keeps_the_upload_order(): void
    {
        $first = $this->ready('a.jpg');
        $second = $this->ready('b.jpg');

        $store = app(PreviewStore::class);

        $this->get($this->urlOf($this->album))
            ->assertSeeInOrder([
                $store->url($this->keyOf($first, 'view')),
                $store->url($this->keyOf($first, 'thumb')),
                $store->url($this->keyOf($second, 'thumb')),
            ], false)
            ->assertDontSee($store->url($this->keyOf($second, 'view')));
    }

    public function test_every_tile_reserves_its_space_and_has_the_average_colour_as_background(): void
    {
        $this->ready('wide.jpg', 6000, 4000, '#807a4e');
        $this->ready('tall.jpg', 4000, 6000, '#112233');

        $this->get($this->urlOf($this->album))
            ->assertSee('width="6000" height="4000"', false)
            ->assertSee('width="4000" height="6000"', false)
            ->assertSee('padding-bottom: 66.6667%', false)
            ->assertSee('padding-bottom: 150%', false)
            ->assertSee('width: 360px; flex-grow: 360; background-color: #807a4e', false)
            ->assertSee('width: 160px; flex-grow: 160; background-color: #112233', false);
    }

    public function test_only_ready_photos_are_shown(): void
    {
        $this->ready('ok.jpg');

        $uploading = $this->transitions->startUpload($this->album, new DeclaredFile('keliama.jpg', 1000), now()->addHour());
        $processing = $this->accepted('apdorojama.jpg');
        $failed = $this->transitions->failProcessing($this->accepted('failed.jpg'), 'sugadintas failas');

        $response = $this->get($this->urlOf($this->album))->assertOk()->assertSee('1 nuotrauka');

        foreach ([$uploading, $processing, $failed] as $photo) {
            $response->assertDontSee($photo->id);
        }

        $this->assertSame(1, substr_count($response->getContent(), '<li class="grid__item"'));
    }

    public function test_a_photo_without_both_previews_is_left_out_instead_of_breaking_the_page(): void
    {
        $this->ready('ok.jpg');
        $broken = $this->ready('broken.jpg');
        $broken->previews()->where('variant', 'view')->delete();

        $response = $this->get($this->urlOf($this->album))->assertOk();

        $this->assertSame(1, substr_count($response->getContent(), '<li class="grid__item"'));
    }

    public function test_a_gallery_without_photos_says_so(): void
    {
        $this->get($this->urlOf($this->album))
            ->assertOk()
            ->assertSee(__('ftdsk.gallery.empty'));
    }

    public function test_an_album_that_is_not_open_and_published_is_not_found(): void
    {
        $this->ready('a.jpg');

        $this->album->forceFill(['published_at' => null])->save();
        $this->get($this->urlOf($this->album))->assertNotFound();

        $this->album->forceFill(['published_at' => now(), 'trashed_at' => now()])->save();
        $this->get($this->urlOf($this->album))->assertNotFound();

        // Senas juodraštis be režimo (NULL) ir režimai, kurių dar nėra, laikomi uždarytais.
        $this->album->forceFill(['trashed_at' => null, 'access_mode' => null])->save();
        $this->get($this->urlOf($this->album))->assertNotFound();

        $this->album->forceFill(['access_mode' => AccessMode::Open])->save();
        $this->get($this->urlOf($this->album))->assertOk();
    }

    public function test_the_address_needs_the_right_photographer_and_the_right_gallery(): void
    {
        $this->ready('a.jpg');

        $this->get('/jonas/nera-tokio')->assertNotFound();
        $this->get('/petras/'.$this->album->slug)->assertNotFound();
        $this->get('/JONAS/'.$this->album->slug)->assertNotFound();
    }

    public function test_the_same_gallery_address_under_another_photographer_is_another_gallery(): void
    {
        $other = $this->accountOf($this->signIn());
        $other->slug = 'petras';
        $other->email = 'petras@example.com';
        $other->save();

        $theirs = app(AlbumCreator::class)->createDraft($other, 'Kita');
        $theirs->forceFill(['slug' => $this->album->slug, 'published_at' => now()])->save();

        $this->ready('a.jpg');

        $this->get('/jonas/'.$this->album->slug)->assertOk()->assertSee('Vestuvės');
        $this->get('/petras/'.$this->album->slug)->assertOk()->assertSee('Kita');
    }

    public function test_the_gallery_route_does_not_swallow_the_apps_own_addresses(): void
    {
        $this->get(route('home'))->assertOk();
        $this->get(route('invite.show', ['token' => $this->issueInvite()['token']]))->assertOk();
        $this->asNewBrowser()->get(route('app.devices'))->assertUnauthorized();
    }

    // ------------------------------------------------------------ vietinės peržiūros

    public function test_the_local_preview_route_serves_a_stored_variant_for_a_long_time(): void
    {
        $photo = $this->ready('a.jpg');
        $key = $this->keyOf($photo, 'thumb');

        $response = $this->get(app(PreviewStore::class)->url($key))->assertOk();

        $this->assertStringContainsString('max-age=31536000', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('immutable', (string) $response->headers->get('Cache-Control'));
    }

    public function test_the_local_preview_route_refuses_unknown_keys(): void
    {
        $this->get('/_previews/p/nera/nera/thumb-0000000000000000.webp')->assertNotFound();
        $this->get('/_previews/composer.json')->assertNotFound();
    }

    // ------------------------------------------------------------ pagalbinės

    private function publishedAlbum(string $title): Album
    {
        $album = app(AlbumCreator::class)->createDraft($this->account, $title);
        $album->forceFill(['published_at' => now()])->save();

        return $album;
    }

    private function urlOf(Album $album): string
    {
        return route('gallery.show', ['photographer' => 'jonas', 'gallery' => $album->slug]);
    }

    private function keyOf(Photo $photo, string $variant): string
    {
        return $photo->previews->firstWhere('variant', $variant)->key;
    }

    private function accepted(string $name): Photo
    {
        $photo = $this->transitions->startUpload($this->album, new DeclaredFile($name, 1000), now()->addHour());
        $this->originals->put($photo->original_key, 1000);

        return $this->transitions->verifyUpload($photo);
    }

    private function ready(string $name, int $width = 6000, int $height = 4000, string $color = '#807a4e'): Photo
    {
        $photo = $this->accepted($name);
        $store = app(PreviewStore::class);
        $hash = substr(md5($photo->id), 0, 16);
        $stored = [];

        foreach (['thumb' => ['webp', 'image/webp'], 'view' => ['jpg', 'image/jpeg']] as $variant => [$extension, $type]) {
            $key = Photo::previewKey($this->album->id, $photo->id, $variant, $hash, $extension);
            $store->put($key, $variant.'-bytes', $type);
            $stored[] = new StoredPreview($variant, $key, 12);
        }

        return $this->transitions->markReady($photo, new ProcessingResult('1c291ca3', str_repeat('ab', 32), $width, $height, $color, $stored))
            ->load('previews');
    }
}
