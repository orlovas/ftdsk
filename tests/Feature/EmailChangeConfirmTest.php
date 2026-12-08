<?php

namespace Tests\Feature;

use App\Enums\ActorType;
use App\Enums\LoggedAction;
use App\Jobs\SendEmailChangedNotice;
use App\Mail\EmailChanged;
use App\Mail\EmailChangeLink;
use App\Models\Account;
use App\Models\ActionLogEntry;
use App\Models\DeviceSession;
use App\Models\EmailChangeRequest;
use App\Models\LoginToken;
use App\Services\EmailChangeIssuer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * W5b (D-208): nuoroda iš laiško. GET tik parodo, POST pakeičia el. paštą, atjungia visus įrenginius, užgesina prisijungimo
 * nuorodas ir kitus prašymus, rašo žurnalą; senas adresas gauna pranešimą be nuorodų. Užimtas adresas – atsisakymas.
 */
class EmailChangeConfirmTest extends TestCase
{
    use RefreshDatabase;

    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->account = $this->accountOf($this->signIn());
        $this->account->email = 'senas@example.lt';
        $this->account->save();
    }

    public function test_opening_the_link_changes_nothing_and_confirming_applies_everything(): void
    {
        $token = $this->issue('naujas@example.lt');
        $this->assertSame(1, DeviceSession::query()->where('account_id', $this->account->id)->whereNull('revoked_at')->count());
        $loginToken = LoginToken::query()->create(['account_id' => $this->account->id, 'token_hash' => str_repeat('a', 64), 'expires_at' => now()->addMinutes(30)]);

        $this->asNewBrowser()->get(route('email-change.show', ['token' => $token]))
            ->assertOk()
            ->assertSee('naujas@example.lt')
            ->assertSee(route('email-change.apply', ['token' => $token]), false)
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertSame('senas@example.lt', $this->account->refresh()->email);

        Queue::fake();
        $this->asNewBrowser()->post(route('email-change.apply', ['token' => $token]))->assertOk()->assertSee('El. paštas pakeistas');

        $this->assertSame('naujas@example.lt', $this->account->refresh()->email);
        $this->assertSame(0, DeviceSession::query()->where('account_id', $this->account->id)->whereNull('revoked_at')->count());
        $this->assertNotNull($loginToken->refresh()->used_at);
        $this->assertNotNull(EmailChangeRequest::query()->sole()->used_at);

        $entry = ActionLogEntry::query()->where('action', LoggedAction::EmailChanged->value)->sole();
        $this->assertSame(ActorType::System, $entry->actor_type);
        $this->assertSame($this->account->id, $entry->target_id);
        $this->assertNull($entry->meta);

        Queue::assertPushed(SendEmailChangedNotice::class, fn (SendEmailChangedNotice $job): bool => $job->oldEmail === 'senas@example.lt');

        // Antrą kartą ta pati nuoroda nebetinka.
        $this->asNewBrowser()->post(route('email-change.apply', ['token' => $token]))->assertStatus(410);
        $this->asNewBrowser()->get(route('email-change.show', ['token' => $token]))->assertStatus(410);
    }

    public function test_the_old_address_gets_a_letter_without_links_or_the_new_address(): void
    {
        Mail::fake();

        (new SendEmailChangedNotice('senas@example.lt'))->handle();

        Mail::assertSent(EmailChanged::class, function (EmailChanged $mail): bool {
            $text = $mail->render();

            return $mail->hasTo('senas@example.lt') && ! str_contains($text, 'http') && ! str_contains($text, '@');
        });
    }

    public function test_an_expired_replaced_unknown_or_taken_link_is_refused(): void
    {
        $replaced = $this->issue('pirmas@example.lt');
        $taken = $this->issue('antras@example.lt');
        $this->asNewBrowser()->post(route('email-change.apply', ['token' => $replaced]))->assertStatus(410);

        $other = $this->accountOf($this->signIn());
        $other->email = 'antras@example.lt';
        $other->save();
        $this->asNewBrowser()->post(route('email-change.apply', ['token' => $taken]))->assertStatus(409);
        $this->asNewBrowser()->post(route('email-change.apply', ['token' => $taken]))->assertStatus(410);

        $late = $this->issue('trecias@example.lt');
        $this->travel(25)->hours();
        $this->asNewBrowser()->get(route('email-change.show', ['token' => $late]))->assertStatus(410);
        $this->asNewBrowser()->post(route('email-change.apply', ['token' => $late]))->assertStatus(410);

        $this->asNewBrowser()->get(route('email-change.show', ['token' => str_repeat('0', 64)]))->assertNotFound();

        $this->assertSame('senas@example.lt', $this->account->refresh()->email);
        $this->assertSame(1, DeviceSession::query()->where('account_id', $this->account->id)->whereNull('revoked_at')->count());
    }

    private function issue(string $email): string
    {
        Mail::fake();
        app(EmailChangeIssuer::class)->send($this->account->id, $email);

        $url = '';
        Mail::assertSent(EmailChangeLink::class, function (EmailChangeLink $mail) use ($email, &$url): bool {
            $url = $mail->url;

            return $mail->hasTo($email);
        });

        $this->assertStringStartsWith(rtrim((string) config('app.url'), '/').'/login/email/', $url);

        return substr($url, strrpos($url, '/') + 1);
    }
}
