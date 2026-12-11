<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * F1: fotografas pervadina galeriją ir nurodo fotosesijos datą; adresas lieka tas pats.
 */
class AlbumDetailsTest extends TestCase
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

    public function test_the_guest_sees_the_new_title_and_date_at_the_same_address(): void
    {
        $address = $this->urlOf($this->album);
        $slug = $this->album->slug;

        $this->asDevice($this->ownerDevice)->get($this->screen())->assertOk()->assertSee('value="Vestuvės"', false);
        $this->post($this->screen(), ['title' => 'Onos ir Jono vestuvės', 'shot_on' => '2026-06-13'])
            ->assertRedirect($this->screen());

        $this->album->refresh();
        $this->assertSame([$slug, '2026-06-13'], [$this->album->slug, $this->album->shot_on?->format('Y-m-d')]);
        $this->asNewBrowser()->get($address)->assertOk()
            ->assertSee('Onos ir Jono vestuvės')
            ->assertSee('datetime="2026-06-13"', false);
        $this->asDevice($this->ownerDevice)->get(route('app.albums'))->assertSee('2026-06-13');

        // Tuščia data ją pašalina.
        $this->post($this->screen(), ['title' => 'Onos ir Jono vestuvės', 'shot_on' => ''])->assertSessionHasNoErrors();
        $this->assertNull($this->album->refresh()->shot_on);
    }

    public function test_an_empty_title_and_a_broken_date_change_nothing(): void
    {
        $this->asDevice($this->ownerDevice)->post($this->screen(), ['title' => '   ', 'shot_on' => '13/06/2026'])
            ->assertSessionHasErrors(['title', 'shot_on']);
        $this->post($this->screen(), ['title' => str_repeat('a', 201)])->assertSessionHasErrors('title');

        $this->assertSame(['Vestuvės', null], [$this->album->refresh()->title, $this->album->shot_on]);
    }

    public function test_only_the_owner_changes_the_details(): void
    {
        $stranger = $this->signIn();

        $this->asDevice($stranger)->get($this->screen())->assertNotFound();
        $this->asDevice($stranger)->post($this->screen(), ['title' => 'Svetimas'])->assertNotFound();
        $this->asNewBrowser()->post($this->screen(), ['title' => 'Niekieno'])->assertUnauthorized();

        $this->assertSame('Vestuvės', $this->album->refresh()->title);
    }

    private function screen(): string
    {
        return route('app.albums.details', ['album' => $this->album->id]);
    }
}
