<?php

namespace Tests\Feature\Landing;

use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** /perkelti-galerijas ir /en/move-galleries: kam, žingsniai, ką įskaitome ir kas neperkeliama. Termino nežadame (D-280). */
class LandingMoveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['ftdsk.landing.enabled' => true, 'ftdsk.billing.enabled' => false, 'ftdsk.landing.contact_email' => 'labas@example.test']);
    }

    public function test_the_page_exists_only_while_the_landing_is_on(): void
    {
        foreach (['/perkelti-galerijas', '/en/move-galleries'] as $path) {
            $this->get($path)->assertOk();
        }

        config(['ftdsk.landing.enabled' => false]);

        foreach (['/perkelti-galerijas', '/en/move-galleries'] as $path) {
            $this->get($path)->assertNotFound();
        }
    }

    public function test_the_texts_are_the_approved_ones(): void
    {
        $this->get('/perkelti-galerijas')->assertSeeTextInOrder([
            'Perkelkite galerijas iš Pixieset ar Pic-Time',
            'Fotografams, kurie jau turi galerijas kitoje paslaugoje ir nenori mokėti dukart.',
            'Kaip tai vyksta', 'Parašykite mums.', 'Atsisiųskite archyvus.', 'Įkelkite aplankus.', 'Nusiųskite naujas nuorodas.',
            'Jau apmokėti mėnesiai', 'Įskaitysime iki 12 pilnų mėnesių: atsiųskite sąskaitą arba ekrano nuotrauką su data „apmokėta iki“.',
            'Didelis kiekis', 'Per pirmas 90 dienų nuo ftdsk+ įjungimo senas galerijas galima įkelti iki 1 TB.',
            'Kas neperkeliama', 'Senos nuorodos, klientų širdelės ir atsirinkimai',
            'Perkeliame rankiniu būdu, todėl termino iš anksto nežadame.',
        ]);
        $this->get('/en/move-galleries')->assertSeeTextInOrder([
            'Move your galleries from Pixieset or Pic-Time', 'How it works', 'Write to us.', 'Months already paid for',
            'We credit up to 12 full months', 'Large libraries', 'you can upload up to 1 TB of older galleries.',
            'What does not transfer', 'We move galleries by hand, so we do not promise a timeline in advance.',
        ]);
    }

    public function test_the_numbers_come_from_the_configuration(): void
    {
        config(['ftdsk.landing.credit_months' => 6, 'ftdsk.landing.import_days' => 45, 'ftdsk.landing.import_bytes' => 2 * 1024 ** 4]);

        $this->get('/perkelti-galerijas')->assertSeeText('iki 6 pilnų mėnesių')->assertSeeText('Per pirmas 45 dienų')
            ->assertSeeText('įkelti iki 2 TB.');
    }

    public function test_the_action_is_an_email_to_the_contact_address(): void
    {
        $page = $this->page('/perkelti-galerijas?ref=abc123');
        $this->assertSame('Parašyti mums', trim((string) $page->evaluate("string(//main//a[@href='mailto:labas@example.test'])")));
        $this->assertCount(1, $page->query("//main//a[@href='".route('register', ['ref' => 'abc123'])."']"));

        config(['ftdsk.landing.contact_email' => '']);
        $this->assertCount(0, $this->page('/perkelti-galerijas')->query("//main//a[starts-with(@href, 'mailto:')]"));
    }

    public function test_the_head_sitemap_footer_and_home_page_name_the_page(): void
    {
        $this->get('/perkelti-galerijas')
            ->assertSee('<link rel="canonical" href="'.route('move').'">', false)
            ->assertSee('hreflang="en" href="'.route('move.en').'"', false)
            ->assertSee('<title>Perkelkite galerijas iš Pixieset ar Pic-Time – ftdsk</title>', false)
            ->assertDontSee('noindex', false);
        $this->get('/sitemap.xml')->assertSee(route('move'), false)->assertSee(route('move.en'), false);

        foreach (['/' => route('move'), '/en' => route('move.en')] as $path => $url) {
            foreach (["//section[@id='kainos']", '//footer'] as $place) {
                $this->assertGreaterThan(0, $this->page($path)->query($place."//a[@href='".$url."']")?->length, $path.' '.$place);
            }
        }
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
