<?php

namespace Tests;

use App\Enums\Plan;
use App\Http\DeviceCookie;
use App\Models\Invite;
use App\Services\InviteIssuer;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

abstract class TestCase extends BaseTestCase
{
    /**
     * @return array{invite: Invite, token: string}
     */
    protected function issueInvite(Plan $plan = Plan::Free): array
    {
        return app(InviteIssuer::class)->issue($plan);
    }

    /**
     * Kita užklausa siunčiama be jokių slapukų – kaip iš naujos naršyklės.
     */
    protected function asNewBrowser(): static
    {
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $this->flushHeaders();

        return $this;
    }

    /**
     * Kita užklausa siunčiama su šio įrenginio slapuku.
     */
    protected function asDevice(string $deviceToken): static
    {
        return $this->asNewBrowser()->withCookie(DeviceCookie::name(), $deviceToken);
    }

    /**
     * Paspaudžia pakvietimo mygtuką iš naujos naršyklės ir grąžina įrenginio žetoną.
     */
    protected function activateInvite(string $inviteToken): string
    {
        $response = $this->asNewBrowser()->post(route('invite.activate', ['token' => $inviteToken]));

        $response->assertRedirect(route('app.albums'));

        return $this->deviceTokenFrom($response);
    }

    /**
     * @param  TestResponse<Response>  $response
     */
    protected function deviceTokenFrom(TestResponse $response): string
    {
        $cookie = $response->getCookie(DeviceCookie::name());

        $this->assertNotNull($cookie, 'Device cookie was not set.');
        $this->assertNotEmpty($cookie->getValue());

        return (string) $cookie->getValue();
    }
}
