<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Http\GuestLocale;
use App\Models\Photo;
use App\Models\Preview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Atrinktų nuotraukų ir skyriaus atsisiuntimo sąsaja (selection-phone, D-442, D-446, D-447):
 * be JS mygtukai ir langas paslėpti, laikinas slaptažodis mygtukų negauna, web matomas tik kai jį turi visos skyriaus nuotraukos.
 */
class GallerySelectionUiTest extends TestCase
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

    public function test_open_gallery_renders_hidden_controls_and_config_with_web_info(): void
    {
        $withWeb = $this->ready('Ceremonija/a.jpg');
        $withoutWeb = $this->ready('Portretai/b.jpg');
        $this->withWebSize($withWeb, 250);

        $html = (string) $this->get($this->urlOf($this->album))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/id="favorites-download"[^>]*hidden/', $html);
        $this->assertMatchesRegularExpression('/button--outline[^>]*id="favorites-download"/', $html);
        // „Pateikta“ eilutėje – tas pats atsisiuntimas: sąrašas užrakintas tik keisti.
        $this->assertMatchesRegularExpression('/id="favorites-done"[^>]*>.*button--outline[^>]*id="favorites-download-done"[^>]*data-selection-scope="favorites"[^>]*hidden/s', $html);
        $this->assertMatchesRegularExpression('/data-selection-scope="section"[^>]*data-selection-section="Ceremonija"[^>]*hidden/', $html);
        $this->assertStringContainsString('id="selection-dialog"', $html);
        $this->assertStringContainsString('js/selection.js', $html);

        preg_match('#<script type="application/json" id="selection-config">(.*?)</script>#s', $html, $found);
        $config = json_decode($found[1], true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame([$withoutWeb->id], $config['missingWeb']);
        $this->assertTrue($config['sections']['Ceremonija']['allWeb']);
        $this->assertSame(1000, $config['sections']['Ceremonija']['originalBytes']);
        $this->assertSame(250, $config['sections']['Ceremonija']['webBytes']);
        $this->assertFalse($config['sections']['Portretai']['allWeb']);
        $this->assertSame(route('gallery.selection', ['photographer' => 'jonas', 'gallery' => $this->album->slug]), $config['urls']['manifest']);
        $this->assertMatchesRegularExpression('/class="button gallery__download"/', $html);

        $mixed = $this->ready('Ceremonija/c.jpg');
        $html2 = (string) $this->get($this->urlOf($this->album))->assertOk()->getContent();
        $config2 = $this->selectionConfig($html2);
        $this->assertFalse($config2['sections']['Ceremonija']['allWeb']);
        $this->assertContains($mixed->id, $config2['missingWeb']);
    }

    public function test_temporary_password_gallery_has_no_selection_buttons_or_dialog(): void
    {
        $this->ready('Ceremonija/a.jpg');
        $this->album->forceFill([
            'access_mode' => AccessMode::Temporary,
            'temp_password_hash' => Hash::make('laikinas'),
            'temp_password_expires_at' => now()->addDay(),
        ])->save();
        $this->post($this->urlOf($this->album), ['password' => 'laikinas']);

        $html = (string) $this->get($this->urlOf($this->album))->assertOk()->getContent();

        $this->assertStringNotContainsString('favorites-download', $html);
        $this->assertStringNotContainsString('data-selection-open', $html);
        $this->assertStringNotContainsString('selection-dialog', $html);
        $this->assertStringNotContainsString('js/selection.js', $html);
    }

    public function test_locked_and_closed_galleries_render_no_selection_controls(): void
    {
        $this->ready('Ceremonija/a.jpg');
        $this->album->forceFill(['access_mode' => AccessMode::Password, 'password_hash' => Hash::make('slaptas')])->save();
        $this->assertStringNotContainsString('selection-dialog', (string) $this->get($this->urlOf($this->album))->assertOk()->getContent());

        $this->album->forceFill(['access_mode' => AccessMode::Closed])->save();
        $this->assertStringNotContainsString('selection-dialog', (string) $this->get($this->urlOf($this->album))->assertForbidden()->getContent());
    }

    public function test_texts_follow_guest_locale(): void
    {
        $this->ready('Ceremonija/a.jpg');

        $lt = $this->selectionConfig((string) $this->withCookie(GuestLocale::cookieName(), 'lt')->get($this->urlOf($this->album))->assertOk()->getContent())['texts'];
        $en = $this->selectionConfig((string) $this->withCookie(GuestLocale::cookieName(), 'en')->get($this->urlOf($this->album))->assertOk()->getContent())['texts'];

        $this->assertSame('Atsisiųsti pažymėtas', $lt['title_favorites']);
        $this->assertSame('Download marked', $en['title_favorites']);
        $this->assertSame('Paruošti :range', $lt['prepare']);
        $this->assertSame('Prepare :range', $en['prepare']);
    }

    /** @return array<string, mixed> */
    private function selectionConfig(string $html): array
    {
        preg_match('#<script type="application/json" id="selection-config">(.*?)</script>#s', $html, $found);

        return json_decode($found[1], true, flags: JSON_THROW_ON_ERROR);
    }

    private function withWebSize(Photo $photo, int $bytes): void
    {
        $preview = new Preview;
        $preview->photo_id = $photo->id;
        $preview->variant = 'web';
        $preview->key = Photo::previewKey($this->album->id, $photo->id, 'web', substr(md5($photo->id.'web'), 0, 16), 'jpg');
        $preview->bytes = $bytes;
        $preview->save();
    }
}
