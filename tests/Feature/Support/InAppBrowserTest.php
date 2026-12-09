<?php

namespace Tests\Feature\Support;

use App\Support\InAppBrowser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * T3: InAppBrowser atpažįsta įterptas socialinių tinklų naršykles ir praleidžia įprastas.
 */
class InAppBrowserTest extends TestCase
{
    #[DataProvider('inAppAgents')]
    public function test_matches_in_app_user_agents(?string $userAgent, bool $expected): void
    {
        $this->assertSame($expected, InAppBrowser::matches($userAgent));
    }

    /**
     * @return array<string, array{?string, bool}>
     */
    public static function inAppAgents(): array
    {
        return [
            'null' => [null, false],
            'empty' => ['', false],
            'safari' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1', false],
            'chrome' => ['Mozilla/5.0 (Linux; Android 15) AppleWebKit/537.36 Chrome/130.0.0.0 Mobile Safari/537.36', false],
            'facebook fban' => ['Mozilla/5.0 [FBAN/FBIOS;FBAV/450.0.0]', true],
            'facebook fbav' => ['Mozilla/5.0 FBAV/450.0', true],
            'facebook fb_iab' => ['Mozilla/5.0 [FB_IAB/FB4A]', true],
            'instagram lowercase' => ['Mozilla/5.0 (iPhone) instagram 320.0.0', true],
            'messenger' => ['Mozilla/5.0 Messenger/440.0', true],
        ];
    }
}
