<?php

namespace Tests\Feature;

use App\Support\DisplayTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Užblokuotos galerijos kabineto puslapis nerodo „Galerija paskelbta, nuoroda veikia“ šalia blokavimo žinutės.
 */
class BlockedStateTextTest extends TestCase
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

    public function test_blocked_published_gallery_hides_share_state_in_cabinet(): void
    {
        $this->album->forceFill([
            'blocked_at' => now(),
            'blocked_reason' => 'Svetimos nuotraukos.',
        ])->save();

        $blockedText = __('ftdsk.blocked.owner', [
            'date' => DisplayTime::format($this->album->blocked_at),
            'reason' => 'Svetimos nuotraukos.',
            'email' => (string) config('ftdsk.landing.contact_email'),
        ]);

        $this->asDevice($this->ownerDevice)
            ->get(route('app.albums.show', ['album' => $this->album->id]))
            ->assertOk()
            ->assertSee($blockedText)
            ->assertDontSee(__('ftdsk.share.state.published'))
            ->assertDontSee('id="share"', false)
            ->assertDontSee('id="upload-config"', false)
            ->assertDontSee('js/share.js', false);
    }

    public function test_unblocked_published_gallery_keeps_share_block_in_cabinet(): void
    {
        $response = $this->asDevice($this->ownerDevice)
            ->get(route('app.albums.show', ['album' => $this->album->id]))
            ->assertOk()
            ->assertSee('id="share"', false)
            ->assertSee('id="upload-config"', false)
            ->assertSee('js/share.js', false);

        $matched = preg_match('/<script\s+type="application\/json"\s+id="upload-config">(.*?)<\/script>/s', $response->getContent(), $found);
        $this->assertSame(1, $matched);

        $config = json_decode($found[1], true);
        $this->assertIsArray($config);
        $this->assertSame(__('ftdsk.share.state.published'), $config['share']['state']);
    }
}
