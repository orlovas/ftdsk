<?php

namespace Tests\Feature;

use App\Mail\LoginLink;
use App\Models\LoginToken;
use App\Support\SecretToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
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
        $this->asNewBrowser()
            ->post(route('login.send'), ['email' => '  Jonas@Example.COM '])
            ->assertRedirect(route('login'));

        $this->get(route('login'))
            ->assertOk()
            ->assertSee(__('ftdsk.login.sent.title'))
            ->assertSee('jonas@example.com');

        $url = $this->sentLink('jonas@example.com');
        $token = Str::afterLast($url, '/');

        $this->assertSame(SecretToken::hash($token), LoginToken::query()->sole()->token_hash);
        $this->assertDatabaseMissing('login_tokens', ['token_hash' => $token]);

        $this->asNewBrowser()->get($url)->assertOk()->assertSee(__('ftdsk.login.confirm.button'));
    }

    public function test_an_unknown_address_gets_the_same_answer_and_no_letter(): void
    {
        $this->asNewBrowser()
            ->post(route('login.send'), ['email' => 'nera@example.com'])
            ->assertRedirect(route('login'))
            ->assertSessionHas('login_sent', 'nera@example.com');

        $this->get(route('login'))->assertOk()->assertSee(__('ftdsk.login.sent.title'));

        Mail::assertNothingQueued();
        $this->assertSame(0, LoginToken::query()->count());
    }

    public function test_the_link_points_to_app_url_whatever_host_the_request_names(): void
    {
        $this->asNewBrowser()->post('http://evil.example/login', ['email' => 'jonas@example.com']);

        $this->assertStringStartsWith(config('app.url').'/login/', $this->sentLink('jonas@example.com'));
    }

    public function test_letters_to_one_address_are_limited_without_telling_so(): void
    {
        $max = (int) config('ftdsk.login.max_letters_per_email');

        for ($i = 0; $i <= $max; $i++) {
            $this->asNewBrowser()
                ->post(route('login.send'), ['email' => 'jonas@example.com'])
                ->assertRedirect(route('login'))
                ->assertSessionHas('login_sent', 'jonas@example.com');
        }

        Mail::assertQueuedCount($max);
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

        Mail::assertNothingQueued();
    }

    public function test_a_bad_address_is_refused_and_nothing_is_sent(): void
    {
        foreach (['', 'ne-pastas', ['jonas@example.com']] as $email) {
            $this->asNewBrowser()
                ->post(route('login.send'), ['email' => $email])
                ->assertSessionHasErrors(['email' => __('ftdsk.email.invalid')]);
        }

        Mail::assertNothingQueued();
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

    private function sentLink(string $email): string
    {
        $url = null;

        Mail::assertQueued(LoginLink::class, function (LoginLink $letter) use ($email, &$url): bool {
            $url = $letter->url;

            return $letter->hasTo($email) && $letter->queue === config('ftdsk.login.mail_queue');
        });

        $this->assertIsString($url);

        return $url;
    }
}
