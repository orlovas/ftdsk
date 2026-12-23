<?php

namespace App\Admin;

use App\Models\Account;
use App\Models\DeviceSession;
use App\Support\DisplayTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

/**
 * Paskyrų lentelė administravimui (C1). Skaičiai – withCount / withMax, ne užklausimais cikle (8 taisyklė).
 * Gigabaitų skaičiavimas – vienoje vietoje, naudojamas ir paskyros ekrane.
 */
final class AccountTable
{
    /** Vienetas, ne elgsenos skaičius: baitai į GB (1024^3), 2 ženklai po kablelio (brifo C1). */
    private const BYTES_PER_GB = 1024 ** 3;

    /**
     * @return list<string>
     */
    public static function columns(): array
    {
        return [
            __('admin.accounts.column.slug'),
            __('admin.accounts.column.email'),
            __('admin.accounts.column.plan'),
            __('admin.accounts.column.size'),
            __('admin.accounts.column.albums'),
            __('admin.accounts.column.devices'),
            __('admin.accounts.column.last_visit'),
        ];
    }

    /**
     * @param  iterable<Account>  $accounts
     * @return list<list<string|HtmlString>>
     */
    public static function rows(iterable $accounts): array
    {
        $none = (string) __('admin.table.none');

        $rows = [];
        foreach ($accounts as $account) {
            $lastSeen = $account->getAttribute('last_seen_at');

            $rows[] = [
                // Nuoroda į paskyros ekraną; langelis surenkamas su e(), kaip leidžia admin._table.
                new HtmlString('<a class="link" href="'.e(route('admin.accounts.show', $account)).'">'.e($account->slug ?? $none).'</a>'),
                $account->email ?? $none,
                $account->plan->value,
                self::gigabytes($account->bytes_originals),
                (string) $account->getAttribute('albums_count'),
                (string) $account->getAttribute('active_devices_count'),
                DisplayTime::format(is_string($lastSeen) ? Carbon::parse($lastSeen) : null) ?? $none,
            ];
        }

        return $rows;
    }

    /**
     * Aiškūs stulpeliai (2 taisyklė). Paskutinis apsilankymas – max(device_sessions.last_seen_at),
     * įskaitant atšauktus įrenginius: tai paskyros istorija, ne dabartinių įrenginių sąrašas.
     *
     * @return Builder<Account>
     */
    public static function query(): Builder
    {
        return Account::query()
            ->select(['id', 'slug', 'email', 'plan', 'bytes_originals'])
            ->withCount('albums')
            ->withCount(['deviceSessions as active_devices_count' => fn (Builder $devices) => (new DeviceSession)->scopeActive($devices)])
            ->withMax('deviceSessions as last_seen_at', 'last_seen_at');
    }

    public static function gigabytes(int $bytes): string
    {
        return number_format($bytes / self::BYTES_PER_GB, 2, '.', '');
    }
}
