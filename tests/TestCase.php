<?php

namespace Tests;

use App\Alerts\AlertChannel;
use App\Enums\Plan;
use App\Http\DeviceCookie;
use App\Models\Account;
use App\Models\DeviceSession;
use App\Models\Invite;
use App\Services\InviteIssuer;
use App\Storage\OriginalStore;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FakeAlertChannel;
use Tests\Support\FakeOriginalStore;

abstract class TestCase extends BaseTestCase
{
    protected FakeOriginalStore $originals;

    /**
     * Q-091: visi testai perspėjimus siunčia į FakeAlertChannel, kuris kiekvieną žinutę tikrina taisykle (be asmens
     * duomenų ir pavadinimų). Tikrą kanalų parinkimą (log, telegram) tikrinantis testas nustato true.
     */
    protected bool $usesRealAlertChannel = false;

    protected function setUp(): void
    {
        parent::setUp();

        // Plus pakvietimas gauna tarifo pabaigą (D-328); testai neturi nustoti veikti, kai ateis tikroji data.
        config(['ftdsk.plan.default_until' => '2099-12-31']);

        // S1b: įjungtas kieno nors .env jungiklis neturi keisti, kokios nuorodos laukia testai.
        config(['ftdsk.originals.conditional_put' => false]);

        // Symfony Request::create() be antraštės įrašo „en-us,en;q=0.5“; testuose pagal nutylėjimą siunčiame tuščią,
        // kad būtų tikrinamas numatytasis lietuviškas elgesys, kol testas pats nenurodo Accept-Language.
        $this->withHeader('Accept-Language', '');

        // Testai neina į tikrą saugyklą; tikroji S3 realizacija tikrinama tests/Integration.
        $this->originals = new FakeOriginalStore;
        $this->app->instance(OriginalStore::class, $this->originals);

        // Apdorojimo užduotys testuose nevykdomos savaime: jas kviečia pats testas (arba tikrina, kad jos pastatytos).
        Queue::fake();

        if (! $this->usesRealAlertChannel) {
            $this->app->instance(AlertChannel::class, new FakeAlertChannel);
        }
    }

    /**
     * Nauja paskyra su vienu prijungtu įrenginiu. Grąžina įrenginio žetoną.
     */
    protected function signIn(Plan $plan = Plan::Free): string
    {
        return $this->activateInvite($this->issueInvite($plan)['token']);
    }

    protected function accountOf(string $deviceToken): Account
    {
        $device = DeviceSession::findActiveByToken($deviceToken);

        $this->assertNotNull($device);

        return $device->account;
    }

    /**
     * @return array{invite: Invite, token: string}
     */
    protected function issueInvite(Plan $plan = Plan::Free, ?string $slug = null): array
    {
        return app(InviteIssuer::class)->issue($plan, null, $slug);
    }

    /**
     * Kita užklausa siunčiama be jokių slapukų – kaip iš naujos naršyklės.
     */
    protected function asNewBrowser(): static
    {
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $this->flushHeaders();
        $this->withHeader('Accept-Language', '');

        return $this;
    }

    /**
     * Kita užklausa siunčiama su šio įrenginio slapuku.
     */
    protected function asDevice(string $deviceToken): static
    {
        // withCredentials: be jo JSON užklausos (postJson) slapukų nesiunčia.
        return $this->asNewBrowser()->withCredentials()->withCookie(DeviceCookie::name(), $deviceToken);
    }

    /**
     * Paspaudžia pakvietimo mygtuką iš naujos naršyklės ir grąžina įrenginio žetoną. Adresas siunčiamas visada,
     * kaip žmogaus įrašytas ftdsk+ formoje; kur jo nereikia (Free, paskyra jau su adresu), jis nepaisomas (Q-125).
     */
    protected function activateInvite(string $inviteToken): string
    {
        $response = $this->asNewBrowser()->post(route('invite.activate', ['token' => $inviteToken]), [
            'email' => 'invited-'.substr(hash('sha256', $inviteToken), 0, 16).'@example.test',
        ]);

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
