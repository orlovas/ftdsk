<?php

namespace App\Admin;

use Illuminate\Support\Facades\Route;

/**
 * Administravimo navigacija žodžiais (B1, D-119). Sąraše – visi ekranai iš brifo, bet nuoroda
 * atsiranda tik tada, kai maršrutas jau yra routes/admin.php: dar nesukurto ekrano nuorodos nėra.
 */
final class Navigation
{
    /**
     * Maršruto vardas => teksto raktas faile lang/lt/admin.php.
     *
     * @var array<string, string>
     */
    private const SCREENS = [
        'admin.home' => 'admin.nav.home',
        'admin.accounts' => 'admin.nav.accounts',
        'admin.invites' => 'admin.nav.invites',
        'admin.albums' => 'admin.nav.albums',
        'admin.photos' => 'admin.nav.photos',
        'admin.jobs' => 'admin.nav.jobs',
        'admin.zip-parts' => 'admin.nav.zip',
        'admin.reports' => 'admin.nav.reports',
        'admin.accounting' => 'admin.nav.accounting',
        'admin.log' => 'admin.nav.log',
    ];

    /**
     * @return list<array{url: string, label: string, active: bool}>
     */
    public static function links(): array
    {
        $links = [];

        foreach (self::SCREENS as $name => $key) {
            if (! Route::has($name)) {
                continue;
            }

            $links[] = [
                'url' => route($name),
                'label' => (string) __($key),
                'active' => request()->routeIs($name),
            ];
        }

        return $links;
    }
}
