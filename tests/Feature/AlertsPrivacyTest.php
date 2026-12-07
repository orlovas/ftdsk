<?php

namespace Tests\Feature;

use App\Alerts\AdminActionAlerts;
use App\Alerts\AdminLoginAlerts;
use App\Alerts\AlertChannel;
use App\Alerts\Heartbeat;
use App\Enums\AdminAction;
use App\Enums\PhotoStatus;
use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\AssertionFailedError;
use Tests\Feature\Admin\CreatesAdmins;
use Tests\Feature\Admin\CreatesPhotographers;
use Tests\Support\FakeAlertChannel;
use Tests\TestCase;

/**
 * Q-091 (D-259): į Telegram ir healthchecks.io neišeina el. paštai, vardai, albumų ir failų pavadinimai. Pagrindinė patikra –
 * taisyklė FakeAlertChannel::send() visuose testuose; čia – kad ji tikrai veikia, ir kiekvienas perspėjimų šaltinis paleistas
 * su „sočiais“ duomenimis (vardas, profilis, pavadinimas su diakritikais).
 */
class AlertsPrivacyTest extends TestCase
{
    use CreatesAdmins;
    use CreatesPhotographers;
    use RefreshDatabase;

    private FakeAlertChannel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->channel = new FakeAlertChannel;
        $this->app->instance(AlertChannel::class, $this->channel);
    }

    public function test_the_rule_catches_an_email_a_name_and_an_album_title(): void
    {
        $account = $this->account('jonas');
        $account->forceFill(['display_name' => 'Ona Žėrutė', 'instagram' => 'zerute.foto'])->save();
        $this->photo($this->album($account, 'Rūtos ir Mariaus vestuvės'), PhotoStatus::Ready);

        // Kiekviena reikšmė – iš savo kolonos ir nesutampa su paskyros adresu „jonas“.
        foreach (['to ona@pastas.lt', 'by ONA ŽĖRUTĖ', 'ig zerute.foto', 'album Rūtos ir Mariaus vestuvės', 'file nuotrauka.jpg'] as $leak) {
            try {
                $this->channel->send($leak);
                $this->fail('Not caught: '.$leak);
            } catch (AssertionFailedError $caught) {
                $this->assertStringContainsString('Q-091', $caught->getMessage());
            }
        }

        $this->assertSame([], $this->channel->messages);
    }

    public function test_every_alert_source_sends_only_ids_and_numbers(): void
    {
        $account = $this->account('jonas');
        $account->forceFill(['display_name' => 'Jonas Žėrutis', 'website_url' => 'https://zerutis.lt', 'instagram' => 'jonas.foto'])->save();
        $album = $this->album($account, 'Rūtos ir Mariaus vestuvės');
        $this->photo($album, PhotoStatus::Ready);
        $admin = $this->createAdmin('sergej.admin@example.lt');

        app(AdminLoginAlerts::class)->succeeded($admin);
        app(AdminLoginAlerts::class)->failed();
        app(AdminLoginAlerts::class)->stepUpFailed();
        foreach (AdminAction::cases() as $action) {
            app(AdminActionAlerts::class)->performed($admin, $action, $action === AdminAction::IssueInvite ? $this->invite($account) : $account);
        }
        app(AdminActionAlerts::class)->performed($admin, AdminAction::SendLoginLink, $album);

        $uptime = tempnam(sys_get_temp_dir(), 'uptime');
        file_put_contents($uptime, '60.00 10.00');
        $this->artisan('ftdsk:server-started', ['--uptime-file' => $uptime])->assertSuccessful();
        unlink($uptime);

        $this->assertCount(4 + count(AdminAction::cases()) + 1, $this->channel->messages);
        foreach ($this->channel->messages as $message) {
            $this->assertDoesNotMatchRegularExpression('/[^\s@]+@[^\s@]+/', $message);
        }
    }

    public function test_the_heartbeat_sends_a_bare_get_to_the_secret_url(): void
    {
        Http::fake(['*' => Http::response('OK')]);
        config(['ftdsk.heartbeat.scheduler_url' => 'https://hc-ping.com/secret-uuid']);
        $this->account('jonas');

        Heartbeat::ping('scheduler_url');

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
            && $request->url() === 'https://hc-ping.com/secret-uuid'
            && $request->body() === '');
    }
}
