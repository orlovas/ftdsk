<?php

namespace App\Admin\Http\Controllers;

use App\Admin\AccountTable;
use App\Admin\AccountTerms;
use App\Admin\AlbumTable;
use App\Admin\InviteTable;
use App\Admin\PageSize;
use App\Enums\AdminAction;
use App\Enums\ExportReason;
use App\Enums\LoggedAction;
use App\Enums\Plan;
use App\Models\Account;
use App\Models\Admin;
use App\Models\DeviceSession;
use App\Services\AccountExports;
use App\Services\ActionLog;
use App\Support\DisplayTime;
use App\Support\Limits;
use Carbon\CarbonInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * C1: vienos paskyros ekranas (ADR-B17, D-198). Tik skaito: laukai, albumai (kaip C2), kvietimai, įrenginiai.
 * Paskutinis apsilankymas imamas iš įrenginių sąrašo; galiojančių skaičius – tuo
 * pačiu scope „active“, kaip visur.
 */
final class AccountController
{
    public function __invoke(Request $request, ActionLog $log, AccountExports $exports, string $id): View
    {
        $account = Account::query()
            ->select(['id', 'slug', 'email', 'plan', 'plan_until', 'quota_bytes', 'max_file_bytes', 'max_devices', 'limits_note', 'referred_by', 'bytes_originals', 'payment_disputed_at', ...Account::RENEWAL_COLUMNS])
            ->findOrFail($id);

        // Peržiūra – iškart po taikinio užkrovimo, prieš kitus duomenis (brifo 12 taisyklė, D-205).
        // Ribą (ne dažniau kaip kartą per valandą porai administratorius + taikinys) laiko pats viewed().
        $log->viewed($request, LoggedAction::ViewAccount, $account);

        $albums = AlbumTable::query()
            ->where('account_id', $account->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(PageSize::ROWS);

        // Kvietimų istorija neribojama, todėl ir ji puslapiuojama po 50; savo puslapio vardas,
        // kad albumų ?page= jos nekeistų. Stulpeliai jau InviteTable::query() select().
        $invites = InviteTable::query()
            ->where('account_id', $account->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(PageSize::ROWS, ['*'], 'invites_page');

        $devices = DeviceSession::query()
            ->select(['id', 'user_agent', 'last_seen_at', 'revoked_at'])
            ->where('account_id', $account->id)
            ->orderByDesc('last_seen_at')
            ->orderByDesc('id')
            ->get();

        $activeIds = DeviceSession::query()->where('account_id', $account->id)->active()->pluck('id');
        $limits = Limits::for($account);
        $export = $exports->latest($account);
        $none = (string) __('admin.table.none');
        $lastSeen = $devices->max('last_seen_at');

        return view('admin.account', [
            'columns' => AccountTable::columns(),
            'rows' => [[
                $account->slug ?? $none,
                $account->email ?? $none,
                $account->plan->value,
                AccountTable::gigabytes($account->bytes_originals),
                (string) $albums->total(),
                (string) $activeIds->count(),
                DisplayTime::format($lastSeen instanceof CarbonInterface ? $lastSeen : null) ?? $none,
            ]],
            'albumColumns' => AlbumTable::columns(),
            'albumRows' => AlbumTable::rows($albums),
            'albums' => $albums,
            'inviteColumns' => InviteTable::columns(),
            'inviteRows' => InviteTable::rows($invites),
            'invites' => $invites,
            // W4: forma rodoma, kai yra kur siųsti ir vaidmuo gali; tikrai tikrina SendLoginLinkController ir AuthorizeAdminAction.
            'accountId' => $account->id,
            'canSendLoginLink' => $account->email !== null && AdminAction::SendLoginLink->allows(Admin::signedIn($request)->role),
            'loginLinkMinutes' => (int) config('ftdsk.login.link_ttl_minutes'),
            // W5a: forma rodoma tik tam, kas gali; tikrai tikrina AuthorizeAdminAction.
            'canChangeEmail' => AdminAction::ChangeEmail->allows(Admin::signedIn($request)->role),
            'emailChangeHours' => (int) config('ftdsk.email_change.link_ttl_hours'),
            // LIM3: sąlygų forma (tik owner); forma rodoma stulpelių reikšmėmis, o veikiančios ribos – iš Limits.
            'canChangeTerms' => AdminAction::ChangeTerms->allows(Admin::signedIn($request)->role),
            // D-495: ginčo žymos nuėmimas (tik owner, tik kai žyma uždėta).
            'canClearDispute' => $account->payment_disputed_at !== null && AdminAction::ClearDispute->allows(Admin::signedIn($request)->role),
            'disputedAt' => DisplayTime::format($account->payment_disputed_at),
            // D-452: visų albumų eksportas (tik owner) ir paskutinis prašymas; failų ir nuorodų į juos čia nėra (D-207).
            'canRequestExport' => AdminAction::RequestExport->allows(Admin::signedIn($request)->role),
            'exportEveryDays' => (int) config('ftdsk.export.regular_every_days'),
            'exportReasons' => ExportReason::byOperator(),
            'lastExport' => $export === null ? null : (string) __($export->ready_at === null ? 'admin.export.last_pending' : 'admin.export.last_ready', [
                'reason' => __('admin.export.reason.'.$export->reason->value),
                'requested' => DisplayTime::format($export->requested_at),
                'ready' => DisplayTime::format($export->ready_at),
            ]),
            'terms' => [
                'plan' => $account->plan->value,
                'plan_until' => $account->plan === Plan::Plus ? AccountTerms::date($account) : '',
                'quota_gb' => AccountTerms::units($account->quota_bytes, AccountTerms::BYTES_PER_GB),
                'max_file_mb' => AccountTerms::units($account->max_file_bytes, AccountTerms::BYTES_PER_MB),
                'max_devices' => $account->max_devices,
                'limits_note' => $account->limits_note ?? '',
                'referred_by' => $account->referred_by ?? '',
            ],
            'effectiveLimits' => [
                'plan' => $account->effectivePlan()->value,
                'quota' => $limits->quotaShownBytes() === null ? null : AccountTerms::units($limits->quotaShownBytes(), AccountTerms::BYTES_PER_GB),
                'max_file' => AccountTerms::units($limits->maxFileBytes(), AccountTerms::BYTES_PER_MB),
                'max_devices' => $limits->maxDevices(),
            ],
            'deviceColumns' => [
                __('admin.account.device.agent'),
                __('admin.account.device.last_seen'),
                __('admin.account.device.revoked'),
            ],
            'deviceRows' => array_map(fn (DeviceSession $device): array => [
                $device->user_agent ?? $none,
                DisplayTime::format($device->last_seen_at) ?? $none,
                // Neatšauktas, bet dėl nenaudojimo nebegaliojantis (ExpiresWhenIdle) neturi atrodyti veikiantis.
                DisplayTime::format($device->revoked_at)
                    ?? ($activeIds->contains($device->id) ? $none : (string) __('admin.account.device.idle')),
            ], $devices->all()),
        ]);
    }
}
