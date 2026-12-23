<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Piešiniai tuščiuose ir tarnybiniuose ekranuose: kabinetas be albumų, „Patikrink paštą“ (prisijungimas ir registracija), 404.
 */
class EmptyArtTest extends TestCase
{
    use RefreshDatabase;

    private const ART = '<svg class="art"';

    private const HEADING = '<h1 class="title display-font">';

    public function test_an_empty_cabinet_shows_the_drawing_and_one_way_to_start(): void
    {
        $device = $this->signIn();

        $response = $this->asDevice($device)->get(route('app.albums'))
            ->assertOk()
            ->assertSeeInOrder([
                'id="account-email"',
                self::ART,
                self::HEADING.__('ftdsk.albums.empty').'</h1>',
                __('ftdsk.albums.empty_lead'),
                'href="'.route('app.albums.create').'"',
            ], false);

        $html = (string) $response->getContent();
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertSame(1, substr_count($html, 'href="'.route('app.albums.create').'"'));
    }

    public function test_a_cabinet_with_an_album_has_the_list_and_no_drawing(): void
    {
        $device = $this->signIn();
        $this->asDevice($device)->post(route('app.albums.store'), ['title' => 'Jono krikštynos'])->assertRedirect();

        $this->asDevice($device)->get(route('app.albums'))
            ->assertOk()
            ->assertSee('Jono krikštynos')
            ->assertSee('<h1 class="title">'.__('ftdsk.albums.title').'</h1>', false)
            ->assertDontSee(self::ART, false)
            ->assertDontSee(__('ftdsk.albums.empty'));
    }

    public function test_the_login_mail_screen_shows_the_envelope(): void
    {
        $this->asNewBrowser()->withSession(['login_sent' => 'jonas@example.com'])->get(route('login'))
            ->assertOk()
            ->assertSeeInOrder([self::ART, self::HEADING.__('ftdsk.login.sent.title')], false)
            ->assertSee('art__slide', false);
    }

    public function test_the_registration_mail_screen_shows_the_envelope(): void
    {
        $this->asNewBrowser()->withSession(['register_sent' => 'jonas@example.com'])->get(route('register'))
            ->assertOk()
            ->assertSeeInOrder([self::ART, self::HEADING.__('register.sent.title')], false)
            ->assertSee('art__slide', false);
    }

    public function test_a_missing_page_shows_a_still_drawing(): void
    {
        $this->get('/tokio-puslapio-nera')
            ->assertNotFound()
            ->assertSeeInOrder([self::ART, self::HEADING.__('ftdsk.errors.not_found.title')], false)
            ->assertDontSee('art__slide', false)
            ->assertDontSee('art__fan', false);
    }

    public function test_drawings_are_hidden_from_screen_readers_and_take_colours_only_from_the_stylesheet(): void
    {
        $files = glob(resource_path('views/partials/art/*.blade.php')) ?: [];
        $this->assertNotSame([], $files);

        foreach ($files as $file) {
            $svg = (string) file_get_contents($file);
            $this->assertStringContainsString('aria-hidden="true"', $svg, $file);
            $this->assertDoesNotMatchRegularExpression('/\s(style|fill|stroke)=/', $svg, $file);
        }
    }
}
