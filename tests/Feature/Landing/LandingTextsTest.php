<?php

namespace Tests\Feature\Landing;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 2026-12-30 patvirtinti pagrindinio puslapio tekstai: apibrėžimas virš ir po antrašte, tarifai, ftdsk+ pabaiga. */
class LandingTextsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ftdsk.landing.enabled' => true,
            'ftdsk.landing.signup_url' => null,
            'ftdsk.landing.plus_from' => '2027-03',
            'ftdsk.billing.enabled' => false,
        ]);
    }

    public function test_the_page_says_what_ftdsk_is_around_the_headline(): void
    {
        foreach ([
            '/' => ['Nuotraukų galerijos fotografams', 'ftdsk – paslauga fotografams, kuria perduodate nuotraukas klientams'],
            '/en' => ['Photo galleries for photographers', 'ftdsk is a service photographers use to deliver photos to clients'],
        ] as $path => [$kicker, $lead]) {
            $this->get($path)->assertOk()->assertSeeInOrder([$kicker, '<h1', $lead], false);
        }
    }

    public function test_both_plans_list_what_the_terms_promise(): void
    {
        foreach ([
            '/' => ['Širdelės, skaidrės ir atsisiuntimas su PIN kodu', 'RAW failai iki 1 TB', 'Saugome vieną RAW failų kopiją.', 'GIF iki 25 MB', 'Atvira'],
            '/en' => ['Favorites, slideshows and downloads with a PIN', 'RAW files up to 1 TB', 'RAW files are stored as a single copy.', 'GIF up to 25 MB', 'Open'],
        ] as $path => $texts) {
            $response = $this->get($path)->assertOk();

            foreach ($texts as $text) {
                $response->assertSeeText($text);
            }
        }

        $this->get('/')->assertDontSeeText('Vieša');
    }

    public function test_while_billing_is_off_the_plus_plan_registers_and_says_when_it_can_be_bought(): void
    {
        foreach ([
            '/' => ['Pradėti nemokamai', 'ftdsk+ bus galima įsigyti nuo 2027 m. kovo.'],
            '/en' => ['Start free', 'ftdsk+ will be available to buy from March 2027.'],
        ] as $path => [$cta, $from]) {
            $plan = $this->plusPlan($path);
            $this->assertSame([[route('register'), $cta]], $this->links($plan, 'landing-plan__cta'));
            $this->assertStringContainsString($from, $plan->textContent);
        }

        config(['ftdsk.billing.enabled' => true]);

        foreach (['/' => 'ftdsk+ bus galima', '/en' => 'will be available to buy'] as $path => $from) {
            $plan = $this->plusPlan($path);
            $locale = $path === '/en' ? 'en' : 'lt';
            $this->assertSame([[route('register'), __('landing.pricing.plus.cta', [], $locale)]], $this->links($plan, 'landing-plan__cta'));
            $this->assertStringNotContainsString($from, $plan->textContent);
        }
    }

    public function test_the_end_of_plus_is_stated_under_the_prices_without_softening(): void
    {
        $this->get('/')->assertOk()->assertSeeTextInOrder([
            'Pasibaigus ftdsk+:',
            'praėjus 90 dienų galime ištrinti nuotraukas, kurios viršija 15 GB. Prieš tai parašysime el. paštu ir leisime pasirinkti, kuriuos albumus palikti.',
        ]);
        $this->get('/en')->assertOk()->assertSeeTextInOrder([
            'When ftdsk+ ends:',
            'after 90 days we may delete photos above 15 GB. We will email you first and let you choose which albums to keep.',
        ]);
    }

    public function test_pricing_is_in_the_menu_on_a_phone_and_the_button_there_is_short(): void
    {
        foreach (['/' => ['Pradėti', 'Pradėti nemokamai'], '/en' => ['Start free', 'Start free']] as $path => [$short, $long]) {
            $page = $this->page($path);
            $pricing = $page->query("//nav[@class='landing-nav']/a[@href='".route($path === '/en' ? 'pricing.en' : 'pricing')."']");
            $this->assertCount(1, $pricing);
            $this->assertStringNotContainsString('landing-hide-m', $pricing->item(0)?->attributes?->getNamedItem('class')?->nodeValue ?? '');

            $this->assertSame($short, trim((string) $page->evaluate("string(//nav//span[@class='landing-only-m'])")));
            $this->assertSame($long, trim((string) $page->evaluate("string(//nav//span[@class='landing-hide-m'])")));
        }
    }

    private function plusPlan(string $path): DOMElement
    {
        $plan = $this->page($path)->query("//section[@id='kainos']//div[@class='landing-plan'][2]")->item(0);
        $this->assertInstanceOf(DOMElement::class, $plan);

        return $plan;
    }

    /** @return list<array{string, string}> adresas ir užrašas */
    private function links(DOMElement $within, string $class): array
    {
        $links = [];
        foreach ($within->getElementsByTagName('a') as $link) {
            if (str_contains($link->getAttribute('class'), $class)) {
                $links[] = [$link->getAttribute('href'), trim($link->textContent)];
            }
        }

        return $links;
    }

    private function page(string $path): DOMXPath
    {
        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$this->get($path)->assertOk()->getContent());
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($dom);
    }
}
