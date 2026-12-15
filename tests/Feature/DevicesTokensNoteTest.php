<?php

namespace Tests\Feature;

use App\Models\DeviceSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Q-136: įrenginio atjungimas Lightroom tokenų neatšaukia, todėl puslapis „Įrenginiai“ tai sako ir veda į „Lightroom“.
 */
class DevicesTokensNoteTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_devices_page_says_where_the_lightroom_tokens_are_revoked(): void
    {
        $this->asDevice($this->signIn())->get(route('app.devices'))->assertOk()
            ->assertSee(__('ftdsk.devices.tokens_note'))
            ->assertSee('href="'.route('app.lightroom').'"', false);
    }

    public function test_revoking_a_device_leaves_the_lightroom_tokens(): void
    {
        $issued = $this->issueInvite();
        $laptop = $this->activateInvite($issued['token']);
        $phone = $this->activateInvite($issued['token']);
        $account = $this->accountOf($laptop);
        $account->apiTokens()->create(['name' => 'Studija', 'token_hash' => hash('sha256', 'x')]);
        $session = DeviceSession::findActiveByToken($phone);
        $this->assertNotNull($session);

        $this->asDevice($laptop)->post(route('app.devices.revoke', ['device' => $session->id]))->assertRedirect(route('app.devices'));

        $this->assertSame(1, $account->apiTokens()->whereNull('revoked_at')->count());
    }
}
