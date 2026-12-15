<?php

namespace Tests\Feature;

use App\Models\DeviceSession;
use App\Services\ApiTokens;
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
            // Nuoroda po tekstu: tas pats href jau yra meniu viršuje, todėl tikrinama eilės tvarka.
            ->assertSeeInOrder([__('ftdsk.devices.tokens_note'), 'href="'.route('app.lightroom').'"'], false);
    }

    public function test_revoking_a_device_leaves_the_lightroom_tokens(): void
    {
        $issued = $this->issueInvite();
        $laptop = $this->activateInvite($issued['token']);
        $phone = $this->activateInvite($issued['token']);
        $account = $this->accountOf($laptop);
        app(ApiTokens::class)->issue($account, 'Studija');
        $session = DeviceSession::findActiveByToken($phone);
        $this->assertNotNull($session);

        $this->asDevice($laptop)->post(route('app.devices.revoke', ['device' => $session->id]))->assertRedirect(route('app.devices'));

        $this->assertNull(DeviceSession::findActiveByToken($phone));
        $this->assertSame(1, $account->apiTokens()->whereNull('revoked_at')->count());
    }
}
