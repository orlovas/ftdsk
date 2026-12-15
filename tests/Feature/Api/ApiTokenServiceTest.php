<?php

namespace Tests\Feature\Api;

use App\Exceptions\ApiTokenIssuerRevoked;
use App\Exceptions\ApiTokenLimitReached;
use App\Mail\EmailChangeLink;
use App\Models\ApiToken;
use App\Models\DeviceSession;
use App\Services\ApiTokens;
use App\Services\EmailChangeApplier;
use App\Services\EmailChangeIssuer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Lightroom įskiepio tokenai (L6, L7): saugoma tik maiša, ribotas skaičius, atšaukiami.
 */
class ApiTokenServiceTest extends TestCase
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

    public function test_a_revoked_or_unknown_token_is_not_accepted(): void
    {
        $issued = $this->issue('MacBook');
        $tokens = app(ApiTokens::class);

        $this->assertNull($tokens->authenticate(null));
        $this->assertNull($tokens->authenticate(str_repeat('a', 64)));
        $this->assertSame($issued['token']->id, $tokens->authenticate($issued['secret'])?->id);
        $this->assertNotNull($issued['token']->fresh()?->last_used_at);

        $tokens->revoke($this->accountOf($this->device), $issued['token']->id);

        $this->assertNull($tokens->authenticate($issued['secret']));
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

        $this->assertNull(app(ApiTokens::class)->authenticate($secret));
    }

    /** Įrenginys paimtas iki atjungimo, kaip užklausoje, kuri AuthenticateDevice praėjo prieš el. pašto keitimą. */
    public function test_a_device_revoked_meanwhile_gets_no_token(): void
    {
        $account = $this->accountOf($this->device);
        $issuer = DeviceSession::query()->where('account_id', $account->id)->sole();
        DeviceSession::query()->whereKey($issuer->id)->update(['revoked_at' => now()]);

        try {
            app(ApiTokens::class)->issue($account, 'MacBook', $issuer);
            $this->fail('Atjungtas įrenginys gavo tokeną.');
        } catch (ApiTokenIssuerRevoked) {
            $this->assertSame(0, ApiToken::query()->count());
        }
    }

    /**
     * @return array{token: ApiToken, secret: string}
     */
    private function issue(string $name): array
    {
        return app(ApiTokens::class)->issue($this->accountOf($this->device), $name);
    }
}
