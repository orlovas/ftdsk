<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * F5: galerijos skyriai iš poaplankių.
 */
class GallerySectionsTest extends TestCase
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

    public function test_subfolders_become_sections_in_natural_order_after_the_photos_without_a_folder(): void
    {
        $late = $this->ready('10 diena/a.jpg');
        $early = $this->ready('2 diena/vidinis/b.jpg');
        $loose = $this->ready('c.jpg');

        $this->get($this->urlOf($this->album))
            ->assertOk()
            ->assertSee('href="#s-2-diena"', false)
            ->assertSeeInOrder(['id="'.$loose->id.'"', 'id="s-2-diena"', 'id="'.$early->id.'"', 'id="s-10-diena"', 'id="'.$late->id.'"'], false)
            // Numeriai eina per visus skyrius.
            ->assertSeeInOrder(['alt="'.__('ftdsk.gallery.photo', ['number' => 1]).'"', 'alt="'.__('ftdsk.gallery.photo', ['number' => 3]).'"'], false);
    }

    public function test_the_photo_page_walks_through_the_sections_in_the_same_order(): void
    {
        $inFolder = $this->ready('Ceremonija/a.jpg');
        $loose = $this->ready('b.jpg');

        $this->get($this->photoUrlOf($loose))->assertOk()->assertSee('href="'.$this->photoUrlOf($inFolder).'"', false)->assertSee('1 / 2');
        $this->get($this->photoUrlOf($inFolder))->assertOk()->assertSee('href="'.$this->photoUrlOf($loose).'"', false)->assertSee('2 / 2');
    }

    public function test_a_gallery_without_subfolders_has_no_headings_and_names_that_share_an_anchor_get_numbers(): void
    {
        $this->ready('a.jpg');

        $this->get($this->urlOf($this->album))->assertDontSee('gallery__section', false);

        $this->ready('Šventė/b.jpg');
        $this->ready('Svente/c.jpg');

        $this->get($this->urlOf($this->album))->assertSee('id="s-svente"', false)->assertSee('id="s-2-svente"', false);
    }

    public function test_folders_that_look_like_the_same_number_stay_separate_and_follow_the_lithuanian_alphabet(): void
    {
        foreach (['Vakaras/a.jpg', '1/b.jpg', '01/c.jpg', 'Šventė/d.jpg'] as $name) {
            $this->ready($name);
        }

        $this->get($this->urlOf($this->album))->assertOk()
            ->assertSee('id="s-1"', false)->assertSee('id="s-01"', false)
            ->assertSeeInOrder(['id="s-svente"', 'id="s-vakaras"'], false);
    }
}
