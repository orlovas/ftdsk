<?php

namespace Tests\Feature;

use App\Enums\Plan;
use App\Http\GuestLocale;
use App\Models\Account;
use App\Models\EmailChangeRequest;
use App\Models\LoginToken;
use App\Support\Locales;
use App\Support\SecretToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Pakvietimo, prisijungimo ir el. pašto patvirtinimo puslapių kalba (D-331): paskyros dar nėra kam klausti, todėl – kaip
 * svečio: slapukas (mygtukas LT/EN galerijoje), jo nėra – naršyklės kalba. Ką renkasi GuestLocale, tikrina GuestLocaleTest.
 */
class EntryLocaleTest extends TestCase
{
    use RefreshDatabase;

    private string $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->other = Locales::other(Locales::default());
    }

    public function test_every_page_before_signing_in_follows_the_browser_and_the_cookie_wins(): void
    {
        $account = $this->accountOf($this->signIn());
        $account->forceFill(['email' => 'jonas@example.com'])->save();

        $pages = [
            [route('invite.show', ['token' => $this->issueInvite()['token']]), 200, 'ftdsk.invite.title'],
            [route('invite.show', ['token' => 'nera']), 404, 'ftdsk.invite.unusable.title'],
            [route('login'), 200, 'ftdsk.login.title'],
            [route('login.show', ['token' => $this->loginToken($account)]), 200, 'ftdsk.login.confirm.title'],
            [route('login.show', ['token' => 'nera']), 404, 'ftdsk.login.unusable.title'],
            [route('email-change.show', ['token' => $this->emailChangeToken($account)]), 200, 'ftdsk.email_change.confirm.title'],
            [route('email-change.show', ['token' => 'nera']), 404, 'ftdsk.email_change.unusable.title'],
        ];

        foreach ($pages as [$url, $status, $title]) {
            $this->assertNotSame(__($title, [], Locales::default()), __($title, [], $this->other), $title);

            $this->assertPage($this->asNewBrowser()->get($url), $status, $title, Locales::default());
            $this->assertPage($this->browser($this->other)->get($url), $status, $title, $this->other);
            $this->assertPage($this->browser($this->other, cookie: Locales::default())->get($url), $status, $title, Locales::default());
            $this->assertPage($this->browser(Locales::default(), cookie: $this->other)->get($url), $status, $title, $this->other);
        }
    }

    public function test_the_buttons_answer_in_the_same_language(): void
    {
        $account = $this->accountOf($this->signIn());
        $account->forceFill(['email' => 'jonas@example.com', 'slug' => 'jonas'])->save();

        $this->assertPage($this->browser($this->other)->post(route('invite.activate', ['token' => 'nera'])), 404, 'ftdsk.invite.unusable.title', $this->other);
        $this->assertPage($this->browser($this->other)->post(route('login.activate', ['token' => 'nera'])), 404, 'ftdsk.login.unusable.title', $this->other);
        $this->assertPage(
            $this->browser($this->other)->post(route('email-change.apply', ['token' => $this->emailChangeToken($account)])),
            200,
            'ftdsk.email_change.done.title',
            $this->other,
        );

        $this->browser($this->other)->from(route('login'))->post(route('login.send'), ['email' => 'ne adresas'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => __('ftdsk.email.invalid', [], $this->other)]);

        $this->assertPage(
            $this->browser($this->other)->followingRedirects()->post(route('login.send'), ['email' => 'jonas@example.com']),
            200,
            'ftdsk.login.sent.title',
            $this->other,
        );
    }

    public function test_the_other_faces_of_the_same_addresses_speak_the_same_language(): void
    {
        // Registracijos patvirtinimas – tas pats adresas /login/{token}, kol paskyra dar be pakvietimo ir įrenginio.
        $registered = new Account(['plan' => Plan::Free]);
        $registered->forceFill(['email' => 'ona@example.com', 'slug' => 'ona'])->save();
        $this->assertTrue($registered->awaitsVerification());
        $this->assertPage(
            $this->browser($this->other)->get(route('login.show', ['token' => $this->loginToken($registered)])),
            200,
            'register.confirm.title',
            $this->other,
        );

        $plus = route('invite.show', ['token' => $token = $this->issueInvite(Plan::Plus)['token']]);
        $this->browser($this->other)->from($plus)->post(route('invite.activate', ['token' => $token]), ['email' => 'ne adresas'])
            ->assertRedirect($plus)
            ->assertSessionHasErrors(['email' => __('ftdsk.email.invalid', [], $this->other)]);

        $this->assertPage(
            $this->browser($this->other)->withHeader('User-Agent', 'Instagram 300.0')->get($plus),
            200,
            'ftdsk.invite.in_app.title',
            $this->other,
        );
    }

    public function test_too_many_requests_are_refused_in_the_visitors_language(): void
    {
        foreach (range(1, 30) as $i) {
            $this->browser($this->other)->get(route('login.show', ['token' => 'nera']))->assertNotFound();
        }

        $this->assertPage(
            $this->browser($this->other)->get(route('login.show', ['token' => 'nera'])),
            429,
            'ftdsk.errors.too_many_requests.title',
            $this->other,
        );
    }

    /** Puslapio kalba nėra pasirinkimas: kabinetas lieka paskyros kalba, kol fotografas jos nepakeičia profilyje. */
    public function test_the_language_of_the_page_does_not_change_the_account(): void
    {
        $response = $this->browser($this->other)->post(route('invite.activate', ['token' => $this->issueInvite()['token']]));
        $device = $this->deviceTokenFrom($response->assertRedirect(route('app.albums')));

        $this->assertNull($this->accountOf($device)->locale);
        $this->asDevice($device)->withHeader('Accept-Language', $this->other)->get(route('app.albums'))
            ->assertOk()
            ->assertSee('<html lang="'.Locales::default().'"', false);
    }

    private function browser(string $language, ?string $cookie = null): static
    {
        $this->asNewBrowser()->withHeader('Accept-Language', $language);

        return $cookie === null ? $this : $this->withCookie(GuestLocale::cookieName(), $cookie);
    }

    private function assertPage(TestResponse $page, int $status, string $title, string $locale): void
    {
        $page->assertStatus($status)
            ->assertSee('<html lang="'.$locale.'"', false)
            ->assertSeeText(__($title, [], $locale));
    }

    private function loginToken(Account $account): string
    {
        $token = SecretToken::generate();
        LoginToken::query()->create([
            'account_id' => $account->id,
            'token_hash' => SecretToken::hash($token),
            'expires_at' => Carbon::now()->addMinutes(30),
        ]);

        return $token;
    }

    private function emailChangeToken(Account $account): string
    {
        $token = SecretToken::generate();
        EmailChangeRequest::query()->create([
            'account_id' => $account->id,
            'new_email' => 'naujas@example.com',
            'token_hash' => SecretToken::hash($token),
            'expires_at' => Carbon::now()->addHour(),
        ]);

        return $token;
    }
}
