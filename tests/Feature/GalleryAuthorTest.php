<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * D-121: fotografo blokas galerijos pabaigoje. Jį mato svečiai, todėl svetima schema negali atsidurti puslapyje net
 * tada, kai ji kaip nors įrašyta į duomenų bazę.
 */
class GalleryAuthorTest extends TestCase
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

    public function test_an_account_with_nothing_filled_in_keeps_the_old_line_without_links_or_a_button(): void
    {
        $this->get($this->urlOf($this->album))
            ->assertOk()
            ->assertSee('Fotografas: jonas')
            ->assertDontSee('gallery__author', false)
            ->assertDontSee('gallery__links', false)
            ->assertDontSee('instagram.com', false)
            ->assertDontSee('Užsisakyti fotosesiją')
            ->assertDontSee('rel="noreferrer nofollow"', false);
    }

    public function test_a_filled_profile_shows_the_name_both_links_and_the_booking_button_above_the_signature(): void
    {
        $this->account->forceFill([
            'display_name' => 'Ona Žėrutė',
            'website_url' => 'https://www.zerute.lt/apie',
            'instagram' => 'ona.foto',
            'booking_url' => 'https://zerute.lt/uzsakymas?a=1&b=2',
        ])->save();

        $this->get($this->urlOf($this->album))
            ->assertOk()
            ->assertSeeInOrder([
                '<p class="gallery__author">Ona Žėrutė</p>',
                'href="https://www.zerute.lt/apie" rel="noreferrer nofollow">zerute.lt</a>',
                'href="https://www.instagram.com/ona.foto/" rel="noreferrer nofollow">Instagram: @ona.foto</a>',
                'class="button" href="https://zerute.lt/uzsakymas?a=1&amp;b=2" rel="noreferrer nofollow">Užsisakyti fotosesiją</a>',
                'gallery__signature',
            ], false)
            ->assertDontSee('Fotografas: jonas');
    }

    public function test_links_without_a_name_keep_the_old_line_above_them(): void
    {
        $this->account->forceFill(['instagram' => 'ona'])->save();

        $this->get($this->urlOf($this->album))
            ->assertSeeInOrder(['Fotografas: jonas', 'https://www.instagram.com/ona/'], false)
            ->assertDontSee('Užsisakyti fotosesiją');
    }

    public function test_a_foreign_scheme_that_got_into_the_database_is_never_printed(): void
    {
        // Pro formą tokios reikšmės neįrašomos (PhotographerProfileTest); čia – tiesiai į lentelę.
        $this->account->forceFill([
            'website_url' => 'javascript:alert(1)',
            'instagram' => '../"onclick="x',
            'booking_url' => 'data:text/html,<script>alert(1)</script>',
        ])->save();

        $this->get($this->urlOf($this->album))
            ->assertOk()
            ->assertSee('Fotografas: jonas')
            ->assertDontSee('javascript:', false)
            ->assertDontSee('data:text', false)
            ->assertDontSee('onclick', false)
            ->assertDontSee('gallery__links', false)
            ->assertDontSee('Užsisakyti fotosesiją');
    }

    public function test_the_name_is_printed_as_text_not_as_markup(): void
    {
        $this->account->forceFill(['display_name' => '<img src=x onerror=alert(1)>'])->save();

        $this->get($this->urlOf($this->album))
            ->assertDontSee('<img src=x', false)
            ->assertSee('&lt;img src=x onerror=alert(1)&gt;', false);
    }

    public function test_a_locked_gallery_does_not_show_the_photographer_block(): void
    {
        $this->account->forceFill(['display_name' => 'Ona Žėrutė', 'booking_url' => 'https://zerute.lt/u'])->save();
        $this->album->forceFill(['access_mode' => AccessMode::Password, 'password_hash' => Hash::make('paslaptis')])->save();

        $this->asNewBrowser()->get($this->urlOf($this->album))
            ->assertOk()
            ->assertSee('name="password"', false)
            ->assertDontSee('Ona Žėrutė')
            ->assertDontSee('https://zerute.lt/u', false);
    }
}
