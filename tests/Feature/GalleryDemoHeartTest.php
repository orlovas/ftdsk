<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Pavyzdinių galerijų paskyra (ftdsk.landing.demo_account): širdelės el. pašto neklausia ir niekur nesaugomos.
 * Kitų paskyrų galerijose niekas nesikeičia.
 */
class GalleryDemoHeartTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpGallery();
        $this->ready('a.jpg');
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    public function test_demo_account_gallery_marks_hearts_locally_and_offers_no_marked_download(): void
    {
        config(['ftdsk.landing.demo_account' => 'jonas']);

        $html = $this->get($this->urlOf($this->album))->assertOk()->getContent();

        $this->assertStringContainsString('"demo":true', $html);
        // Pažymėtų atsisiuntimui serveris turi žinoti žymas, o jų pavyzdyje ten nėra.
        $this->assertStringNotContainsString('data-selection-scope="favorites"', $html);
    }

    public function test_other_galleries_keep_the_server_side_hearts(): void
    {
        foreach ([null, 'pavyzdys'] as $demoAccount) {
            config(['ftdsk.landing.demo_account' => $demoAccount]);

            $html = $this->get($this->urlOf($this->album))->assertOk()->getContent();

            $this->assertStringNotContainsString('"demo":', $html);
            $this->assertStringContainsString('data-selection-scope="favorites"', $html);
        }
    }
}
