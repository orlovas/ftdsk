<?php

namespace Tests\Feature\Api;

use App\Enums\Plan;
use App\Exceptions\ApiTokenLimitReached;
use App\Mail\EmailChangeLink;
use App\Models\ApiToken;
use App\Models\DeviceSession;
use App\Services\ApiTokens;
use App\Services\EmailChangeApplier;
use App\Services\EmailChangeIssuer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Lightroom įskiepio tokenai (L6–L8): saugoma tik maiša, ribotas skaičius, atšaukiami, ne įrenginys.
 */
class ApiTokenTest extends TestCase
{
    use RefreshDatabase;

    private string $device;

    protected function setUp(): void
    {
        parent::setUp();

        $this->device = $this->signIn();
    }

    public function test_only_the_hash_of_a_token_is_stored(): void
    {
        $issued = $this->issue('MacBook');

        $row = ApiToken::query()->sole();

        $this->assertSame(hash('sha256', $issued['secret']), $row->token_hash);
        $this->assertSame('MacBook', $row->name);
        $this->assertStringNotContainsString($issued['secret'], (string) json_encode($row->getAttributes()));
        $this->assertStringNotContainsString($row->token_hash, (string) json_encode($row));
    }

    public function test_five_active_tokens_are_the_default_limit_and_revoking_frees_a_place(): void
    {
        $issued = [];

        for ($i = 1; $i <= 5; $i++) {
            $issued[] = $this->issue('pc '.$i);
        }

        try {
            $this->issue('pc 6');
            $this->fail('A sixth token was issued.');
        } catch (ApiTokenLimitReached $e) {
            $this->assertSame(5, $e->limit);
        }

        app(ApiTokens::class)->revoke($this->accountOf($this->device), $issued[0]['token']->id);

        $this->issue('pc 6');
        $this->assertSame(6, ApiToken::query()->count(), 'A revoked token stays in the table.');
    }

    public function test_the_limit_comes_from_the_configuration(): void
    {
        config(['ftdsk.api.max_tokens' => 1]);
        $this->issue('a');

        $this->expectException(ApiTokenLimitReached::class);
        $this->issue('b');
    }

    public function test_a_token_of_another_account_cannot_be_revoked(): void
    {
        $issued = $this->issue('mine');
        $other = $this->signIn();

        $this->assertFalse(app(ApiTokens::class)->revoke($this->accountOf($other), $issued['token']->id));
        $this->assertNull($issued['token']->fresh()?->revoked_at);
    }

    public function test_the_api_refuses_a_request_without_a_valid_token(): void
    {
        $issued = $this->issue('MacBook');

        $this->me(null)->assertStatus(401)->assertJson(['error' => 'unauthorized'])->assertJsonStructure(['error', 'message']);
        $this->me(str_repeat('a', 64))->assertStatus(401)->assertJson(['error' => 'unauthorized']);
        $this->me($issued['secret'])->assertOk();

        app(ApiTokens::class)->revoke($this->accountOf($this->device), $issued['token']->id);

        $this->me($issued['secret'])->assertStatus(401);
    }

    public function test_a_token_is_not_a_device_and_does_not_open_the_cabinet(): void
    {
        $devices = DeviceSession::query()->count();
        $secret = $this->issue('MacBook')['secret'];

        $this->me($secret)->assertOk();

        $this->assertSame($devices, DeviceSession::query()->count());
        $this->asNewBrowser()->withToken($secret)->get(route('app.albums'))->assertStatus(401);
    }

    public function test_the_device_cookie_does_not_open_the_api(): void
    {
        $this->asDevice($this->device)->getJson('/api/v1/me')->assertStatus(401);
    }

    public function test_the_last_use_is_recorded(): void
    {
        $issued = $this->issue('MacBook');
        $this->assertNull($issued['token']->fresh()?->last_used_at);

        $this->me($issued['secret'])->assertOk();

        $this->assertNotNull($issued['token']->fresh()?->last_used_at);
    }

