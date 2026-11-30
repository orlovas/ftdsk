<?php

namespace Tests\Feature;

use App\Jobs\SendLoginLink;
use App\Mail\LoginLink;
use App\Models\LoginToken;
use App\Services\LoginLinkIssuer;
use App\Support\SecretToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class LoginMailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->accountOf($this->signIn())->forceFill(['email' => 'jonas@example.com'])->save();
    }

    public function test_a_known_address_gets_a_letter_with_a_one_time_link(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');

        $this->asNewBrowser()
            ->post(route('login.send'), ['email' => '  Jonas@Example.COM '])
            ->assertRedirect(route('login'));

        $this->get(route('login'))
            ->assertOk()
            ->assertSee(__('ftdsk.login.sent.title'))
            ->assertSee('jonas@example.com');

        $url = $this->deliverAndGetLink('jonas@example.com');
        $token = Str::afterLast($url, '/');

        $link = LoginToken::query()->sole();
        $this->assertSame(SecretToken::hash($token), $link->token_hash);
        $this->assertTrue($link->expires_at->eq(Carbon::now()->addMinutes((int) config('ftdsk.login.link_ttl_minutes'))));
        $this->assertDatabaseMissing('login_tokens', ['token_hash' => $token]);

        $this->asNewBrowser()->get($url)->assertOk()->assertSee(__('ftdsk.login.confirm.button'));
    }

    public function test_the_queue_holds_only_the_address_and_the_token_is_made_by_the_job(): void
    {
        $this->asNewBrowser()->post(route('login.send'), ['email' => 'jonas@example.com']);

        Queue::assertPushedOn((string) config('ftdsk.login.mail_queue'), SendLoginLink::class, fn (SendLoginLink $job): bool => $job->email === 'jonas@example.com');
        $this->assertSame(0, LoginToken::query()->count());
        Mail::assertNothingSent();
    }

    public function test_an_unknown_address_gets_the_same_page_and_no_letter(): void
    {
        $this->asNewBrowser()->post(route('login.send'), ['email' => 'jonas@example.com']);
        $known = str_replace('jonas@example.com', 'ADRESAS', $this->get(route('login'))->getContent() ?: '');

        $this->asNewBrowser()
            ->post(route('login.send'), ['email' => 'nera@example.com'])
            ->assertRedirect(route('login'));
        $unknown = str_replace('nera@example.com', 'ADRESAS', $this->get(route('login'))->getContent() ?: '');

        $this->assertSame($known, $unknown);
        Queue::assertPushed(SendLoginLink::class, 2);

        $this->runLetterJobs();

        Mail::assertSentCount(1);
        Mail::assertNotSent(LoginLink::class, fn (LoginLink $letter): bool => $letter->hasTo('nera@example.com'));
        $this->assertSame(1, LoginToken::query()->count());
    }

    public function test_the_link_points_to_app_url_whatever_host_the_request_names(): void
    {
        $this->asNewBrowser()->post('http://evil.example/login', ['email' => 'jonas@example.com']);

        $this->assertStringStartsWith(config('app.url').'/login/', $this->deliverAndGetLink('jonas@example.com'));
    }

    public function test_letters_from_one_network_are_limited_without_telling_so_but_another_network_still_gets_one(): void
    {
        $max = (int) config('ftdsk.login.max_letters_per_email_and_network');

        for ($i = 0; $i <= $max; $i++) {
            $this->asNewBrowser()
                ->post(route('login.send'), ['email' => 'jonas@example.com'])
                ->assertRedirect(route('login'))
                ->assertSessionHas('login_sent', 'jonas@example.com');
        }

        Queue::assertPushed(SendLoginLink::class, $max);

        $this->asNewBrowser()
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
            ->post(route('login.send'), ['email' => 'jonas@example.com']);

        Queue::assertPushed(SendLoginLink::class, $max + 1);
    }

    public function test_letters_to_one_address_have_a_daily_ceiling_across_networks(): void
    {
        config(['ftdsk.login.max_letters_per_email_per_day' => 4]);

        for ($i = 1; $i <= 6; $i++) {
            $this->asNewBrowser()
                ->withServerVariables(['REMOTE_ADDR' => "203.0.113.{$i}"])
                ->post(route('login.send'), ['email' => 'jonas@example.com'])
                ->assertSessionHas('login_sent', 'jonas@example.com');
        }

        Queue::assertPushed(SendLoginLink::class, 4);
    }

    public function test_ipv6_addresses_of_one_48_network_share_the_limits(): void
    {
        $max = (int) config('ftdsk.login.max_letters_per_email_and_network');

        for ($i = 0; $i <= $max; $i++) {
            $this->asNewBrowser()
                ->withServerVariables(['REMOTE_ADDR' => "2001:db8:1:{$i}::1"])
                ->post(route('login.send'), ['email' => 'jonas@example.com']);
        }

        Queue::assertPushed(SendLoginLink::class, $max);
    }

    public function test_requests_from_one_network_are_limited(): void
    {
        $max = (int) config('ftdsk.login.max_requests_per_ip');

        for ($i = 0; $i < $max; $i++) {
            $this->asNewBrowser()->post(route('login.send'), ['email' => "kitas{$i}@example.com"])->assertSessionHasNoErrors();
        }

        $this->asNewBrowser()
            ->post(route('login.send'), ['email' => 'jonas@example.com'])
            ->assertSessionHasErrors('email');

        Queue::assertPushed(SendLoginLink::class, $max);
        Queue::assertNotPushed(SendLoginLink::class, fn (SendLoginLink $job): bool => $job->email === 'jonas@example.com');
    }

    public function test_a_bad_address_is_refused_and_nothing_is_queued(): void
    {
        foreach (['', 'ne-pastas', ['jonas@example.com']] as $email) {
            $this->asNewBrowser()
                ->post(route('login.send'), ['email' => $email])
                ->assertSessionHasErrors(['email' => __('ftdsk.email.invalid')]);
        }

        Queue::assertNotPushed(SendLoginLink::class);
    }

    public function test_the_letter_names_the_link_and_its_lifetime(): void
    {
        $letter = new LoginLink('http://localhost/login/abc', 30);

        $letter->assertSeeInText('http://localhost/login/abc');
        $letter->assertSeeInText(__('ftdsk.login.mail.expires', ['minutes' => 30]));
    }

    public function test_pages_without_access_lead_to_the_login_form(): void
    {
        $this->asNewBrowser()->get(route('app.albums'))->assertSee(route('login'));
        $this->asNewBrowser()->get(route('login'))->assertOk()->assertSee(__('ftdsk.login.send'));
        $this->asDevice($this->signIn())->get(route('login'))->assertRedirect(route('app.albums'));
    }

    private function runLetterJobs(): void
    {
        foreach (Queue::pushed(SendLoginLink::class) as $job) {
            $job->handle(app(LoginLinkIssuer::class));
        }
    }

    private function deliverAndGetLink(string $email): string
    {
        $this->runLetterJobs();

        $url = null;

        Mail::assertSent(LoginLink::class, function (LoginLink $letter) use ($email, &$url): bool {
            $url = $letter->url;

            return $letter->hasTo($email);
        });

        $this->assertIsString($url);

        return $url;
    }
}
