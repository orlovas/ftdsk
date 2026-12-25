<?php

namespace App\Services;

use App\Alerts\RawNoticeAlerts;
use App\Alerts\RenewalAlerts;
use App\Enums\ActorType;
use App\Enums\LoggedAction;
use App\Enums\Plan;
use App\Jobs\SendBillingNotice;
use App\Jobs\SendPlanNotice;
use App\Jobs\SendRawEraseNotice;
use App\Models\Account;
use App\Models\Album;
use App\Services\Billing\Renewal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * ftdsk+ galiojimo pabaiga (D-327, LIM2): paskyra perkeliama į Free ir išsiunčiami laiškai prieš pabaigą.
 *
 * Pratęsiamam (mokančiam) ftdsk+ laiškai „baigiasi“ nesiunčiami: žr. Renewal.
 * Perkėlimas keičia tik tarifą: nuotraukos, albumai ir galerijos lieka, apimtis nemažinama, o nauji failai keliami pagal Free
 * ribas (Quota). Pati komanda nieko netrina; vienintelis terminas – RAW: po 90 dienų juos ištrina TrashPurger (D-354). Kiti
 * tarifo trynimo terminai (D-064, D-264) iki betos pabaigos nevykdomi.
 * Paskyros stulpeliai quota_bytes, max_file_bytes ir max_devices (sutarta ranka) nekeičiami.
 */
final class PlanExpirer
{
    public function __construct(
        private readonly ActionLog $log,
        private readonly RawNoticeAlerts $alerts,
        private readonly Renewal $renewal,
        private readonly RenewalAlerts $renewalAlerts,
    ) {}

    /**
     * @return int kiek paskyrų perkelta į Free
     */
    public function expire(): int
    {
        $expired = 0;
        $unpaid = [];

        try {
            Account::query()
                ->where('plan', Plan::Plus)
                ->whereNotNull('plan_until')
                ->where('plan_until', '<=', Carbon::now())
                ->orderBy('id')
                ->pluck('id')
                ->each(function (string $id) use (&$expired, &$unpaid): void {
                    $renewing = false;
                    /** @var array{key: string, id: string}|null $notice */
                    $notice = DB::transaction(function () use ($id, &$expired, &$renewing): ?array {
                        // Tikrinama iš naujo po užrakto: tarifas galėjo būti pratęstas, kol ėjome per sąrašą.
                        $account = Account::query()->lockForUpdate()->find($id);

                        // Mokantis, kurio pratęsimo Stripe dar nenuskaičiavo, lieka ftdsk+ (Account::awaitsRenewal).
                        if ($account === null || $account->plan !== Plan::Plus || $account->plan_until === null || $account->plan_until->isFuture()
                            || $account->awaitsRenewal()) {
                            return null;
                        }

                        $account->plan = Plan::Free;
                        $account->save();

                        $this->log->record(ActorType::Cli, null, LoggedAction::PlanExpired, $account, [], null);
                        $expired++;

                        $renewing = $account->renews();

                        return $this->endNoticeFor($account);
                    });

                    if ($renewing) {
                        $unpaid[] = $id;
                    }

                    // Raktas ir užduotis – iškart po transakcijos (ne DB::afterCommit, kad veiktų ir testuose su RefreshDatabase):
                    // nepavykus perkėlimui, transakcija išmeta išimtį ir čia neateinama.
                    if ($notice !== null && Cache::add($notice['key'], true, Carbon::now()->addDays(3))) {
                        SendPlanNotice::dispatch($notice['id'], 0);
                    }
                });
        } finally {
            // Ir sustojus pusiaukelėje: kitą naktį jau perkeltų paskyrų sąraše nebebus.
            if ($unpaid !== []) {
                $this->renewalAlerts->noPaymentEvent($unpaid);
            }
        }

        return $expired;
    }

