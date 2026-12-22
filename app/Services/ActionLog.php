<?php

namespace App\Services;

use App\Enums\ActorType;
use App\Enums\AdminAction;
use App\Enums\AdminRole;
use App\Enums\LoggedAction;
use App\Enums\Plan;
use App\Models\Account;
use App\Models\ActionLogEntry;
use App\Models\Admin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Throwable;

/**
 * Vienintelė vieta, kuri rašo į action_log (D-205). Eilutės tik prirašomos: keitimo ir trynimo kodo nėra
 * (tikrina tests/Architecture/ActionLogTest), o metodai sukurtos eilutės negrąžina – kvietėjas neturi ko keisti.
 *
 * meta – tik id ir parametrai (WP-10): kiekvienas leidžiamas raktas turi savo reikšmės patikrą (safeMetaValue()).
 * Kitaip – klaida: tai programuotojo klaida, ji turi kristi teste, o ne patekti į žurnalą. Naujas raktas pridedamas
 * čia, ir šis failas yra rizikos zonoje.
 */
final class ActionLog
{
    private const USER_AGENT_LENGTH = 255;

    /**
     * Prisijungusio administratoriaus veiksmas per /admin.
     *
     * @param  array<string, int|bool|string|null>  $meta
     */
    public function admin(Request $request, Admin $admin, LoggedAction $action, ?Model $target = null, array $meta = []): void
    {
        $this->record(ActorType::Admin, $admin->getKey(), $action, $target, $meta, $request);
    }

    /**
     * Administratorius atidarė fotografo duomenis (D-205). Kviečiama viena eilute iš ekrano valdiklio (docs/admin/BRIEF.md);
     * view_* rašomi tik čia: record() juos atmeta, kad riba nebūtų apeinama.
     * Eilutė rašoma ne dažniau kaip kas admin.view_log_every_minutes porai administratorius + taikinys (D-205: pora, todėl
     * view_account ir view_photos to paties taikinio per tą valandą – viena eilutė). Riba laikoma talpykloje (add – vienas
     * iš lygiagrečių): ją nuvalius gali atsirasti viena papildoma eilutė.
     */
    public function viewed(Request $request, LoggedAction $view, Model $target): void
    {
        if (! $view->isView()) {
            throw new InvalidArgumentException('Not a view action: '.$view->value);
        }

        $admin = $request->user('admin');

        if (! $admin instanceof Admin) {
            // Ekranas be AuthenticateAdmin – programuotojo klaida, ne tyli praleista eilutė.
            throw new LogicException('A view is logged only for a signed-in admin.');
        }

        $targetId = $target->getKey();

        if ($targetId === null || $targetId === '') {
            // Be id visi taikiniai gautų vieną ribą, o žurnale liktų eilutė be taikinio.
            throw new LogicException('A view needs a loaded target id (select the id column).');
        }

        $key = 'action-log:view:'.$admin->getKey().':'.self::targetType($target).':'.$targetId;

        if (! Cache::add($key, true, 60 * (int) config('ftdsk.admin.view_log_every_minutes'))) {
            return;
        }

        try {
            $this->write(ActorType::Admin, $admin->getKey(), $view, $target, [], $request);
        } catch (Throwable $exception) {
            // Neįrašyta peržiūra neturi uždaryti ribos visai valandai.
            Cache::forget($key);

            throw $exception;
        }
    }

    /**
     * Komanda serveryje (php artisan ...): kas ją paleido, programa nežino.
     *
     * @param  array<string, int|bool|string|null>  $meta
     */
    public function cli(LoggedAction $action, ?Model $target = null, array $meta = []): void
    {
        $this->record(ActorType::Cli, null, $action, $target, $meta, null);
    }

    /**
     * @param  array<string, int|bool|string|null>  $meta
     */
    public function record(ActorType $actorType, ?string $actorId, LoggedAction $action, ?Model $target, array $meta, ?Request $request): void
    {
        if ($action->isView()) {
            throw new InvalidArgumentException('View actions are logged through viewed(): '.$action->value);
        }

        $this->write($actorType, $actorId, $action, $target, $meta, $request);
    }

