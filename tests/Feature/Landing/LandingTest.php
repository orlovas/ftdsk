<?php

namespace Tests\Feature\Landing;

use App\Enums\Plan;
use App\Models\Account;
use App\Services\AlbumCreator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_when_disabled_home_keeps_stub_with_noindex_and_en_returns_404(): void
    {
        config(['ftdsk.landing.enabled' => false]);

        $this->get('/')
            ->assertOk()
            ->assertSee('noindex', false)
            ->assertSeeText(__('ftdsk.home.title', [], 'lt'))
            ->assertDontSeeText(__('landing.hero.title_line_1', [], 'lt'));

        $this->get('/en')->assertNotFound();
    }

    public function test_lt_landing_renders_meta_config_price_quota_and_links(): void
    {
        config([
            'ftdsk.landing.enabled' => true,
            'ftdsk.landing.price_monthly_cents' => 2490,
            'ftdsk.landing.signup_url' => null,
            'ftdsk.landing.demo_url' => null,
            'ftdsk.landing.contact_phone' => null,
            'ftdsk.landing.contact_email' => 'hello@jodians.com',
            'ftdsk.landing.company_name' => 'MB Jodian',
        ]);

        $response = $this->get('/');

        $response->assertOk()
            ->assertSee('<html lang="lt">', false)
            ->assertDontSee('noindex', false)
            ->assertSee('<link rel="canonical" href="'.route('home').'">', false)
            ->assertSee('<link rel="alternate" hreflang="lt" href="'.route('home').'">', false)
            ->assertSee('<link rel="alternate" hreflang="en" href="'.route('home.en').'">', false)
            ->assertSee('<link rel="alternate" hreflang="x-default" href="'.route('home').'">', false)
            ->assertSee('<link rel="preload" href="'.asset('fonts/archivo-var.woff2').'" as="font" type="font/woff2" crossorigin>', false)
            ->assertSeeText('24,90 €')
            ->assertSeeText('15 GB')
            ->assertSee('href="'.route('home.en').'"', false)
            ->assertSee('href="'.route('login').'"', false)
            ->assertSee('href="#pavyzdys"', false)
            ->assertSee('href="'.route('beta.terms').'"', false)
            ->assertSee('mailto:hello@jodians.com', false)
            ->assertSeeText('MB Jodian')
            ->assertDontSee('tel:', false)
            ->assertDontSee('Privatumas')
            ->assertDontSee('security@ftd.sk')
            ->assertDontSee('<script', false)
            ->assertDontSee('fonts.googleapis.com', false);
    }

    public function test_en_landing_renders_english_locale_and_price_format(): void
    {
        config([
            'ftdsk.landing.enabled' => true,
            'ftdsk.landing.price_monthly_cents' => 2490,
        ]);

        $response = $this->get('/en');

        $response->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertDontSee('noindex', false)
            ->assertSee('<link rel="canonical" href="'.route('home.en').'">', false)
            ->assertSee('<link rel="alternate" hreflang="lt" href="'.route('home').'">', false)
            ->assertSeeText('€24.90')
            ->assertSeeText('15 GB')
            ->assertSee('href="'.route('home').'"', false)
            ->assertSeeText(__('landing.hero.title_line_1', [], 'en'))
            ->assertSeeText(__('landing.nav.switch_lang', [], 'en'));
    }

    public function test_custom_signup_demo_phone_and_empty_company_settings(): void
    {
        config([
            'ftdsk.landing.enabled' => true,
            'ftdsk.landing.signup_url' => 'https://ftd.sk/register',
            'ftdsk.landing.demo_url' => 'https://ftd.sk/demo/galerija',
            'ftdsk.landing.contact_phone' => '+370 600 00000',
            'ftdsk.landing.company_name' => '',
            'ftdsk.landing.contact_email' => '',
        ]);

        $this->get('/')
            ->assertOk()
            ->assertSee('href="https://ftd.sk/register"', false)
            ->assertSee('href="https://ftd.sk/demo/galerija"', false)
            ->assertSee('href="tel:+37060000000"', false)
            ->assertSeeText('+370 600 00000')
            ->assertDontSee('mailto:', false)
            ->assertDontSee('Lietuva');
    }

    public function test_two_segment_gallery_routes_are_not_affected(): void
    {
        config(['ftdsk.landing.enabled' => true]);

        $account = new Account(['plan' => Plan::Free]);
        $account->slug = 'jonas';
        $account->email = 'jonas@example.com';
        $account->save();
        $album = app(AlbumCreator::class)->createDraft($account, 'Vestuvės');
        $album->forceFill(['published_at' => now()])->save();

        $this->get(route('gallery.show', ['photographer' => $account->slug, 'gallery' => $album->slug]))
            ->assertOk()
            ->assertSeeText('Vestuvės');

        $this->get('/en/'.$album->slug)->assertNotFound();
    }
}
