<?php

namespace App\Services;

use App\Enums\ActorType;
use App\Enums\LoggedAction;
use App\Models\ActionLogEntry;
use App\Models\Admin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Vienintelė vieta, kuri rašo į action_log (D-205). Eilutės tik prirašomos: keitimo ir trynimo kodo nėra
 * (tikrina tests/Architecture/ActionLogTest).
 *
 * meta – tik id ir parametrai (WP-10). Raktas, kuris gali reikšti asmens duomenis ar paslaptį, ir reikšmė su tarpu,
 * eta ženklu ar ilgesnė nei 64 ženklai atmetami su klaida: tai programuotojo klaida, ji turi kristi teste, o ne patekti į žurnalą.
 */
final class ActionLog
{
    private const FORBIDDEN_META_KEY = '/mail|pass|token|hash|secret|code|totp|name|title|key/i';

    private const ALLOWED_META_VALUE = '/^[A-Za-z0-9_.:-]{1,64}$/';

    private const USER_AGENT_LENGTH = 255;

    /**
     * Prisijungusio administratoriaus veiksmas per /admin.
     *
     * @param  array<string, int|bool|string|null>  $meta
     */
    public function admin(Request $request, Admin $admin, LoggedAction $action, ?Model $target = null, array $meta = []): ActionLogEntry
    {
        return $this->record(ActorType::Admin, $admin->getKey(), $action, $target, $meta, $request);
    }

    /**
     * Komanda serveryje (php artisan ...): kas ją paleido, programa nežino.
     *
     * @param  array<string, int|bool|string|null>  $meta
     */
    public function cli(LoggedAction $action, ?Model $target = null, array $meta = []): ActionLogEntry
    {
        return $this->record(ActorType::Cli, null, $action, $target, $meta, null);
    }

    /**
     * @param  array<string, int|bool|string|null>  $meta
     */
    public function record(ActorType $actorType, ?string $actorId, LoggedAction $action, ?Model $target, array $meta, ?Request $request): ActionLogEntry
    {
        $this->assertSafeMeta($meta);

        $entry = new ActionLogEntry;
        $entry->actor_type = $actorType;
        $entry->actor_id = $actorId;
        $entry->action = $action->value;
        $entry->target_type = $target !== null ? Str::snake(class_basename($target)) : null;
        $entry->target_id = $target?->getKey();
        $entry->meta = $meta === [] ? null : $meta;
        $entry->ip = $request?->ip();
        $userAgent = mb_substr((string) $request?->userAgent(), 0, self::USER_AGENT_LENGTH);
        $entry->user_agent = $userAgent !== '' ? $userAgent : null;
        $entry->save();

        return $entry;
    }

    /**
     * @param  array<array-key, mixed>  $meta
     */
    private function assertSafeMeta(array $meta): void
    {
        foreach ($meta as $key => $value) {
            if (! is_string($key) || preg_match(self::FORBIDDEN_META_KEY, $key) === 1) {
                throw new InvalidArgumentException('action_log meta key is not allowed: '.$key);
            }

            if ($value === null || is_bool($value) || is_int($value)) {
                continue;
            }

            if (! is_string($value) || preg_match(self::ALLOWED_META_VALUE, $value) !== 1) {
                // Pačios reikšmės klaidoje nerodome: ji gali būti būtent tai, ko žurnale negali būti.
                throw new InvalidArgumentException('action_log meta value is not an id or a parameter: '.$key);
            }
        }
    }
}
