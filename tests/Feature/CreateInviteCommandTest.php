<?php

namespace Tests\Feature;

use App\Enums\Plan;
use App\Models\Invite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateInviteCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_an_invite_and_prints_a_link(): void
    {
        $this->artisan('ftdsk:invite', ['--plan' => 'plus'])
            ->expectsOutputToContain('/invite/')
            ->assertSuccessful();

        $invite = Invite::query()->sole();

        $this->assertSame(Plan::Plus, $invite->plan);
        $this->assertSame(3, $invite->max_devices);
        $this->assertTrue($invite->expires_at->isFuture());
    }

    public function test_it_refuses_an_unknown_plan(): void
    {
        $this->artisan('ftdsk:invite', ['--plan' => 'gold'])->assertFailed();

        $this->assertSame(0, Invite::query()->count());
    }

    public function test_it_refuses_a_bad_number_of_days(): void
    {
        $this->artisan('ftdsk:invite', ['--days' => '0'])->assertFailed();

        $this->assertSame(0, Invite::query()->count());
    }
}