    /**
     * Kada pateiktas šios prenumeratos atsisakymo pareiškimas (D-503); null – nepateiktas. Grąžinamas tik laikas, ne eilutė.
     */
    public function withdrawalReceivedAt(Account $account, string $subscriptionId): ?Carbon
    {
        return ActionLogEntry::query()->where('action', LoggedAction::WithdrawalReceived->value)
            ->where('target_type', self::targetType($account))->where('target_id', $account->id)
            ->orderBy('id')->get()
            ->first(fn (ActionLogEntry $entry): bool => ($entry->meta['subscription'] ?? null) === $subscriptionId)
            ?->created_at;
    }

    /**
     * @param  array<string, int|bool|string|null>  $meta
     */
    private function write(ActorType $actorType, ?string $actorId, LoggedAction $action, ?Model $target, array $meta, ?Request $request): void
    {
        $this->assertSafeMeta($meta);

        $entry = new ActionLogEntry;
        $entry->actor_type = $actorType;
        $entry->actor_id = $actorId;
        $entry->action = $action->value;
        $entry->target_type = $target !== null ? self::targetType($target) : null;
        $entry->target_id = $target?->getKey();
        $entry->meta = $meta === [] ? null : $meta;
        $entry->ip = $request?->ip();
        $userAgent = mb_substr((string) $request?->userAgent(), 0, self::USER_AGENT_LENGTH);
        $entry->user_agent = $userAgent !== '' ? $userAgent : null;
        $entry->save();
    }

    /**
     * Taikinio tipas žurnale: modelio vardas mažosiomis (admin, account, album). Tas pats žodis – ir perspėjimuose
     * (AdminActionAlerts), kad žinutę būtų galima sutapatinti su žurnalo eilute.
     */
    public static function targetType(Model $target): string
    {
        return Str::snake(class_basename($target));
    }

    /**
     * @param  array<array-key, mixed>  $meta
     */
    private function assertSafeMeta(array $meta): void
    {
        foreach ($meta as $key => $value) {
            if (! $this->safeMetaValue($key, $value)) {
                // Pačios reikšmės klaidoje nerodome: ji gali būti būtent tai, ko žurnale negali būti.
                throw new InvalidArgumentException('action_log meta is not allowed: '.$key);
            }
        }
    }

    private function safeMetaValue(int|string $key, mixed $value): bool
    {
        return match ($key) {
            // Administratoriaus rolė (ftdsk:admin-create).
            'role' => is_string($value) && AdminRole::tryFrom($value) !== null,
            // Ši nesėkmė užrakino el. paštą (D-202) arba veiksmų patvirtinimą (D-203).
            'locked' => is_bool($value),
            // Administratoriaus veiksmas (D-204): tik AdminAction reikšmė, ne laisvas tekstas.
            'action' => is_string($value) && AdminAction::tryFrom($value) !== null,
            // Išduoto kvietimo tarifas ir galiojimas dienomis (W3, D-209).
            'plan' => is_string($value) && Plan::tryFrom($value) !== null,
            'valid_days' => is_int($value) && $value > 0,
            // Paskyros sąlygų keitimas (LIM3, D-326): nauja reikšmė; null – grįžta prie tarifo (plan_until: be pabaigos).
            'plan_until' => $value === null || (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1),
            'quota_bytes', 'max_file_bytes', 'max_devices' => $value === null || (is_int($value) && $value > 0),
            // Tik kad pakeista: pats tekstas (pastaba, kas atvedė) į žurnalą nerašomas.
            'note_changed', 'referred_changed' => is_bool($value),
            // Buhalterijos CSV mėnuo (D-490).
            'month' => is_string($value) && preg_match('/^\d{4}-\d{2}$/', $value) === 1,
            // Pranešimas apie turinį, pagal kurį užblokuota galerija (D-272): tik jo ULID.
            'report_id' => is_string($value) && Str::isUlid($value),
            // Atsisakymo pareiškimas (D-503): kurios prenumeratos. Tik Stripe prenumeratos id.
            'subscription' => is_string($value) && preg_match('/^sub_\w+$/D', $value) === 1,
            default => false,
        };
    }
}
