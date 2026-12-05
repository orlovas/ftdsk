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
 * (tikrina tests/Architecture/ActionLogTest), o metodai sukurtos eilutės negrąžina – kvietėjas neturi ko keisti.
 *
 * meta – tik id ir parametrai (WP-10): leidžiami tik META_KEYS raktai, reikšmė – sveikasis skaičius, taip/ne, ULID
 * arba trumpas kodas mažosiomis raidėmis (rolė, planas). Kitaip – klaida: tai programuotojo klaida, ji turi kristi
 * teste, o ne patekti į žurnalą. Naujas raktas pridedamas čia, ir šis failas yra rizikos zonoje.
 */
final class ActionLog
{
    /**
     * @var list<string>
     */
    private const META_KEYS = ['role', 'locked'];

    private const META_CODE = '/^[a-z0-9_]{1,32}$/';

    private const META_ULID = '/^[0-9A-HJKMNP-TV-Z]{26}$/';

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
    }

    /**
     * @param  array<array-key, mixed>  $meta
     */
    private function assertSafeMeta(array $meta): void
    {
        foreach ($meta as $key => $value) {
            if (! in_array($key, self::META_KEYS, true)) {
                throw new InvalidArgumentException('action_log meta key is not allowed: '.$key);
            }

            $safe = is_int($value) || is_bool($value) || $value === null
                || (is_string($value) && (preg_match(self::META_CODE, $value) === 1 || preg_match(self::META_ULID, $value) === 1));

            if (! $safe) {
                // Pačios reikšmės klaidoje nerodome: ji gali būti būtent tai, ko žurnale negali būti.
                throw new InvalidArgumentException('action_log meta value is not an id or a parameter: '.$key);
            }
        }
    }
}
