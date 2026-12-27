<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Support\HumanCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Fotografo rekomendacijos nuoroda /r/{vardas}: kodas keliauja adresu (be slapukų ir sesijos) iki registracijos formos,
 * o sukurtai paskyrai įrašomas į accounts.referred_by, tik jei toks fotografas yra.
 */
class ReferralLinkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        config(['ftdsk.landing.enabled' => true]);
    }

    public function test_the_link_redirects_to_the_landing_page_without_cookies(): void
    {
        $response = $this->asNewBrowser()->get('/r/jonas');

        $response->assertStatus(302)->assertHeader('Location', config('app.url').'/?ref=jonas');
        $this->assertSame([], $response->headers->getCookies());
    }

    public function test_with_the_landing_page_off_the_link_goes_to_registration(): void
    {
        config(['ftdsk.landing.enabled' => false]);

        $this->asNewBrowser()->get('/r/jonas')->assertStatus(302)->assertHeader('Location', config('app.url').'/registracija?ref=jonas');
    }

    public function test_the_answer_does_not_tell_whether_the_photographer_exists(): void
    {
        $this->referrer();

        $this->asNewBrowser()->get('/r/jonas')->assertStatus(302)->assertHeader('Location', config('app.url').'/?ref=jonas');
        $this->asNewBrowser()->get('/r/petras')->assertStatus(302)->assertHeader('Location', config('app.url').'/?ref=petras');
    }

    #[DataProvider('badNames')]
    public function test_a_name_that_cannot_be_an_address_is_dropped(string $name): void
    {
        $this->asNewBrowser()->get('/r/'.$name)->assertStatus(302)->assertHeader('Location', rtrim(config('app.url'), '/').'/');
    }

    /** @return array<string, array{string}> */
    public static function badNames(): array
    {
        return [
            'capital letters' => ['Jonas'],
            'reserved' => ['admin'],
            'too short' => ['ab'],
            'too long' => [str_repeat('a', 300)],
            'markup' => ['%3Cscript%3E'],
        ];
    }

    public function test_the_landing_page_carries_the_code_to_registration_and_the_other_language(): void
    {
        config(['ftdsk.billing.enabled' => true]);
        $signup = route('register', ['ref' => 'jonas']);

        $page = $this->asNewBrowser()->get('/?ref=jonas')->assertOk()->getContent();

        $this->assertSame(5, substr_count((string) $page, 'href="'.$signup.'"'));
        $this->assertStringNotContainsString('href="'.route('register').'"', (string) $page);
        $this->assertStringContainsString('href="'.route('home.en', ['ref' => 'jonas']).'" hreflang="en"', (string) $page);
        $this->assertStringContainsString('<link rel="canonical" href="'.route('home').'">', (string) $page);
    }

    public function test_the_landing_page_ignores_a_code_that_cannot_be_an_address(): void
    {
        $this->asNewBrowser()->get('/?ref='.urlencode('"><b>'))->assertOk()
            ->assertSee('href="'.route('register').'"', false)
            ->assertDontSee('?ref=', false);
    }

    public function test_the_form_carries_the_code_and_keeps_it_after_an_error(): void
    {
        $this->asNewBrowser()->get('/registracija?ref=jonas')->assertOk()->assertSee('<input type="hidden" name="ref" value="jonas">', false);

        $this->asNewBrowser()->from('/registracija')
            ->followingRedirects()
            ->post('/registracija', $this->form(['terms' => null, 'ref' => 'jonas']))
            ->assertSee('<input type="hidden" name="ref" value="jonas">', false);
    }

    public function test_the_form_without_a_code_has_no_hidden_field(): void
    {
        $this->asNewBrowser()->get('/registracija')->assertOk()->assertDontSee('name="ref"', false);
        $this->asNewBrowser()->get('/registracija?ref=ADMIN')->assertOk()->assertDontSee('name="ref"', false);
    }

    public function test_a_new_account_remembers_an_existing_photographer(): void
    {
        $this->referrer();

        $this->asNewBrowser()->post('/registracija', $this->form(['ref' => 'jonas']))->assertRedirect(route('register'));

        $this->assertSame('jonas', $this->newAccount()->referred_by);
    }

    /** @param  string|array<int, string>|null  $ref */
    #[DataProvider('ignoredCodes')]
    public function test_registration_goes_on_without_the_code_when_there_is_no_such_photographer(string|array|null $ref): void
    {
        $this->referrer();

        $this->asNewBrowser()->post('/registracija', $this->form(['ref' => $ref]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('register'));

        $this->assertNull($this->newAccount()->referred_by);
    }

    /** @return array<string, array{string|array<int, string>|null}> */
    public static function ignoredCodes(): array
    {
        return [
            'no code' => [null],
            'unknown' => ['ona-foto'],
            'the new account itself' => ['petras'],
            'garbage' => ['<b>x</b>'],
            'a list' => [['jonas']],
        ];
    }

    public function test_an_existing_email_changes_nothing(): void
    {
        $this->referrer();
        $this->asNewBrowser()->post('/registracija', $this->form());

        $this->asNewBrowser()->post('/registracija', $this->form(['slug' => 'kitas', 'ref' => 'jonas']))->assertRedirect(route('register'));

        $this->assertNull($this->newAccount()->referred_by);
    }

    public function test_the_profile_shows_the_link_with_a_copy_button(): void
    {
        $device = $this->signIn();
        $account = $this->accountOf($device);
        $account->slug = 'jonas';
        $account->save();

        $this->asDevice($device)->get(route('app.profile'))->assertOk()
            ->assertSee(config('app.url').'/r/jonas')
            ->assertSee('id="referral-copy"', false)
            ->assertSee('js/referral.js', false);
    }

    public function test_the_profile_offers_no_link_for_an_address_the_policy_now_refuses(): void
    {
        $device = $this->signIn();
        $account = $this->accountOf($device);
        $account->slug = 'admin';
        $account->save();

        $this->asDevice($device)->get(route('app.profile'))->assertOk()->assertDontSee('/r/admin')->assertDontSee('referral-copy', false);
    }

    private function referrer(): void
    {
        $account = $this->accountOf($this->signIn());
        $account->slug = 'jonas';
        $account->save();
    }

    private function newAccount(): Account
    {
        return Account::query()->where('email', 'petras@example.com')->sole();
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function form(array $override = []): array
    {
        return array_filter([
            'email' => 'petras@example.com',
            'slug' => 'petras',
            'terms' => '1',
            'started' => Crypt::encryptString((string) (now()->getTimestamp() - 60)),
            HumanCheck::HONEYPOT => '',
            ...$override,
        ], fn (mixed $value): bool => $value !== null);
    }
}
