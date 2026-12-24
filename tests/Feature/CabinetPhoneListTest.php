<?php

namespace Tests\Feature;

use App\Uploads\DeclaredFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Kabinetas telefone: meniu mygtukas ir albumų sąrašo kortelės (išvaizdą tikrina tests/browser/menu.mjs).
 */
class CabinetPhoneListTest extends TestCase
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

    public function test_cabinet_pages_carry_the_menu_button_around_the_same_links(): void
    {
        foreach (['app.albums', 'app.trash', 'app.devices', 'app.profile'] as $route) {
            $this->asDevice($this->ownerDevice)->get(route($route))->assertOk()
                ->assertSeeInOrder(['js/menu.js', 'data-menu-toggle', 'class="bar__links"', 'href="'.route('app.albums').'"', 'href="'.route('app.profile').'"'], false)
                ->assertSee('data-close="'.__('ftdsk.nav.close').'"', false);
        }
    }

    public function test_the_list_names_the_photo_count_and_shows_progress_only_while_uploading(): void
    {
        $this->ready('a.jpg');
        $count = trans_choice('ftdsk.gallery.count', 1, ['count' => 1]);

        $list = $this->asDevice($this->ownerDevice)->get(route('app.albums'))->assertOk()
            ->assertSee('<span class="table__narrow">'.$count.'</span>', false)
            ->assertDontSee('table__progress', false);

        // Tie kabliukai, kuriuos stiliai dėlioja į kortelę (tests/browser/menu.mjs juos atkartoja).
        foreach (['page--albums', 'albums__head', 'table--albums', 'table__cover', 'table__name', 'table__title', 'table__add', 'table__date', 'table__count', 'table__wide', 'table__state', 'table__access', 'bar__toggle'] as $hook) {
            $list->assertSee($hook, false);
        }

        $this->transitions->startUpload($this->album, new DeclaredFile('b.jpg', 1000), now()->addHour());

        $this->asDevice($this->ownerDevice)->get(route('app.albums'))->assertOk()
            ->assertSee('<div class="meter__fill" style="width: 50%"></div>', false);
    }
}
