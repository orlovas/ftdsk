<?php

namespace App\Services;

use App\Enums\ActorType;
use App\Enums\AdminRole;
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
            // Ši nesėkmė užrakino el. paštą (D-202).
            'locked' => is_bool($value),
            default => false,
        };
    }
}
