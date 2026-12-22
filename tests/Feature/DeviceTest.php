<?php

namespace Tests\Feature;

use App\Http\DeviceCookie;
use App\Http\Middleware\AuthenticateDevice;
use App\Models\DeviceSession;
use App\Support\SecretToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class DeviceTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_browser_without_a_device_cookie_cannot_open_the_cabinet(): void
    {
        $response = $this->get(route('app.albums'))
            ->assertUnauthorized()
            ->assertSee(__('ftdsk.auth.required.title'));

        $this->assertNoStorePrivate($response->headers->get('Cache-Control'));
    }

    public function test_an_unknown_device_cookie_is_rejected(): void
    {
        $response = $this->asDevice(SecretToken::generate())
            ->get(route('app.albums'))
            ->assertUnauthorized();

        $this->assertNoStorePrivate($response->headers->get('Cache-Control'));
    }

    public function test_authenticated_cabinet_responses_send_no_store_private(): void
    {
        $device = $this->activateInvite($this->issueInvite()['token']);

        foreach ([route('app.albums'), route('app.profile')] as $url) {
            $response = $this->asDevice($device)->get($url)->assertOk();
            $this->assertNoStorePrivate($response->headers->get('Cache-Control'));
        }
    }

    #[DataProvider('explicitCacheHeaders')]
    public function test_authenticate_device_preserves_explicit_caching_headers(string $cacheControl): void
    {
        $device = $this->activateInvite($this->issueInvite()['token']);
        $request = Request::create('/app/example');
        $request->cookies->set(DeviceCookie::name(), $device);
        $downstream = new Response('ok', 200, ['Cache-Control' => $cacheControl]);
        $expected = $downstream->headers->get('Cache-Control');

        $response = (new AuthenticateDevice)->handle(
            $request,
            fn (): Response => $downstream,
        );

        $this->assertSame($expected, $response->headers->get('Cache-Control'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function explicitCacheHeaders(): array
    {
        return [
            'public' => ['public'],
            'private max-age' => ['private, max-age=60'],
            'public max-age' => ['public, max-age=3600'],
            's-maxage' => ['s-maxage=60'],
        ];
    }

    #[DataProvider('defaultedCacheHeaders')]
    public function test_authenticate_device_sets_no_store_private_when_caching_is_not_explicit(string $cacheControl): void
    {
        $device = $this->activateInvite($this->issueInvite()['token']);
        $request = Request::create('/app/example');
        $request->cookies->set(DeviceCookie::name(), $device);

        $response = (new AuthenticateDevice)->handle(
            $request,
            fn (): Response => new Response('ok', 200, ['Cache-Control' => $cacheControl]),
        );

        $this->assertNoStorePrivate($response->headers->get('Cache-Control'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function defaultedCacheHeaders(): array
    {
        return [
            'private' => ['private'],
            'private must-revalidate' => ['private, must-revalidate'],
            'no-store without private' => ['no-store'],
        ];
    }

    public function test_a_revoked_device_loses_access_on_its_next_request(): void
    {
        $issued = $this->issueInvite();
        $laptop = $this->activateInvite($issued['token']);
        $phone = $this->activateInvite($issued['token']);

        $this->asDevice($phone)->get(route('app.albums'))->assertOk();

        $phoneSession = DeviceSession::findActiveByToken($phone);
        $this->assertNotNull($phoneSession);

        $this->asDevice($laptop)
            ->post(route('app.devices.revoke', ['device' => $phoneSession->id]))
            ->assertRedirect(route('app.devices'));

        $this->asDevice($phone)->get(route('app.albums'))->assertUnauthorized();
        $this->asDevice($laptop)->get(route('app.albums'))->assertOk();
    }

    public function test_revoking_the_current_device_signs_it_out(): void
    {
        $issued = $this->issueInvite();
        $laptop = $this->activateInvite($issued['token']);

        $session = DeviceSession::findActiveByToken($laptop);
        $this->assertNotNull($session);

        $this->asDevice($laptop)
            ->post(route('app.devices.revoke', ['device' => $session->id]))
            ->assertRedirect(route('home'));

        $this->asDevice($laptop)->get(route('app.albums'))->assertUnauthorized();
    }

    public function test_a_device_of_another_account_cannot_be_revoked(): void
    {
        $mine = $this->activateInvite($this->issueInvite()['token']);
        $theirs = $this->activateInvite($this->issueInvite()['token']);

        $theirSession = DeviceSession::findActiveByToken($theirs);
        $this->assertNotNull($theirSession);

        $this->asDevice($mine)
            ->post(route('app.devices.revoke', ['device' => $theirSession->id]))
            ->assertNotFound();

        $this->asDevice($theirs)->get(route('app.albums'))->assertOk();
    }

    public function test_the_devices_page_lists_only_devices_of_the_account(): void
    {
        $issued = $this->issueInvite();
        $laptop = $this->activateInvite($issued['token']);
        $this->activateInvite($issued['token']);
        $this->activateInvite($this->issueInvite()['token']);

        $response = $this->asDevice($laptop)->get(route('app.devices'))->assertOk();

        $this->assertCount(2, $response->viewData('devices'));
    }

    public function test_the_health_route_answers(): void
    {
        $this->get('/up')->assertOk();
    }

    private function assertNoStorePrivate(?string $header): void
    {
        $this->assertSame('no-store, private', $header);
    }
}