    public function test_me_reports_the_account_the_plan_and_the_plugin_versions(): void
    {
        config(['ftdsk.plugin' => ['latest_version' => '1.2.0', 'minimum_version' => '1.1.0', 'download_url' => null]]);
        $plus = $this->signIn(Plan::Plus);
        $secret = app(ApiTokens::class)->issue($this->accountOf($plus), 'Studio')['secret'];

        $this->me($secret)->assertOk()->assertJson([
            'account' => ['email' => $this->accountOf($plus)->email],
            'plus_active' => true,
            'max_file_bytes' => (int) config('ftdsk.upload.max_file_bytes'),
            'plugin' => ['latest_version' => '1.2.0', 'minimum_version' => '1.1.0', 'download_url' => null],
        ]);

        $this->me($this->issue('Free')['secret'])->assertOk()->assertJson(['plus_active' => false]);
    }

    public function test_requests_are_limited_per_token_and_answer_429_in_the_api_format(): void
    {
        config(['ftdsk.rate_limits.api_per_token_per_minute' => 3]);
        $first = $this->issue('a')['secret'];
        $second = $this->issue('b')['secret'];

        for ($i = 0; $i < 3; $i++) {
            $this->me($first)->assertOk();
        }

        $this->me($first)->assertStatus(429)->assertJson(['error' => 'rate_limited'])->assertHeader('Retry-After');
        $this->me($second)->assertOk();
    }

    public function test_requests_without_a_token_are_limited_per_network(): void
    {
        config(['ftdsk.rate_limits.api_per_network_per_minute' => 2]);

        $this->me(str_repeat('a', 64))->assertStatus(401);
        $this->me(str_repeat('b', 64))->assertStatus(401);
        $this->me(str_repeat('c', 64))->assertStatus(429);
    }

    public function test_the_token_reaches_neither_the_log_nor_an_error_body(): void
    {
        $logged = '';
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
            $logged .= $event->message.print_r($event->context, true);
        });
        config(['ftdsk.rate_limits.api_per_token_per_minute' => 2]);
        $secret = $this->issue('MacBook')['secret'];

        $bodies = $this->me($secret)->getContent();
        $bodies .= $this->asNewBrowser()->withToken($secret)->getJson('/api/v1/nothing')->assertNotFound()->getContent();
        $bodies .= $this->me($secret)->getContent();
        $bodies .= $this->me($secret)->assertStatus(429)->getContent();

        $this->assertStringNotContainsString($secret, $logged);
        $this->assertStringNotContainsString($secret, (string) $bodies);
    }

    public function test_error_messages_follow_accept_language(): void
    {
        $lt = $this->asNewBrowser()->getJson('/api/v1/me')->json('message');
        $en = $this->asNewBrowser()->withHeader('Accept-Language', 'en')->getJson('/api/v1/me')->json('message');

        $this->assertSame(__('api.errors.unauthorized', [], 'lt'), $lt);
        $this->assertSame(__('api.errors.unauthorized', [], 'en'), $en);
        $this->assertNotSame($lt, $en);
    }

    public function test_confirming_a_new_email_revokes_the_tokens(): void
    {
        $account = $this->accountOf($this->device);
        $secret = $this->issue('MacBook')['secret'];
        Mail::fake();
        app(EmailChangeIssuer::class)->send($account->id, 'new@example.test');
        $url = '';
        Mail::assertSent(EmailChangeLink::class, function (EmailChangeLink $mail) use (&$url): bool {
            $url = $mail->url;

            return true;
        });

        app(EmailChangeApplier::class)->apply(Str::afterLast($url, '/'), Request::create('/'));

        $this->me($secret)->assertStatus(401);
    }

    /**
     * @return array{token: ApiToken, secret: string}
     */
    private function issue(string $name): array
    {
        return app(ApiTokens::class)->issue($this->accountOf($this->device), $name);
    }

    /**
     * @return TestResponse<Response>
     */
    private function me(?string $secret): TestResponse
    {
        $this->asNewBrowser();

        return $secret === null ? $this->getJson('/api/v1/me') : $this->withToken($secret)->getJson('/api/v1/me');
    }
}
