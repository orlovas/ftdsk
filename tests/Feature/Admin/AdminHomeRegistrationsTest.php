<?php

namespace Tests\Feature\Admin;

use App\Admin\Http\Controllers\HomeController;
use App\Enums\Plan;
use App\Models\Account;
use App\Models\DeviceSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * G3: administravimo pradžioje – registracijos per 24 val. ir laukiančios patvirtinimo (tik skaičiai, ta pati 60 s talpykla).
 */
class AdminHomeRegistrationsTest extends TestCase
{
    use CreatesAdmins;
    use RefreshDatabase;

    public function test_home_counts_registrations_in_a_day_and_those_waiting_for_confirmation(): void
    {
        $this->signIn();
        $this->registration('nauja-1', 0.1);
        $opened = $this->registration('nauja-2', 0.2);
        $opened->email_verified_at = Carbon::now();
        $opened->save();
        DeviceSession::open($opened, null, 'test');
        $this->registration('sena-1', 3);
        $this->registration('sena-2', 9);

        $this->createAdmin();
        $this->loginAsAdmin();

        $html = (string) $this->get('/admin')->assertOk()->getContent();

        $this->assertCounter($html, (string) __('register.admin.registrations_day'), 2);
        $this->assertCounter($html, (string) __('register.admin.registrations_waiting'), 3);

        $cached = Cache::get(HomeController::CACHE_KEY);
        $this->assertIsArray($cached);
        $this->assertSame(2, $cached['registrations_day']);
        $this->assertSame(3, $cached['registrations_waiting']);
    }

    private function assertCounter(string $html, string $label, int $value): void
    {
        $pattern = '#<li class="rows__item">\s*<a class="link" href="'.preg_quote(e(route('admin.accounts')), '#').'">'.preg_quote(e($label), '#').'</a>\s*<span[^>]*>'.$value.'</span>\s*</li>#';

        $this->assertMatchesRegularExpression($pattern, $html, "Counter [$label] with value [$value] not found.");
    }

    private function registration(string $slug, float $daysOld): Account
    {
        $account = new Account(['plan' => Plan::Free]);
        $account->slug = $slug;
        $account->email = $slug.'@example.com';
        $account->created_at = Carbon::now()->subMinutes((int) ($daysOld * 24 * 60));
        $account->save();

        return $account;
    }
}
