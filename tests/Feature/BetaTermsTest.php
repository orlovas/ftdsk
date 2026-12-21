<?php

namespace Tests\Feature;

use App\Enums\LoggedAction;
use App\Enums\Plan;
use App\Models\Account;
use App\Models\ActionLogEntry;
use App\Services\InviteIssuer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/**
 * Trumpos beta sąlygos (D-111), nuoroda į jas prieš prijungiant įrenginį ir laiškų Reply-To (PR 7).
 */
class BetaTermsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_terms_page_shows_every_section(): void
    {
        $response = $this->get('/salygos')->assertOk()->assertSeeText(__('ftdsk.beta_terms.title'));

        // Skyriaus tekste „:report“ – nuoroda į /pranesti (R3), todėl lyginama tik dalis iki jos.
        foreach ((array) __('ftdsk.beta_terms.sections') as $section) {
            $response->assertSeeText($section['title'])->assertSeeText(explode(':report', $section['text'])[0]);
        }

        $this->assertCount(9, (array) __('ftdsk.beta_terms.sections'));
    }

    public function test_the_terms_say_when_raw_files_are_erased_and_that_there_is_one_copy(): void
    {
        // Terminai tekste turi sutapti su tais, pagal kuriuos programa siunčia laiškus ir trina (Q-122).
        $promise = sprintf(
            'Pasibaigus ftdsk+, RAW failus saugome %d dienų, perspėję likus %s dienoms; tada juos ištriname.',
            config('ftdsk.raw.erase_after_days'),
            implode(' ir ', (array) config('ftdsk.raw.erase_notice_days')),
        );

        $this->get('/salygos')
            ->assertOk()
            ->assertSeeText($promise)
            ->assertSeeText('RAW failų saugome tik vieną kopiją.')
            ->assertDontSeeText('Kitko automatiškai netriname')
            ->assertDontSeeText('Daugiau nieko automatiškai netriname')
            ->assertSeeText('kasdienė duomenų bazės kopija. RAW failų saugome tik vieną kopiją.');
    }

    public function test_the_access_log_is_kept_no_longer_than_the_terms_say(): void
    {
        $this->get('/salygos')->assertOk()->assertSeeText('Serverio žurnalus su IP adresais saugome 30 dienų.');

        // Kas naktį keičiamas failas, laikomas 28 d., diske palieka ne senesnius kaip 30 d. įrašus (Q-130).
        $caddyfile = (string) file_get_contents(base_path('docker/prod/Caddyfile'));
        $this->assertStringContainsString('roll_at 00:00', $caddyfile);
        $this->assertStringContainsString('roll_keep_for 28d', $caddyfile);
    }

    public function test_the_report_address_is_a_link_to_the_form_and_the_company_code_comes_only_from_the_environment(): void
    {
        config(['ftdsk.landing.company_name' => 'MB Jodian', 'ftdsk.landing.company_code' => null]);

        $this->get('/salygos')
            ->assertOk()
            ->assertSee('<a class="link" href="'.route('report').'">ftd.sk/pranesti</a>. Pranešimą išnagrinėjame', false)
            ->assertSeeText('Paslaugą teikia MB Jodian, Lietuva.')
            ->assertDontSee('įmonės kodas')
            ->assertDontSee(':report')
            ->assertDontSee('Reikia gimtakalbio');

        config(['ftdsk.landing.company_code' => '123456789']);

        $this->get('/salygos')->assertOk()->assertSeeText('Paslaugą teikia MB Jodian (įmonės kodas 123456789), Lietuva.');
    }

    public function test_the_invite_page_links_to_the_terms_before_the_button(): void
    {
        $issued = app(InviteIssuer::class)->issue(Plan::Free);

        $this->get(route('invite.show', ['token' => $issued['token']]))
            ->assertOk()
            ->assertSeeInOrder(['href="'.route('legal.terms').'"', '<button'], false);
    }

    public function test_activating_an_invite_records_the_acceptance_of_the_terms(): void
    {
        $issued = app(InviteIssuer::class)->issue(Plan::Free);
        $accepted = ActionLogEntry::query()->where('action', LoggedAction::TermsAccepted->value);

        $this->get(route('invite.show', ['token' => $issued['token']]))->assertOk();
        $this->assertSame(0, $accepted->clone()->count());

        $this->activateInvite($issued['token']);

        $this->assertSame(Account::query()->sole()->id, $accepted->clone()->sole()->target_id);

        // Antras įrenginys tos pačios paskyros: sutikimas įrašomas iš naujo.
        $this->activateInvite($issued['token']);

        $this->assertSame(2, $accepted->count());
        $this->assertSame(1, Account::query()->count());
    }

    public function test_the_terms_address_cannot_become_a_photographer_address(): void
    {
        $this->assertContains('salygos', config('ftdsk.names.reserved'));
    }

    public function test_the_reply_to_address_comes_from_the_environment(): void
    {
        $_ENV['MAIL_REPLY_TO_ADDRESS'] = 'hello@jodians.com';

        try {
            $mail = require config_path('mail.php');
        } finally {
            unset($_ENV['MAIL_REPLY_TO_ADDRESS']);
        }

        $this->assertSame('hello@jodians.com', $mail['reply_to']['address']);
    }

    public function test_letters_carry_the_reply_to_address(): void
    {
        config(['mail.default' => 'array', 'mail.reply_to.address' => 'hello@jodians.com']);
        Mail::purge('array');

        Mail::raw('test', fn (Message $message) => $message->to('photographer@example.lt'));

        $sent = Mail::mailer('array')->getSymfonyTransport()->messages()->first()?->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $sent);
        $this->assertSame('hello@jodians.com', $sent->getReplyTo()[0]->getAddress());
    }

    public function test_security_txt_names_the_contact_address(): void
    {
        $text = (string) file_get_contents(public_path('.well-known/security.txt'));

        $this->assertStringContainsString('Contact: mailto:hello@jodians.com', $text);
        $this->assertMatchesRegularExpression('/^Expires: 20\d\d-\d\d-\d\dT/m', $text);
    }
}
