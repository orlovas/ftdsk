<?php

namespace Tests\Feature;

use App\Enums\ActorType;
use App\Enums\LoggedAction;
use App\Enums\Plan;
use App\Jobs\SendLoginLink;
use App\Mail\LoginLink;
use App\Mail\VerifyEmail;
use App\Models\Account;
use App\Models\ActionLogEntry;
use App\Models\DeviceSession;
use App\Models\LoginToken;
use App\Services\LoginLinkIssuer;
use App\Support\HumanCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * G2 (D-316…D-319): atvira registracija. Paskyra be įrenginio, el. paštas patvirtinamas nuoroda, atsakymas tas pats, ar toks
 * el. paštas jau yra, ar ne; sutikimas – action_log; šlamštas neįrašomas; registracijų iš tinklo riba – D-415 (AccessHardeningTest).
 */
class RegisterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    public function test_the_form_has_the_fields_the_hidden_check_and_a_link_to_the_terms(): void
    {
        $this->asNewBrowser()
            ->get(route('register'))
            ->assertOk()
            ->assertSee('name="email"', false)
            ->assertSee('name="slug"', false)
            ->assertSee('name="terms"', false)
            ->assertSee('name="started"', false)
            ->assertSee('name="'.HumanCheck::HONEYPOT.'"', false)
            ->assertSeeInOrder([
                'href="'.route('legal.terms').'"',
                __('ftdsk.legal.terms_link', [], 'lt'),
                'href="'.route('legal.privacy').'"',
                __('ftdsk.legal.privacy_link', [], 'lt'),
            ], false)
            ->assertSeeText('paslaugos sąlygomis ir privatumo politika')
            ->assertDontSeeText('beta sąlygomis');
    }

    public function test_an_english_visitor_gets_the_english_form_and_an_english_account(): void
    {
        $english = fn () => $this->asNewBrowser()->withHeader('Accept-Language', 'en-US,en;q=0.9');

        $english()->get(route('register'))->assertOk()
            ->assertSeeText(__('register.submit', [], 'en'))
            ->assertSeeInOrder([
                'href="'.route('legal.terms').'"',
                __('ftdsk.legal.terms_link', [], 'en'),
                'href="'.route('legal.privacy').'"',
                __('ftdsk.legal.privacy_link', [], 'en'),
            ], false);

        $english()->post(route('register.store'), $this->form(['email' => 'john@example.com', 'slug' => 'john-photo']))
            ->assertRedirect(route('register'));
        $this->assertSame('en', Account::query()->where('email', 'john@example.com')->sole()->locale);
        $this->runLetterJobs();
        Mail::assertSent(VerifyEmail::class, fn (VerifyEmail $letter): bool => $letter->hasTo('john@example.com') && $letter->locale === 'en');

        $this->asNewBrowser()->post(route('register.store'), $this->form());
        $this->assertSame('lt', Account::query()->where('email', 'jonas@example.com')->sole()->locale);
    }

    public function test_a_device_goes_to_the_cabinet_instead_of_the_form(): void
    {
        $this->asDevice($this->signIn())->get(route('register'))->assertRedirect(route('app.albums'));
    }

    public function test_registering_creates_a_free_account_without_a_device_and_queues_only_the_address(): void
    {
        $this->asNewBrowser()
            ->post(route('register.store'), $this->form(['email' => '  Jonas@Example.COM ', 'slug' => ' Jonas-Foto ']))
            ->assertRedirect(route('register'));

        $account = Account::query()->sole();
        $this->assertSame('jonas-foto', $account->slug);
        $this->assertSame('jonas@example.com', $account->email);
        $this->assertSame(Plan::Free, $account->plan);
        $this->assertNull($account->email_verified_at);
        $this->assertTrue($account->awaitsVerification());
        $this->assertSame(0, DeviceSession::query()->count());
        $this->assertSame(0, LoginToken::query()->count());

        Queue::assertPushedOn((string) config('ftdsk.login.mail_queue'), SendLoginLink::class, fn (SendLoginLink $job): bool => $job->email === 'jonas@example.com');
        Mail::assertNothingSent();

        $this->get(route('register'))->assertSee(__('register.sent.title'))->assertSee('jonas@example.com');
    }

    public function test_the_consent_is_logged_by_the_system_without_an_address_or_ip(): void
    {
        $this->asNewBrowser()->post(route('register.store'), $this->form());

        $entry = ActionLogEntry::query()->sole();
        $this->assertSame(LoggedAction::TermsAccepted->value, $entry->action);
        $this->assertSame(ActorType::System, $entry->actor_type);
        $this->assertSame(Account::query()->sole()->id, $entry->target_id);
        $this->assertNull($entry->ip);
        $this->assertNull($entry->meta);
    }

    public function test_a_bad_form_creates_nothing(): void
    {
        $cases = [
            'no email' => [['email' => ''], 'email'],
            'bad email' => [['email' => 'ne-pastas'], 'email'],
            'email without a dot in the domain' => [['email' => 'jonas@pastas'], 'email'],
            'reserved name' => [['slug' => 'admin'], 'slug'],
            'reserved pattern' => [['slug' => 'ftdskfoto'], 'slug'],
            'too short' => [['slug' => 'ab'], 'slug'],
            'bad format' => [['slug' => 'jonas_foto'], 'slug'],
            'double hyphen' => [['slug' => 'jonas--foto'], 'slug'],
            'no consent' => [['terms' => null], 'terms'],
        ];

        foreach ($cases as [$override, $field]) {
            $this->asNewBrowser()
                ->post(route('register.store'), $this->form($override))
                ->assertSessionHasErrors($field);
        }

        $this->assertSame(0, Account::query()->count());
        $this->assertSame(0, ActionLogEntry::query()->count());
        Queue::assertNotPushed(SendLoginLink::class);
    }

    public function test_a_taken_address_is_a_field_error_and_changes_nothing(): void
    {
        $this->asNewBrowser()->post(route('register.store'), $this->form());

        $this->asNewBrowser()
            ->post(route('register.store'), $this->form(['email' => 'kitas@example.com']))
            ->assertSessionHasErrors(['slug' => __('register.slug_taken')]);

        $this->assertSame(1, Account::query()->count());
        Queue::assertPushed(SendLoginLink::class, 1);
    }

    public function test_the_database_decides_a_race_for_the_same_address(): void
    {
        // Kitas prašymas spėja įrašyti tą patį vardą po patikros, bet prieš mūsų įrašą: unique atmeta, ne patikra.
        Account::creating(function (): void {
            DB::table('accounts')->insert([
                'id' => (string) Str::ulid(), 'slug' => 'jonas', 'email' => 'lenktynininkas@example.com', 'plan' => 'free',
                'bytes_originals' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        try {
            $this->asNewBrowser()
                ->post(route('register.store'), $this->form())
                ->assertSessionHasErrors(['slug' => __('register.slug_taken')]);
        } finally {
            Account::flushEventListeners();
        }

        $this->assertSame(0, Account::query()->count());
        $this->assertSame(0, ActionLogEntry::query()->count());
        Queue::assertNotPushed(SendLoginLink::class);
    }

    public function test_a_known_address_gets_the_same_screen_and_no_second_account(): void
    {
        $this->asNewBrowser()->post(route('register.store'), $this->form());
        $first = $this->sentScreen('jonas@example.com');

        $this->asNewBrowser()->post(route('register.store'), $this->form(['slug' => 'kitas-vardas']))->assertRedirect(route('register'));
        $again = $this->sentScreen('jonas@example.com');

        $this->asNewBrowser()->post(route('register.store'), $this->form(['email' => 'nauja@example.com', 'slug' => 'nauja-foto']));
        $fresh = $this->sentScreen('nauja@example.com');

        $this->assertSame($first, $again);
        $this->assertSame($first, $fresh);
        $this->assertSame(2, Account::query()->count());
        $this->assertSame('jonas', Account::query()->where('email', 'jonas@example.com')->sole()->slug);
        $this->assertSame(1, ActionLogEntry::query()->where('target_id', Account::query()->where('email', 'jonas@example.com')->sole()->id)->count());
        Queue::assertPushed(SendLoginLink::class, 3);
    }

    public function test_an_invited_account_address_gets_the_same_screen_and_a_login_link(): void
    {
        $this->accountOf($this->signIn())->forceFill(['email' => 'jonas@example.com', 'slug' => 'senas'])->save();

        $this->asNewBrowser()->post(route('register.store'), $this->form(['slug' => 'naujas-vardas']))->assertRedirect(route('register'));

        $this->assertSame(1, Account::query()->count());
        $this->runLetterJobs();
        Mail::assertSent(LoginLink::class, fn (LoginLink $letter): bool => $letter->hasTo('jonas@example.com'));
        Mail::assertNotSent(VerifyEmail::class);
    }

    public function test_a_robot_gets_the_same_answer_and_is_not_recorded(): void
    {
        $slow = Crypt::encryptString((string) (now()->getTimestamp() - 60));

        foreach ([[HumanCheck::HONEYPOT => 'http://spam.example'], [HumanCheck::HONEYPOT => ['x']]] as $trap) {
            $this->asNewBrowser()
                ->post(route('register.store'), $this->form(['started' => $slow, ...$trap]))
                ->assertRedirect(route('register'))
                ->assertSessionHas('register_sent', 'jonas@example.com');
        }

        $this->assertSame(0, Account::query()->count());
        $this->assertSame(0, ActionLogEntry::query()->count());
        Queue::assertNotPushed(SendLoginLink::class);
    }

    public function test_a_person_who_was_too_quick_sees_an_error_and_can_try_again(): void
    {
        foreach ([
            ['started' => Crypt::encryptString((string) now()->getTimestamp())],
            ['started' => 'not-encrypted'],
            ['started' => null],
            ['started' => ['x']],
        ] as $quick) {
            $this->asNewBrowser()
                ->post(route('register.store'), $this->form($quick))
                ->assertSessionHasErrors(['form' => __('register.error.too_fast')])
                ->assertSessionHasInput('email', 'jonas@example.com');
        }

        $this->assertSame(0, Account::query()->count());
        Queue::assertNotPushed(SendLoginLink::class);
    }

    public function test_array_input_is_an_ordinary_validation_error(): void
    {
        $this->asNewBrowser()->post(route('register.store'), $this->form(['slug' => ['jonas']]))->assertSessionHasErrors('slug');
        $this->asNewBrowser()->post(route('register.store'), $this->form(['email' => ['jonas@example.com']]))->assertSessionHasErrors('email');

        $this->assertSame(0, Account::query()->count());
    }

    public function test_the_letter_for_a_new_account_confirms_the_address_and_connects_the_first_device(): void
    {
        $this->asNewBrowser()->post(route('register.store'), $this->form());
        $url = $this->deliverVerifyLink('jonas@example.com');
        $token = Str::afterLast($url, '/');

        $this->asNewBrowser()
            ->get($url)
            ->assertOk()
            ->assertSee(__('register.confirm.title'))
            ->assertSee(__('register.confirm.button'))
            ->assertDontSee(__('ftdsk.login.confirm.title'));

        $account = Account::query()->sole();
        $this->assertNull($account->email_verified_at);
        $this->assertSame(0, DeviceSession::query()->count());

        $response = $this->asNewBrowser()->post(route('login.activate', ['token' => $token]));

        $response->assertRedirect(route('app.albums'));
        $device = DeviceSession::findActiveByToken($this->deviceTokenFrom($response));
        $this->assertNotNull($device);
        $this->assertSame($account->id, $device->account_id);
        $this->assertNotNull($account->refresh()->email_verified_at);
        $this->assertFalse($account->awaitsVerification());
        $this->asDevice($this->deviceTokenFrom($response))->get(route('app.albums'))->assertOk();
    }

    public function test_a_new_letter_cancels_the_older_confirmation_link(): void
    {
        $this->asNewBrowser()->post(route('register.store'), $this->form());
        $this->runLetterJobs();
        $older = $this->lastVerifyUrl();

        Queue::fake();
        Mail::fake();
        $this->asNewBrowser()->post(route('register.store'), $this->form(['slug' => 'kitas-vardas']));
        $this->runLetterJobs();
        $newer = $this->lastVerifyUrl();

        $this->assertNotSame($older, $newer);
        $this->assertSame(1, LoginToken::query()->whereNull('used_at')->count());

        $this->asNewBrowser()->post(route('login.activate', ['token' => Str::afterLast($older, '/')]))->assertStatus(410);
        $this->assertSame(0, DeviceSession::query()->count());

        $this->asNewBrowser()->post(route('login.activate', ['token' => Str::afterLast($newer, '/')]))->assertRedirect(route('app.albums'));
    }

    public function test_the_login_form_does_not_open_a_device_for_an_unconfirmed_account(): void
    {
        $this->asNewBrowser()->post(route('register.store'), $this->form());
        Queue::fake();
        Mail::fake();

        $this->asNewBrowser()->post(route('login.send'), ['email' => 'jonas@example.com'])->assertRedirect(route('login'));
        $this->runLetterJobs();

        Mail::assertSent(VerifyEmail::class, fn (VerifyEmail $letter): bool => $letter->hasTo('jonas@example.com'));
        Mail::assertNotSent(LoginLink::class);
        $this->assertSame(0, DeviceSession::query()->count());
    }

    public function test_a_confirmed_account_gets_an_ordinary_login_link(): void
    {
        $this->asNewBrowser()->post(route('register.store'), $this->form());
        $this->asNewBrowser()->post(route('login.activate', ['token' => Str::afterLast($this->deliverVerifyLink('jonas@example.com'), '/')]));
        Queue::fake();
        Mail::fake();

        $this->asNewBrowser()->post(route('register.store'), $this->form(['slug' => 'kitas-vardas']));
        $this->runLetterJobs();

        Mail::assertSent(LoginLink::class, fn (LoginLink $letter): bool => $letter->hasTo('jonas@example.com'));
        Mail::assertNotSent(VerifyEmail::class);
    }

    public function test_an_invited_account_keeps_the_ordinary_login_page_and_is_stamped_when_it_opens_a_link(): void
    {
        $account = $this->accountOf($this->signIn());
        $account->forceFill(['email' => 'jonas@example.com'])->save();
        $this->assertFalse($account->awaitsVerification());

        $this->asNewBrowser()->post(route('login.send'), ['email' => 'jonas@example.com']);
        $this->runLetterJobs();
        Mail::assertSent(LoginLink::class);

        $url = $this->lastLoginUrl();
        $this->asNewBrowser()->get($url)->assertOk()->assertSee(__('ftdsk.login.confirm.button'));
        $this->assertNull($account->refresh()->email_verified_at);

        $this->asNewBrowser()->post(route('login.activate', ['token' => Str::afterLast($url, '/')]))->assertRedirect(route('app.albums'));
        $this->assertNotNull($account->refresh()->email_verified_at);
    }

    public function test_an_account_waits_for_confirmation_only_without_invite_device_and_stamp(): void
    {
        $registered = new Account(['plan' => Plan::Free]);
        $registered->slug = 'laukia';
        $registered->email = 'laukia@example.com';
        $registered->save();
        $this->assertTrue($registered->awaitsVerification());

        $invited = $this->accountOf($this->signIn());
        $this->assertFalse($invited->awaitsVerification());

        $device = DeviceSession::findActiveByToken(DeviceSession::open($registered, null, 'test'));
        $this->assertNotNull($device);
        $this->assertFalse($registered->awaitsVerification());

        $device->revoke();
        $this->assertFalse($registered->awaitsVerification(), 'A revoked device still counts: the account has been opened.');

        $other = new Account(['plan' => Plan::Free]);
        $other->slug = 'patvirtinta';
        $other->email = 'patvirtinta@example.com';
        $other->email_verified_at = now();
        $other->save();
        $this->assertFalse($other->awaitsVerification());
    }

    public function test_letters_to_one_address_are_limited_within_the_network_registration_limit(): void
    {
        $limit = (int) config('ftdsk.login.max_requests_per_ip');

        for ($i = 0; $i < $limit + 3; $i++) {
            $this->asNewBrowser()->post(route('register.store'), $this->form(['email' => "foto{$i}@example.com", 'slug' => "foto-{$i}"]))
                ->assertRedirect(route('register'));
        }

        $this->assertSame($limit + 3, Account::query()->count());
        Queue::assertPushed(SendLoginLink::class, $limit + 3);

        // Tam pačiam adresui iš to paties tinklo – kaip prisijungime: ne daugiau kaip max_letters_per_email_and_network per valandą.
        $perNetwork = (int) config('ftdsk.login.max_letters_per_email_and_network');

        for ($i = 0; $i < $perNetwork + 2; $i++) {
            $this->asNewBrowser()->post(route('register.store'), $this->form(['email' => 'foto0@example.com', 'slug' => 'kitas-'.$i]))
                ->assertRedirect(route('register'));
        }

        // Pirmas laiškas foto0 jau išsiųstas registruojant.
        $this->assertSame($limit + 3 + $perNetwork - 1, Queue::pushed(SendLoginLink::class)->count());
        $this->assertSame($limit + 3, Account::query()->count());
    }

    public function test_registrations_from_one_network_are_limited_per_hour_including_ipv6_48(): void
    {
        $this->assertSame(20, config('ftdsk.register.per_network_per_hour'));
        config(['ftdsk.register.per_network_per_hour' => 2]);

        $this->asNewBrowser()
            ->withServerVariables(['REMOTE_ADDR' => '2001:db8:abcd:1::1'])
            ->post(route('register.store'), $this->form(['email' => 'v1@example.com', 'slug' => 'v1-foto']))
            ->assertRedirect(route('register'));
        $this->asNewBrowser()
            ->withServerVariables(['REMOTE_ADDR' => '2001:db8:abcd:2::9'])
            ->post(route('register.store'), $this->form(['email' => 'v2@example.com', 'slug' => 'v2-foto']))
            ->assertRedirect(route('register'));

        // Tas pats IPv6 /48 tinklas trečią kartą per valandą atmetamas su 429.
        $this->asNewBrowser()
            ->withServerVariables(['REMOTE_ADDR' => '2001:db8:abcd:ffff::1'])
            ->post(route('register.store'), $this->form(['email' => 'v3@example.com', 'slug' => 'v3-foto']))
            ->assertStatus(429);
        $this->assertDatabaseMissing('accounts', ['email' => 'v3@example.com']);

        // Kitas /48 tinklas turi savo ribą.
        $this->asNewBrowser()
            ->withServerVariables(['REMOTE_ADDR' => '2001:db8:abce:1::1'])
            ->post(route('register.store'), $this->form(['email' => 'v4@example.com', 'slug' => 'v4-foto']))
            ->assertRedirect(route('register'));
        $this->assertDatabaseHas('accounts', ['email' => 'v4@example.com']);
    }

    public function test_the_letter_names_the_link_and_its_lifetime(): void
    {
        $letter = new VerifyEmail('http://localhost/login/abc', 30);

        $letter->assertSeeInText('http://localhost/login/abc');
        $letter->assertSeeInText(__('register.mail.expires', ['minutes' => 30]));
        $this->assertSame(__('register.mail.subject'), $letter->envelope()->subject);
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function form(array $override = []): array
    {
        return array_filter([
            'email' => 'jonas@example.com',
            'slug' => 'jonas',
            'terms' => '1',
            'started' => Crypt::encryptString((string) (now()->getTimestamp() - 60)),
            ...$override,
        ], fn (mixed $value): bool => $value !== null);
    }

    private function sentScreen(string $email): string
    {
        return str_replace($email, 'ADRESAS', $this->get(route('register'))->assertSee(__('register.sent.title'))->getContent() ?: '');
    }

    private function runLetterJobs(): void
    {
        foreach (Queue::pushed(SendLoginLink::class) as $job) {
            $job->handle(app(LoginLinkIssuer::class));
        }
    }

    private function deliverVerifyLink(string $email): string
    {
        $this->runLetterJobs();

        return $this->lastVerifyUrl($email);
    }

    private function lastVerifyUrl(?string $email = null): string
    {
        $url = null;

        Mail::assertSent(VerifyEmail::class, function (VerifyEmail $letter) use ($email, &$url): bool {
            $url = $letter->url;

            return $email === null || $letter->hasTo($email);
        });

        $this->assertIsString($url);

        return $url;
    }

    private function lastLoginUrl(): string
    {
        $url = null;

        Mail::assertSent(LoginLink::class, function (LoginLink $letter) use (&$url): bool {
            $url = $letter->url;

            return true;
        });

        $this->assertIsString($url);

        return $url;
    }
}
