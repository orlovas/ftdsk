<?php

namespace App\Services;

use App\Models\Account;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Registracijų skaičiai (G3): perspėjimui operatoriui ir administravimo pradžiai. Tik skaičiai. „Registracija“ – paskyra be
 * kvietimo; ji laukia, kol nepatvirtintas el. paštas ir nė karto nebuvo įrenginio (Account::awaitsVerification).
 */
final class RegistrationStats
{
    /** Per paskutines 24 val. sukurtos registracijos (patvirtintos ir ne). */
    public function lastDay(): int
    {
        return $this->registrations()->where('created_at', '>=', Carbon::now()->subDay())->count();
    }

    /** Laukiančios patvirtinimo dabar. */
    public function waiting(): int
    {
        return $this->registrations()->whereNull('email_verified_at')->whereDoesntHave('deviceSessions')->count();
    }

    /**
     * @return Builder<Account>
     */
    private function registrations(): Builder
    {
        return Account::query()->whereDoesntHave('invite');
    }
}
