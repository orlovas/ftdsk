<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Models\Photo;
use App\Processing\StoredPreview;
use App\Services\ShareImages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Nuorodos kortelė žinutėse (og:*): kuris paveikslas kurioje būsenoje. Galerijos su slaptažodžiu puslapyje – vienintelis
 * peržiūros adresas, sulietas paveikslas (išimtis iš D-140); uždarytoje, užblokuotoje ir nerastoje – jokių og žymų.
 */
class GalleryLinkPreviewTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    private Photo $photo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpGallery();
        $this->account->forceFill(['display_name' => 'Jonas Fotografas'])->save();
        $this->photo = $this->withShareImages($this->ready('a.jpg'));
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    private function withShareImages(Photo $photo, string ...$locales): Photo
    {
        foreach ([ShareImages::OPEN, ...array_map(ShareImages::lockedVariant(...), $locales ?: ['lt'])] as $variant) {
            $key = Photo::previewKey($this->album->id, $photo->id, $variant, substr(md5($variant), 0, 16), 'jpg');
            $this->transitions->addPreview($photo, new StoredPreview($variant, $key, 1));
        }

        return $photo->load('previews');
    }

    private function mode(AccessMode $mode, array $more = []): void
    {
        $this->album->forceFill(['access_mode' => $mode, ...$more])->save();
    }

    private function urlOfImage(string $variant): string
    {
        return url('_previews/'.$this->keyOf($this->photo, $variant));
    }

    private function meta(TestResponse $response): array
    {
        preg_match_all('/<meta (?:property|name)="((?:og|twitter):[a-z_:]+)" content="([^"]*)">/', $response->getContent(), $found);

        return array_combine($found[1], array_map(fn (string $value) => html_entity_decode($value, ENT_QUOTES | ENT_HTML5), $found[2]));
    }

    public function test_an_open_gallery_shows_its_cover_with_title_and_photographer(): void
    {
        $this->assertSame([
            'og:type' => 'website',
            'og:site_name' => 'ftdsk',
            'og:title' => 'Vestuvės',
            'og:description' => 'Fotografas: Jonas Fotografas',
            'og:url' => $this->urlOf($this->album),
            'og:image' => $this->urlOfImage('share'),
            'og:image:width' => '1200',
            'og:image:height' => '630',
            'twitter:card' => 'summary_large_image',
        ], $this->meta($this->get($this->urlOf($this->album))->assertOk()));
        $this->assertStringStartsWith('http', $this->urlOfImage('share'));
    }

    public function test_the_texts_and_the_locked_image_follow_the_account_language_not_the_visitor(): void
    {
        $this->account->forceFill(['locale' => 'en'])->save();
        $this->withShareImages($this->photo, 'en');
        $this->mode(AccessMode::Password, ['password_hash' => Hash::make('slaptas')]);

        $meta = $this->meta($this->get($this->urlOf($this->album), ['Accept-Language' => 'lt'])->assertOk());

        $this->assertSame($this->urlOfImage('share-locked-en'), $meta['og:image']);
        // Vardas – tik įvedus slaptažodį; laukelio puslapis jo nerodo.
        $this->assertArrayNotHasKey('og:description', $meta);

        $this->post($this->urlOf($this->album), ['password' => 'slaptas'])->assertRedirect();
        $meta = $this->meta($this->get($this->urlOf($this->album), ['Accept-Language' => 'lt'])->assertOk());

        $this->assertSame('Photographer: Jonas Fotografas', $meta['og:description']);
    }

    public function test_the_password_page_has_only_the_locked_image_among_preview_addresses(): void
    {
        foreach ([[AccessMode::Password, ['password_hash' => Hash::make('slaptas')]], [AccessMode::Temporary, ['temp_password_hash' => Hash::make('laikinas'), 'temp_password_expires_at' => now()->addDay()]]] as [$mode, $secrets]) {
            $this->mode($mode, $secrets);

            $page = $this->get($this->urlOf($this->album))->assertOk()->assertSee('name="password"', false);

            $this->assertSame($this->urlOfImage('share-locked-lt'), $this->meta($page)['og:image']);
            $this->assertSame(1, substr_count($page->getContent(), '_previews/'));

            foreach (['thumb', 'view', 'share'] as $variant) {
                $page->assertDontSee($this->keyOf($this->photo, $variant), false);
            }
        }
    }

    public function test_after_the_password_the_card_stays_locked(): void
    {
        $this->mode(AccessMode::Password, ['password_hash' => Hash::make('slaptas')]);
        $this->post($this->urlOf($this->album), ['password' => 'slaptas'])->assertRedirect();

        $page = $this->get($this->urlOf($this->album))->assertOk()->assertSee($this->keyOf($this->photo, 'thumb'), false);

        $this->assertSame($this->urlOfImage('share-locked-lt'), $this->meta($page)['og:image']);
        $page->assertDontSee($this->keyOf($this->photo, 'share'), false);
    }

    public function test_a_closed_expired_blocked_or_missing_gallery_has_no_card(): void
    {
        $this->mode(AccessMode::Closed);
        $this->assertSame([], $this->meta($this->get($this->urlOf($this->album))->assertForbidden()));

        $this->mode(AccessMode::Temporary, ['temp_password_hash' => Hash::make('laikinas'), 'temp_password_expires_at' => now()->subMinute()]);
        $this->assertSame([], $this->meta($this->get($this->urlOf($this->album))->assertForbidden()));

        $this->mode(AccessMode::Open, ['blocked_at' => now()]);
        $this->assertSame([], $this->meta($this->get($this->urlOf($this->album))->assertStatus(451)));

        $this->assertSame([], $this->meta($this->get($this->urlOf($this->album).'-nera')->assertNotFound()));
    }

    public function test_an_image_that_is_not_ready_is_left_out(): void
    {
        $other = $this->ready('b.jpg');
        $this->album->forceFill(['cover_photo_id' => $other->id])->save();

        $meta = $this->meta($this->get($this->urlOf($this->album))->assertOk());

        $this->assertSame('Vestuvės', $meta['og:title']);
        $this->assertArrayNotHasKey('og:image', $meta);
        $this->assertArrayNotHasKey('og:image:width', $meta);
    }

    public function test_an_open_gallery_without_photos_gets_the_plain_card_and_a_locked_one_none(): void
    {
        $this->transitions->delete($this->album, [$this->photo->id]);

        $this->assertSame(url('img/share/empty-lt.png'), $this->meta($this->get($this->urlOf($this->album))->assertOk())['og:image']);

        $this->mode(AccessMode::Password, ['password_hash' => Hash::make('slaptas')]);
        $this->assertArrayNotHasKey('og:image', $this->meta($this->get($this->urlOf($this->album))->assertOk()));
    }

    public function test_without_a_photographer_name_there_is_no_description(): void
    {
        $this->account->forceFill(['display_name' => null])->save();

        $this->assertArrayNotHasKey('og:description', $this->meta($this->get($this->urlOf($this->album))->assertOk()));
    }

    public function test_the_photo_page_has_no_card(): void
    {
        $this->assertSame([], $this->meta($this->get($this->photoUrlOf($this->photo))->assertOk()));
    }
}
