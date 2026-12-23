<?php

namespace Tests\Feature;

use App\Zip\ZipPartBuilder;
use App\Zip\ZipReconciler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Piešinys ZIP puslapyje: matomas, kol bent viena dalis ruošiama, ir dingsta, kai paruoštos visos.
 */
class ZipWaitingArtTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    private const ART = '<svg class="art" width="84" height="68"';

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

    public function test_the_drawing_stands_above_the_waiting_line_until_every_part_is_ready(): void
    {
        config(['ftdsk.zip.max_files' => 1]);
        $this->uploaded('a.jpg');
        $this->uploaded('b.jpg');
        $this->travel((int) config('ftdsk.publication.quiet_minutes'))->minutes();
        [$first, $second] = array_values(app(ZipReconciler::class)->reconcile($this->album->refresh())->all());

        $this->assertWaiting();
        app(ZipPartBuilder::class)->build($first);
        $this->assertWaiting();
        app(ZipPartBuilder::class)->build($second);

        $this->get($this->zipUrl())
            ->assertOk()
            ->assertDontSee('art__drop', false)
            ->assertDontSee('zip__waiting', false)
            ->assertDontSeeText(__('ftdsk.gallery.zip.waiting'));
    }

    public function test_an_empty_gallery_has_no_drawing(): void
    {
        $this->get($this->zipUrl())->assertOk()->assertDontSee(self::ART, false);
    }

    private function assertWaiting(): void
    {
        $html = (string) $this->get($this->zipUrl())
            ->assertOk()
            ->assertSeeInOrder([self::ART, 'role="status">'.__('ftdsk.gallery.zip.waiting'), 'id="zip-parts"'], false)
            ->getContent();

        $this->assertSame(1, substr_count($html, '<svg'));
    }

    private function zipUrl(): string
    {
        return route('gallery.zip', ['photographer' => 'jonas', 'gallery' => $this->album->slug]);
    }
}