    /**
     * Pastato laiškus paskyroms, kurių ftdsk+ baigiasi po ftdsk.plan.notice_days dienų (pagal UTC datą). Kiekvienam
     * (paskyra, pabaigos data, dienos) – ne daugiau kaip vienas laiškas, nors komanda paleista kelis kartus.
     *
     * Automatiškai pratęsiamiems (Renewal) „baigiasi“ laiškas nesiunčiamas; metiniam – priminimas apie pratęsimą.
     *
     * Taip pat – prieš ištrinant RAW po ftdsk+ (D-354, Q-103), tik paskyroms, kurios RAW turi.
     *
     * @return int kiek laiškų pastatyta į eilę
     */
    public function notify(): int
    {
        $queued = $this->notifyRawErasing();

        foreach ((array) config('ftdsk.plan.notice_days') as $days) {
            $day = Carbon::now()->addDays((int) $days);

            $accounts = Account::query()
                ->where('plan', Plan::Plus)
                ->whereNotNull('email')
                ->whereBetween('plan_until', [$day->copy()->startOfDay(), $day->copy()->endOfDay()])
                ->orderBy('id')
                ->get(['id', 'plan_until', 'stripe_subscription_id', 'subscription_status', 'subscription_cancel_at', 'subscription_interval']);

            foreach ($accounts as $account) {
                // Pratęsiamas pats: „ftdsk+ baigiasi“ jam netinka; metiniam – tik priminimas apie pratęsimą (D-292).
                $renews = $this->renewal->renews($account);

                if ($renews && ! ($this->renewal->yearly($account) && (int) $days === (int) config('ftdsk.billing.renewal_reminder_days'))) {
                    continue;
                }

                $key = 'plan-notice:'.$account->id.':'.$account->plan_until?->format('Y-m-d').':'.$days;

                if (! Cache::add($key, true, Carbon::now()->addDays(3))) {
                    continue;
                }

                if ($renews) {
                    SendBillingNotice::dispatch($account->id, 'renewal');
                } else {
                    SendPlanNotice::dispatch($account->id, (int) $days);
                }

                $queued++;
            }
        }

        return $queued;
    }

    /**
     * Laiškas pabaigos dieną (D-456): kai paskyra ką tik perkelta į Free. Tas pats raktas kaip notify(), todėl dubliai
     * neišeina; grąžinamas duomenų rinkinys, kurį expire() išsiunčia iškart po transakcijos.
     *
     * @return array{key: string, id: string}|null
     */
    private function endNoticeFor(Account $account): ?array
    {
        // Pratęsiamas pats, bet vebhuko apie apmokėjimą nebuvo ir per renewal_grace_hours: „baigėsi“ jam netiesa, kaip ir notify().
        if (! config('ftdsk.plan.notice_on_end') || $account->email === null || $account->plan_until === null || $this->renewal->renews($account)) {
            return null;
        }

        return [
            'key' => 'plan-notice:'.$account->id.':'.$account->plan_until->format('Y-m-d').':0',
            'id' => $account->id,
        ];
    }

    private function notifyRawErasing(): int
    {
        $queued = 0;

        foreach ((array) config('ftdsk.raw.erase_notice_days') as $days) {
            $day = Carbon::now()->addDays((int) $days);
            $withoutAddress = [];

            $accounts = Account::query()
                ->where('plan', Plan::Free)
                ->whereBetween('raw_erase_after', [$day->copy()->startOfDay(), $day->copy()->endOfDay()])
                ->whereIn('id', Album::query()->withRaw()->select('account_id'))
                ->orderBy('id')
                ->get(['id', 'email', 'raw_erase_after']);

            foreach ($accounts as $account) {
                $key = 'raw-notice:'.$account->id.':'.$account->raw_erase_after?->format('Y-m-d').':'.$days;

                // Be adreso laiško raktas neužimamas: pridėjus adresą tą pačią dieną, laiškas dar išeis.
                if ($account->email === null) {
                    if (! Cache::has($key.':alert')) {
                        $withoutAddress[$key.':alert'] = $account->id;
                    }

                    continue;
                }

                if (! Cache::add($key, true, Carbon::now()->addDays(3))) {
                    continue;
                }

                SendRawEraseNotice::dispatch($account->id, (int) $days);
                $queued++;
            }

            // Raktai užimami tik pristačius: nepavykęs perspėjimas bus pakartotas kitu paleidimu.
            if ($withoutAddress !== [] && $this->alerts->noAddress(array_values($withoutAddress), (int) $days)) {
                foreach (array_keys($withoutAddress) as $key) {
                    Cache::put($key, true, Carbon::now()->addDays(3));
                }
            }
        }

        return $queued;
    }
}
