<?php

namespace Tests\Feature\Landing;

use App\Enums\Plan;
use App\Models\Account;
use App\Services\AlbumCreator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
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

    public function test_lt_landing_renders_meta_config_price_quota_d291_and_links(): void
    {
        config([
            'ftdsk.landing.enabled' => true,
            'ftdsk.landing.signup_url' => null,
            'ftdsk.landing.demo_url' => null,
            'ftdsk.landing.contact_phone' => null,
            'ftdsk.landing.contact_email' => 'hello@jodians.com',
            'ftdsk.landing.company_name' => 'MB Jodian',
        ]);

        $this->assertArrayNotHasKey('yearly_savings_cents', config('ftdsk.landing'));

        $response = $this->get('/');

        $response->assertOk()
            ->assertSee('<html lang="lt">', false)
            ->assertDontSee('noindex', false)
            ->assertSee('<link rel="canonical" href="'.route('home').'">', false)
            ->assertSee('<link rel="alternate" hreflang="lt" href="'.route('home').'">', false)
            ->assertSee('<link rel="alternate" hreflang="en" href="'.route('home.en').'">', false)
            ->assertSee('<link rel="alternate" hreflang="x-default" href="'.route('home').'">', false)
            ->assertSee('<link rel="preload" href="'.asset('fonts/archivo-var.woff2').'" as="font" type="font/woff2" crossorigin>', false)
            ->assertSee("19,90\u{00A0}€", false)
            ->assertSeeText('15 GB')
            ->assertSeeInOrder([
                '<h1',
                __('landing.hero.unlimited_note', [], 'lt').' <a href="'.route('beta.terms').'">'.__('landing.footer.terms', [], 'lt').'</a>',
                __('landing.hero.lead', [], 'lt'),
                '<footer',
                'href="'.route('beta.terms').'"',
                '</footer>',
            ], false)
            ->assertSee('href="'.route('home.en').'"', false)
            ->assertSee('href="'.route('login').'"', false)
            ->assertSee('href="#pavyzdys"', false)
            ->assertSee('mailto:hello@jodians.com', false)
            ->assertSeeText('MB Jodian')
            ->assertDontSee('tel:', false)
            ->assertDontSee('Privatumas')
            ->assertDontSee('security@ftd.sk')
            ->assertDontSee(__('landing.footer.report', [], 'lt'))
            ->assertDontSee('<script', false)
            ->assertDontSee('fonts.googleapis.com', false);

        config(['ftdsk.landing.price_monthly_cents' => 2490]);
        $this->get('/')->assertOk()->assertSee("24,90\u{00A0}€", false);
    }

    public function test_en_landing_renders_english_locale_price_format_and_d291(): void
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
            ->assertSeeInOrder([
                '<h1',
                __('landing.hero.unlimited_note', [], 'en').' <a href="'.route('beta.terms').'">'.__('landing.footer.terms', [], 'en').'</a>',
                __('landing.hero.lead', [], 'en'),
                '<footer',
                'href="'.route('beta.terms').'"',
                '</footer>',
            ], false)
            ->assertSee('href="'.route('home').'"', false)
            ->assertSeeText(__('landing.hero.title_line_1', [], 'en'))
            ->assertSeeText(__('landing.nav.switch_lang', [], 'en'))
            ->assertDontSee(__('landing.footer.report', [], 'en'));
    }

    public function test_report_link_appears_in_footer_only_when_report_route_exists(): void
    {
        config(['ftdsk.landing.enabled' => true]);

        $this->get('/')->assertOk()->assertDontSee(__('landing.footer.report', [], 'lt'));
        $this->get('/en')->assertOk()->assertDontSee(__('landing.footer.report', [], 'en'));

        Route::get('/pranesti', fn () => '')->name('report');
        app('router')->getRoutes()->refreshNameLookups();

        $this->get('/')
            ->assertOk()
            ->assertSeeInOrder(['<footer', 'href="'.route('report').'"', __('landing.footer.report', [], 'lt'), '</footer>'], false);

        $this->get('/en')
            ->assertOk()
            ->assertSeeInOrder(['<footer', 'href="'.route('report').'"', __('landing.footer.report', [], 'en'), '</footer>'], false);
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
