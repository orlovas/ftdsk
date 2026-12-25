<?php

namespace App\Admin;

use App\Models\Account;
use App\Models\DeviceSession;
use App\Models\Invite;
use App\Support\DisplayTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kvietimų lentelė administravimui (C1). Būsena – tik Invite::status() (brifo C1: neperskaičiuoti);
 * užimtų įrenginių skaičius – withCount, ne devicesInUse() cikle (8 taisyklė).
 * Naudoja InvitesController (visi kvietimai) ir AccountController (vienos paskyros kvietimai).
 */
final class InviteTable
{
    /**
     * @return list<string>
     */
    public static function columns(): array
    {
        return [
            __('admin.invites.column.account'),
            __('admin.invites.column.plan'),
            __('admin.invites.column.status'),
            __('admin.invites.column.devices'),
            __('admin.invites.column.expires'),
            __('admin.invites.column.created'),
        ];
    }

    /**
     * @param  iterable<Invite>  $invites
     * @return list<list<string>>
     */
    public static function rows(iterable $invites): array
    {
        $none = (string) __('admin.table.none');

        $rows = [];
        foreach ($invites as $invite) {
            // Kvietimas gali būti be paskyros (account_id null): tada rodomas brūkšnys.
            $accountSlug = $invite->account?->slug;

            $rows[] = [
                $accountSlug ?? $none,
                $invite->plan->value,
                $invite->status()->value,
                (int) $invite->getAttribute('devices_in_use').' / '.$invite->max_devices,
                DisplayTime::format($invite->expires_at) ?? $none,
                DisplayTime::format($invite->created_at) ?? $none,
            ];
        }

        return $rows;
    }

    /**
     * Aiškūs stulpeliai (2 taisyklė): be žetono maišos. Įrenginių skaičius – subužklausa, ne užklausimas cikle.
     *
     * @return Builder<Invite>
     */
    public static function query(): Builder
    {
        return Invite::query()
            ->select(['id', 'account_id', 'plan', 'max_devices', 'expires_at', 'created_at'])
            ->withCount(['deviceSessions as devices_in_use' => fn (Builder $devices) => (new DeviceSession)->scopeActive($devices)])
            ->with(['account' => fn (BelongsTo $account) => $account->select(['id', 'slug', 'plan', 'plan_until', 'max_devices', ...Account::RENEWAL_COLUMNS])]);
    }
}
