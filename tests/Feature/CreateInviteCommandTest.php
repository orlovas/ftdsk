<?php

namespace Tests\Feature;

use App\Enums\Plan;
use App\Models\Account;
use App\Models\Invite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function test_it_reserves_the_photographers_address_and_the_activation_uses_that_account(): void
    {
        $this->artisan('ftdsk:invite', ['--slug' => 'jonas'])->assertSuccessful();

        $invite = Invite::query()->sole();
        $account = Account::query()->sole();

        $this->assertSame('jonas', $account->slug);
        $this->assertSame($account->id, $invite->account_id);
        $this->assertSame(Plan::Free, $account->plan);
        $this->assertSame(0, $invite->devicesInUse());
    }

    public function test_activating_an_invite_with_an_address_connects_the_device_to_that_account(): void
    {
        $issued = $this->issueInvite(Plan::Plus, 'jonas');

        $account = $this->accountOf($this->activateInvite($issued['token']));

        $this->assertSame('jonas', $account->slug);
        $this->assertSame(Plan::Plus, $account->plan);
        $this->assertSame(1, Account::query()->count());
    }

    public function test_without_an_address_no_account_is_created_before_activation(): void
    {
        $this->artisan('ftdsk:invite')->assertSuccessful();

        $this->assertSame(0, Account::query()->count());
    }

    #[DataProvider('badSlugs')]
    public function test_it_refuses_a_bad_address(string $slug): void
    {
        $this->artisan('ftdsk:invite', ['--slug' => $slug])->assertFailed();

        $this->assertSame(0, Invite::query()->count());
        $this->assertSame(0, Account::query()->count());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function badSlugs(): array
    {
        return [
            'too short' => ['ab'],
            'reserved' => ['admin'],
            'reserved (invite)' => ['invite'],
            'capital letters' => ['Jonas'],
            'underscore' => ['jonas_k'],
            'lithuanian letters' => ['žalgiris'],
            'leading hyphen' => ['-jonas'],
            'double hyphen' => ['jonas--k'],
            'too long' => [str_repeat('a', 64)],
            'empty' => [''],
            'only a space' => [' '],
            'trailing newline' => ["jonas\n"],
        ];
    }

    public function test_the_reserved_addresses_from_the_brief_are_all_in_the_list(): void
    {
        // B-02, 0.5: šie žodžiai užimti sistemos adresams ir niekada neturi tapti fotografo adresu.
        foreach (['app', 'invite', 'login', 'api', 'tv', 'admin', 'www', 'static', 'assets'] as $word) {
            $this->assertContains($word, config('ftdsk.account.reserved_slugs'), $word);
        }
    }

    public function test_an_address_that_is_taken_cannot_be_issued_even_when_the_service_is_called_directly(): void
    {
        $this->issueInvite(Plan::Free, 'jonas');

        $this->expectException(ValidationException::class);

        $this->issueInvite(Plan::Free, 'jonas');
    }

    public function test_it_refuses_an_address_that_is_taken(): void
    {
        $this->artisan('ftdsk:invite', ['--slug' => 'jonas'])->assertSuccessful();
        $this->artisan('ftdsk:invite', ['--slug' => 'jonas'])->assertFailed();

        $this->assertSame(1, Invite::query()->count());
        $this->assertSame(1, Account::query()->count());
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
