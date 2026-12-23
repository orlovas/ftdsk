<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Enums\GuestEmailAsk;
use App\Models\Guest;
use App\Models\Photo;
use App\Models\Preview;
use App\Storage\PreviewStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * PIN langas virš nuotraukos ir galerijos (docs/favorites.md): kuriai nuorodai PIN reikia ir ką gauna pin.js. JSON atsakymai –
 * DownloadPinJsonTest, puslapis be JavaScript – DownloadPinTest, o pats langas tikrinamas naršyklėje: tests/browser/download-pin.mjs.
 */
class DownloadPinDialogTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    private Photo $photo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpGallery();
        $this->photo = $this->uploaded('IMG_1.jpg');
        $key = Photo::previewKey($this->album->id, $this->photo->id, 'web', substr(md5($this->photo->id), 0, 16), 'jpg');
        app(PreviewStore::class)->put($key, 'web-bytes', 'image/jpeg');
        (new Preview)->forceFill(['photo_id' => $this->photo->id, 'variant' => 'web', 'key' => $key, 'bytes' => 9])->save();
        $this->album->forceFill(['download_pin_encrypted' => '0427'])->save();
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    // ------------------------------------------------------------ kuriai nuorodai reikia PIN

    /**
     * @param  array{original: bool, web: bool, zip: bool}  $needs
     */
    #[DataProvider('settings')]
    public function test_only_links_that_need_the_pin_are_marked(bool $singlesFree, bool $webFree, array $needs): void
    {
        $this->album->forceFill(['pin_singles_free' => $singlesFree, 'pin_web_free' => $webFree])->save();

        $photo = $this->get($this->photoUrlOf($this->photo))->assertOk();
        $this->assertSame($needs['original'], $this->marked($photo, $this->downloadUrlOf($this->photo)));
        $this->assertSame($needs['web'], $this->marked($photo, $this->webUrl()));
        $this->assertSame($needs['zip'], $this->marked($this->get($this->urlOf($this->album))->assertOk(), $this->urlOf($this->album).'/zip'));
    }

    /**
     * @return array<string, array{bool, bool, array{original: bool, web: bool, zip: bool}}>
     */
    public static function settings(): array
    {
        return [
            'nothing is free' => [false, false, ['original' => true, 'web' => true, 'zip' => true]],
            'single photos are free' => [true, false, ['original' => false, 'web' => false, 'zip' => true]],
            'the web size is free' => [false, true, ['original' => true, 'web' => false, 'zip' => true]],
            'both are free' => [true, true, ['original' => false, 'web' => false, 'zip' => true]],
        ];
    }

    public function test_after_the_pin_no_link_is_marked_but_the_dialog_stays_for_a_changed_pin(): void
    {
        $this->enter('0427');

        $page = $this->get($this->photoUrlOf($this->photo))->assertOk()->assertSee('id="pin-dialog"', false);
        $this->assertFalse($this->marked($page, $this->downloadUrlOf($this->photo)));
    }

    public function test_without_a_pin_or_without_the_right_to_download_there_is_no_dialog(): void
    {
        $this->album->forceFill(['download_pin_encrypted' => null])->save();
        $this->assertNoDialog();

        $this->album->forceFill(['download_pin_encrypted' => '0427', 'access_mode' => AccessMode::Temporary, 'temp_password_hash' => Hash::make('laikinas'), 'temp_password_expires_at' => now()->addDay()])->save();
        $this->post($this->urlOf($this->album), ['password' => 'laikinas']);
        $this->assertNoDialog();
    }

    public function test_the_pin_is_never_in_the_page_or_in_an_answer(): void
    {
        foreach ([$this->get($this->urlOf($this->album)), $this->get($this->photoUrlOf($this->photo)), $this->enter('0428'), $this->enter('0427')] as $response) {
            $this->assertStringNotContainsString('0427', str_replace([$this->photo->id, $this->album->id], '', (string) $response->getContent()));
        }
    }

    public function test_the_gallery_dialog_offers_the_free_web_zip(): void
    {
        $web = 'id="pin-web" href="'.e(route('gallery.zip', ['photographer' => 'jonas', 'gallery' => $this->album->slug, 'size' => 'web'])).'"';
        $this->get($this->urlOf($this->album))->assertOk()->assertDontSee('pin-web', false);

        $this->album->forceFill(['pin_web_free' => true])->save();
        $this->get($this->urlOf($this->album))->assertOk()->assertSee($web, false);
        // Vienos nuotraukos puslapyje web dydžio nuoroda jau yra.
        $this->get($this->photoUrlOf($this->photo))->assertOk()->assertDontSee('pin-web', false);

        // Be web dydžio „?size=web“ būtų originalai: nesiūloma.
        Preview::query()->where('variant', 'web')->delete();
        $this->get($this->urlOf($this->album))->assertOk()->assertDontSee('pin-web', false);
    }

    public function test_the_dialog_names_the_sizes_by_their_purpose(): void
    {
        $this->album->forceFill(['pin_web_free' => true])->save();

        $this->get($this->urlOf($this->album))->assertOk()->assertSeeText('Atsisiųsti telefonui ir socialiniams tinklams be PIN');
        $this->get($this->photoUrlOf($this->photo))->assertOk();
        $this->assertSame('1 nuotrauka, spausdinimui', $this->config()['texts']['photo']);
    }

    // ------------------------------------------------------------ kartu su el. paštu

    public function test_the_email_field_is_there_only_while_the_address_is_needed(): void
    {
        $this->assertFalse($this->config()['email']);

        $this->album->forceFill(['guest_email_ask' => GuestEmailAsk::Download])->save();
        $this->assertTrue($this->config()['email']);

        $this->postJson($this->urlOf($this->album).'/favorites/guest', ['email' => 'ona@example.test'])->assertOk();
        $this->assertFalse($this->config()['email']);

        Guest::query()->delete();
        $this->assertTrue($this->config()['email']);
    }

    // ------------------------------------------------------------ pagalbininkai

    /**
     * @return array{url: string, email: bool}
     */
    private function config(): array
    {
        $html = (string) $this->get($this->photoUrlOf($this->photo))->assertOk()->getContent();
        $this->assertSame(1, preg_match('/<script type="application\/json" id="pin-config">(.*?)<\/script>/s', $html, $match));
        $config = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($this->pinUrl(), $config['url']);

        return $config;
    }

    /**
     * @param  TestResponse<Response>  $page
     */
    private function marked(TestResponse $page, string $url): bool
    {
        $this->assertSame(1, preg_match('/<a [^>]*href="'.preg_quote($url, '/').'"[^>]*>/', (string) $page->getContent(), $match), $url);

        return str_contains($match[0], ' data-needs-pin');
    }

    private function assertNoDialog(): void
    {
        foreach ([$this->urlOf($this->album), $this->photoUrlOf($this->photo)] as $url) {
            $this->get($url)->assertOk()->assertDontSee('pin-dialog', false)->assertDontSee('pin.js', false)->assertDontSee('data-needs-pin', false);
        }
    }

    /**
     * @return TestResponse<Response>
     */
    private function enter(mixed $pin): TestResponse
    {
        return $this->postJson($this->pinUrl(), $pin === null ? [] : ['pin' => $pin]);
    }

    private function pinUrl(): string
    {
        return $this->urlOf($this->album).'/pin';
    }

    private function webUrl(): string
    {
        return route('gallery.photo.web', ['photographer' => 'jonas', 'gallery' => $this->album->slug, 'photo' => $this->photo->id]);
    }
}
