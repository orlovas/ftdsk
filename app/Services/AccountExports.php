<?php

namespace App\Services;

use App\Enums\ExportReason;
use App\Exceptions\ExportRefused;
use App\Models\Account;
use App\Models\AccountExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Vienintelė vieta, kuri pradeda visų albumų eksportą (D-450…D-452, ToS 7.4). Paties fotografo prašymas – ne dažniau kaip
 * kartą per ftdsk.export.regular_every_days ir tik kai niekas neruošiama. Paslaugos uždarymo ir sutarties nutraukimo
 * (operatorius) – be ribos: laukiantis fotografo prašymas jų nestabdo, o jie fotografo termino neprailgina. Antras toks pat
 * laukiantis operatoriaus prašymas nieko nepagreitintų, todėl nekuriamas.
 */
final class AccountExports
{
    /**
     * @throws ExportRefused
     */
    public function request(Account $account, ExportReason $reason): AccountExport
    {
        return DB::transaction(function () use ($account, $reason): AccountExport {
            // Paskyros užraktas: du vienalaikiai prašymai neturi praeiti pro ribą abu.
            Account::query()->lockForUpdate()->findOrFail($account->id);

            $pending = AccountExport::query()->where('account_id', $account->id)->whereNull('ready_at');

            if ($reason === ExportReason::Regular ? $pending->exists() : $pending->where('reason', $reason)->exists()) {
                throw new ExportRefused;
            }

            $nextAt = $reason === ExportReason::Regular ? $this->nextRegularAt($account) : null;

            if ($nextAt !== null) {
                throw new ExportRefused($nextAt);
            }

            return AccountExport::query()->create([
                'account_id' => $account->id,
                'reason' => $reason,
                'requested_at' => Carbon::now(),
            ]);
        });
    }

    /**
     * Kada fotografas galės prašyti vėl; null – jau dabar.
     */
    public function nextRegularAt(Account $account): ?Carbon
    {
        $last = AccountExport::query()
            ->where('account_id', $account->id)
            ->where('reason', ExportReason::Regular)
            ->latest('requested_at')
            ->first();

        $next = $last?->requested_at->copy()->addDays((int) config('ftdsk.export.regular_every_days'));

        return $next?->isFuture() === true ? $next : null;
    }

    /**
     * Ką fotografas dabar gali siųstis: naujausias paruoštas ir dar galiojantis. Vėlesnis laukiantis prašymas (fotografo ar
     * operatoriaus) jo neužstoja: pažadėtos 7 dienos lieka.
     */
    public function available(Account $account): ?AccountExport
    {
        return AccountExport::query()->where('account_id', $account->id)->whereNotNull('ready_at')
            ->where('expires_at', '>', Carbon::now())->latest('ready_at')->first();
    }

    public function pending(Account $account): bool
    {
        return AccountExport::query()->where('account_id', $account->id)->whereNull('ready_at')->exists();
    }

    /** Paskutinis prašymas operatoriaus ekranui; ką gali atsisiųsti fotografas – ne iš čia. */
    public function latest(Account $account): ?AccountExport
    {
        return AccountExport::query()->where('account_id', $account->id)->latest('requested_at')->latest('id')->first();
    }

    /**
     * Nuorodos baigėsi, o duomenų failas dar saugykloje (D-502). Trina TrashPurger.
     *
     * @return Builder<AccountExport>
     */
    public function expired(): Builder
    {
        return AccountExport::query()->whereNotNull('manifest_key')->where('expires_at', '<=', Carbon::now());
    }

    /** Failas ištrintas. Eilutė lieka: iš jos skaičiuojama, kada fotografas galės prašyti vėl. */
    public function forgetFile(AccountExport $export): void
    {
        $export->forceFill(['manifest_key' => null])->save();
    }
}
