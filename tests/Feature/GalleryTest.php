<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Models\Account;
use App\Models\Album;
use App\Models\Photo;
use App\Models\Preview;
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
        config(['ftdsk.previews.driver' => 'folder', 'ftdsk.previews.folder.path' => $this->root]);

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

    public function test_every_tile_reserves_its_space_and_carries_the_ratio_and_the_average_colour(): void
    {
        $this->ready('wide.jpg', 6000, 4000, '#807a4e');
        $this->ready('tall.jpg', 4000, 6000, '#112233');

        $this->get($this->urlOf($this->album))
            ->assertSee('width="6000" height="4000"', false)
            ->assertSee('width="4000" height="6000"', false)
            ->assertSee('style="--ratio: 1.5; background-color: #807a4e"', false)
            ->assertSee('style="--ratio: 0.6667; background-color: #112233"', false);
    }

    public function test_a_photo_without_an_average_colour_gets_no_inline_colour(): void
    {
        $photo = $this->ready('a.jpg');
        $photo->forceFill(['avg_color' => null])->save();

        $this->get($this->urlOf($this->album))
            ->assertSee('style="--ratio: 1.5"', false)
            ->assertDontSee('background-color', false);
    }

    public function test_only_ready_photos_are_shown_even_when_they_already_have_previews(): void
    {
        $this->ready('ok.jpg');

        // Kitos būsenos su peržiūromis ir matmenimis (pvz. likę po ankstesnio bandymo): rodyti jų negalima.
        $processing = $this->withPreviews($this->accepted('apdorojama.jpg'));
        $failed = $this->withPreviews($this->transitions->failProcessing($this->accepted('failed.jpg'), 'sugadintas failas'));

        $response = $this->get($this->urlOf($this->album))->assertOk()->assertSee('1 nuotrauka');

        $this->assertSame(1, substr_count($response->getContent(), '<li class="grid__item"'));

        foreach ([$processing, $failed] as $photo) {
            $response->assertDontSee($photo->id);
        }
    }

    public function test_a_replaced_photo_is_not_shown(): void
    {
        $old = $this->ready('a.jpg');
        $this->ready('b.jpg');

        // Tas pats vardas pakeičia ankstesnį (D-128): senoji eilutė pažymima deleted_at, bet peržiūros lieka.
        $this->accepted('a.jpg');

        $response = $this->get($this->urlOf($this->album))->assertOk()->assertSee('1 nuotrauka');

        $response->assertDontSee($old->id);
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

    // ------------------------------------------------------------ viena nuotrauka

    public function test_every_tile_links_to_its_photo_page_and_is_the_anchor_to_come_back_to(): void
    {
        $photo = $this->ready('a.jpg');

        $this->get($this->urlOf($this->album))
            ->assertSee('<li class="grid__item" id="'.$photo->id.'"', false)
            ->assertSee('<a class="grid__link" href="'.$this->photoUrlOf($photo).'">', false);
    }

    public function test_the_photo_page_shows_the_view_variant_on_its_own_with_the_counter_and_a_noindex_marker(): void
    {
        $this->ready('a.jpg');
        $photo = $this->ready('b.jpg', 4000, 6000, '#112233');
        $this->ready('c.jpg');

        $store = app(PreviewStore::class);

        $this->get($this->photoUrlOf($photo))
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex')
            ->assertSee('<meta name="robots" content="noindex">', false)
            ->assertSee('<body class="viewer">', false)
            ->assertSee('src="'.$store->url($this->keyOf($photo, 'view')).'" width="4000" height="6000"', false)
            ->assertSee('style="--ratio: 0.6667; background-color: #112233"', false)
            ->assertSee('2 / 3')
            ->assertDontSee($store->url($this->keyOf($photo, 'thumb')));
    }

    public function test_the_photo_page_links_to_its_neighbours_and_back_to_its_place_in_the_grid(): void
    {
        $first = $this->ready('a.jpg');
        $second = $this->ready('b.jpg');
        $third = $this->ready('c.jpg');

        $store = app(PreviewStore::class);

        $this->get($this->photoUrlOf($second))
            ->assertSee('href="'.$this->photoUrlOf($first).'" rel="prev"', false)
            ->assertSee('href="'.$this->photoUrlOf($third).'" rel="next"', false)
            ->assertSee('href="'.$this->urlOf($this->album).'#'.$second->id.'"', false)
            // Kitas kadras parsiunčiamas iš anksto, kad „Kita“ atsidarytų be laukimo.
            ->assertSee('<link rel="prefetch" href="'.$store->url($this->keyOf($third, 'view')).'">', false);
    }

    public function test_the_first_photo_has_no_previous_and_the_last_has_no_next(): void
    {
        $first = $this->ready('a.jpg');
        $last = $this->ready('b.jpg');

        $this->get($this->photoUrlOf($first))
            ->assertSee('rel="next"', false)
            ->assertDontSee('rel="prev"', false)
            ->assertSee('1 / 2');

        $this->get($this->photoUrlOf($last))
            ->assertSee('rel="prev"', false)
            ->assertDontSee('rel="next"', false)
            ->assertDontSee('rel="prefetch"', false)
            ->assertSee('2 / 2');
    }

    public function test_neighbours_and_the_counter_skip_photos_the_grid_does_not_show(): void
    {
        $first = $this->ready('a.jpg');
        $this->withPreviews($this->accepted('apdorojama.jpg'));
        $broken = $this->ready('broken.jpg');
        $broken->previews()->where('variant', 'view')->delete();
        $last = $this->ready('c.jpg');

        $this->get($this->photoUrlOf($first))
            ->assertSee('href="'.$this->photoUrlOf($last).'" rel="next"', false)
            ->assertSee('1 / 2');

        $this->get($this->photoUrlOf($last))
            ->assertSee('href="'.$this->photoUrlOf($first).'" rel="prev"', false)
            ->assertSee('2 / 2');
    }

    public function test_a_photo_the_grid_does_not_show_has_no_page(): void
    {
        $old = $this->ready('a.jpg');
        $processing = $this->withPreviews($this->accepted('apdorojama.jpg'));
        $failed = $this->withPreviews($this->transitions->failProcessing($this->accepted('failed.jpg'), 'sugadintas failas'));
        $broken = $this->ready('broken.jpg');
        $broken->previews()->where('variant', 'view')->delete();

        // Tas pats vardas pakeičia ankstesnį (D-128): senos nuotraukos adresas nebeveikia.
        $this->accepted('a.jpg');

        foreach ([$old, $processing, $failed, $broken] as $photo) {
            $this->get($this->photoUrlOf($photo))->assertNotFound();
        }
    }

    public function test_the_photo_address_needs_its_own_open_published_album(): void
    {
        $photo = $this->ready('a.jpg');

        // Kitas atviras albumas to paties fotografo: pats atsidaro, bet svetimos nuotraukos neparodo.
        $other = $this->publishedAlbum('Krikštynos');
        $this->get($this->urlOf($other))->assertOk();
        $this->get(route('gallery.photo', ['photographer' => 'jonas', 'gallery' => $other->slug, 'photo' => $photo->id]))->assertNotFound();

        // Kitas fotografas su tokiu pat galerijos adresu: jo galerija atsidaro, o šios nuotraukos joje nėra.
        $petras = $this->accountOf($this->signIn());
        $petras->slug = 'petras';
        $petras->email = 'petras@example.com';
        $petras->save();
        $theirs = app(AlbumCreator::class)->createDraft($petras, 'Kita');
        $theirs->forceFill(['slug' => $this->album->slug, 'published_at' => now()])->save();
        $this->get('/petras/'.$this->album->slug)->assertOk();
        $this->get(route('gallery.photo', ['photographer' => 'petras', 'gallery' => $this->album->slug, 'photo' => $photo->id]))->assertNotFound();
        $this->get($this->urlOf($this->album).'/'.strtoupper($photo->id))->assertNotFound();
        $this->get($this->urlOf($this->album).'/'.str_repeat('0', 26))->assertNotFound();

        $this->album->forceFill(['access_mode' => null])->save();
        $this->get($this->photoUrlOf($photo))->assertNotFound();

        $this->album->forceFill(['access_mode' => AccessMode::Open, 'trashed_at' => now()])->save();
        $this->get($this->photoUrlOf($photo))->assertNotFound();

        $this->album->forceFill(['trashed_at' => null, 'published_at' => null])->save();
        $this->get($this->photoUrlOf($photo))->assertNotFound();
    }

    public function test_the_photo_route_does_not_swallow_the_apps_three_part_addresses(): void
    {
        $this->asNewBrowser()->get(route('app.albums.show', ['album' => $this->album->id]))->assertUnauthorized();
        $this->asNewBrowser()->get(route('app.albums.create'))->assertUnauthorized();
    }

    // ------------------------------------------------------------ originalo atsisiuntimas

    public function test_the_photo_page_has_a_save_link_and_the_texts_for_the_script(): void
    {
        $photo = $this->ready('a.jpg');

        $this->get($this->photoUrlOf($photo))
            ->assertSee('<a class="link viewer__save" id="photo-save" href="'.$this->downloadUrlOf($photo).'" rel="nofollow">Išsaugoti nuotrauką</a>', false)
            ->assertSee('<script type="application/json" id="photo-config">{"saving":"Ruo\u0161iama\u2026","ready":"Paruo\u0161ta. Bakstel\u0117k dar kart\u0105","retryAfterMs":4000,"lockMs":1500}</script>', false)
            ->assertSee('js/photo.js', false);
    }

    public function test_the_download_redirects_to_a_signed_url_of_that_original_with_its_name_and_type(): void
    {
        $this->freezeTime();
        $this->ready('a.jpg');
        $photo = $this->ready('Vestuvių pora.jpg');

        $response = $this->get($this->downloadUrlOf($photo))->assertRedirect();

        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('https://originals.test/'.$photo->original_key.'?', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame([
            'name' => 'Vestuvių pora.jpg',
            'type' => 'image/jpeg',
            // 15 minučių (D-033): per tiek turi prasidėti atsisiuntimas.
            'expires' => (string) now()->addMinutes(15)->getTimestamp(),
        ], $query);

        $response->assertHeader('X-Robots-Tag', 'noindex');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('Accept', (string) $response->headers->get('Vary'));
    }

    public function test_the_same_address_gives_the_script_json_with_the_url_the_name_and_the_type(): void
    {
        $this->freezeTime();
        $photo = $this->ready('Vestuvių pora.heic');

        $response = $this->getJson($this->downloadUrlOf($photo))
            ->assertOk()
            ->assertExactJson([
                'url' => 'https://originals.test/'.$photo->original_key.'?'.http_build_query([
                    'name' => 'Vestuvių pora.heic',
                    'type' => 'image/heic',
                    'expires' => now()->addMinutes(15)->getTimestamp(),
                ]),
                'name' => 'Vestuvių pora.heic',
                'type' => 'image/heic',
            ]);

        $response->assertHeader('X-Robots-Tag', 'noindex');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('Accept', (string) $response->headers->get('Vary'));
    }

    public function test_a_name_with_the_folder_path_gets_the_same_safe_name_in_the_link_and_in_the_json(): void
    {
        // original_name – kelias nutemptame aplanke; „/“ vardo antraštėje negali būti.
        $photo = $this->ready('Ceremonija/IMG_0001.jpg');

        $location = (string) $this->get($this->downloadUrlOf($photo))->assertRedirect()->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->assertSame('Ceremonija_IMG_0001.jpg', $query['name']);
        $this->assertSame('Ceremonija_IMG_0001.jpg', $this->getJson($this->downloadUrlOf($photo))->json('name'));
    }

    public function test_the_content_type_follows_the_extension_whatever_the_case_and_has_a_fallback(): void
    {
        $types = [
            'a.JPG' => 'image/jpeg', 'b.jpeg' => 'image/jpeg', 'c.Heic' => 'image/heic', 'd.png' => 'image/png',
            'e.TIF' => 'image/tiff', 'f.tiff' => 'image/tiff', 'g.raw' => 'application/octet-stream', 'h' => 'application/octet-stream',
        ];

        foreach ($types as $name => $type) {
            $this->assertSame($type, $this->getJson($this->downloadUrlOf($this->ready($name)))->json('type'), $name);
        }
    }

    public function test_the_download_types_cover_exactly_the_extensions_the_upload_accepts(): void
    {
        // Naujas įkeliamas formatas be tipo čia gautų atsarginį, ir telefonas jo neįrašytų į „Nuotraukas“.
        $this->assertEqualsCanonicalizing(config('ftdsk.upload.extensions'), array_keys(config('ftdsk.download.content_types')));
    }

    public function test_a_photo_the_page_does_not_show_gets_no_download_and_no_signed_url(): void
    {
        $shown = $this->ready('z.jpg');
        $this->get($this->downloadUrlOf($shown))->assertRedirect();
        $issued = $this->originals->downloadUrlsIssued;

        $old = $this->ready('a.jpg');
        $processing = $this->withPreviews($this->accepted('apdorojama.jpg'));
        $failed = $this->withPreviews($this->transitions->failProcessing($this->accepted('failed.jpg'), 'sugadintas failas'));
        $broken = $this->ready('broken.jpg');
        $broken->previews()->where('variant', 'view')->delete();

        // Tas pats vardas pakeičia ankstesnį (D-128): senos nuotraukos atsisiuntimas nebeveikia.
        $this->accepted('a.jpg');

        foreach ([$old, $processing, $failed, $broken] as $photo) {
            $this->get($this->downloadUrlOf($photo))->assertNotFound();
            $this->getJson($this->downloadUrlOf($photo))->assertNotFound();
        }

        $this->assertSame($issued, $this->originals->downloadUrlsIssued);
    }

    public function test_the_download_needs_its_own_open_published_album_and_issues_no_url_otherwise(): void
    {
        $photo = $this->ready('a.jpg');
        $this->get($this->downloadUrlOf($photo))->assertRedirect();
        $issued = $this->originals->downloadUrlsIssued;

        // Kitas atviras albumas to paties fotografo (pats atsidaro) svetimos nuotraukos neatiduoda.
        $other = $this->publishedAlbum('Krikštynos');
        $this->get($this->urlOf($other))->assertOk();
        $this->get(route('gallery.photo.download', ['photographer' => 'jonas', 'gallery' => $other->slug, 'photo' => $photo->id]))->assertNotFound();

        // Kitas fotografas su tokiu pat galerijos adresu: jo galerija atsidaro, o šios nuotraukos joje nėra.
        $petras = $this->accountOf($this->signIn());
        $petras->slug = 'petras';
        $petras->email = 'petras@example.com';
        $petras->save();
        $theirs = app(AlbumCreator::class)->createDraft($petras, 'Kita');
        $theirs->forceFill(['slug' => $this->album->slug, 'published_at' => now()])->save();
        $this->get('/petras/'.$this->album->slug)->assertOk();
        $this->get(route('gallery.photo.download', ['photographer' => 'petras', 'gallery' => $this->album->slug, 'photo' => $photo->id]))->assertNotFound();

        $this->album->forceFill(['access_mode' => null])->save();
        $this->get($this->downloadUrlOf($photo))->assertNotFound();

        $this->album->forceFill(['access_mode' => AccessMode::Open, 'trashed_at' => now()])->save();
        $this->get($this->downloadUrlOf($photo))->assertNotFound();

        $this->album->forceFill(['trashed_at' => null, 'published_at' => null])->save();
        $this->get($this->downloadUrlOf($photo))->assertNotFound();

        $this->assertSame($issued, $this->originals->downloadUrlsIssued);

        // Grąžinus albumą, nuoroda vėl išduodama: ankstesni 404 buvo dėl albumo, ne dėl nuotraukos.
        $this->album->forceFill(['published_at' => now()])->save();
        $this->get($this->downloadUrlOf($photo))->assertRedirect();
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

    private function photoUrlOf(Photo $photo): string
    {
        return route('gallery.photo', ['photographer' => 'jonas', 'gallery' => $this->album->slug, 'photo' => $photo->id]);
    }

    private function downloadUrlOf(Photo $photo): string
    {
        return route('gallery.photo.download', ['photographer' => 'jonas', 'gallery' => $this->album->slug, 'photo' => $photo->id]);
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

    private function withPreviews(Photo $photo, int $width = 6000, int $height = 4000): Photo
    {
        // Eilutės be PhotoTransitions: čia sąmoningai gaunama būsena, kurios tikra eiga neduotų.
        $photo->forceFill(['width' => $width, 'height' => $height, 'avg_color' => '#807a4e'])->save();

        foreach (['thumb' => 'webp', 'view' => 'jpg'] as $variant => $extension) {
            $preview = new Preview;
            $preview->photo_id = $photo->id;
            $preview->variant = $variant;
            $preview->key = Photo::previewKey($this->album->id, $photo->id, $variant, substr(md5($photo->id), 0, 16), $extension);
            $preview->bytes = 12;
            $preview->save();
        }

        return $photo->load('previews');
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
