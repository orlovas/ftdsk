<?php

namespace Tests\Feature;

use App\Enums\Plan;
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

        foreach ((array) __('ftdsk.beta_terms.sections') as $section) {
            $response->assertSeeText($section['title'])->assertSeeText($section['text']);
        }
    }

    public function test_the_invite_page_links_to_the_terms_before_the_button(): void
    {
        $issued = app(InviteIssuer::class)->issue(Plan::Free);

        $this->get(route('invite.show', ['token' => $issued['token']]))
            ->assertOk()
            ->assertSeeInOrder(['href="'.route('beta.terms').'"', '<button'], false);
    }

    public function test_the_terms_address_cannot_become_a_photographer_address(): void
    {
        $this->assertContains('salygos', config('ftdsk.account.reserved_slugs'));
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
