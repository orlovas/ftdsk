<?php

namespace App\Alerts;

use App\Models\Photo;
use App\Services\ArchiveProblems;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Antros kopijos perspėjimai operatoriui (D-036, D-172; 6c).
 *
 * Du skirtingi perspėjimai: (stale) „Paruošta“ nuotrauka be archived_at ilgiau nei stale_after_minutes, ir (mismatch)
 * kopijos ar originalo SHA-256 nesutampa su duomenų baze. Antras reiškia sugadintus duomenis ir reikalauja žmogaus, pirmas
 * dažniausiai tik sutrikimo: todėl jų žinutės ir būsenos atskiros.
 *
 * Epizodas: kol sąlyga laikosi, siunčiama viena žinutė, primenama ne dažniau kaip kas reminder_every_minutes, o kai
 * sąlyga išnyksta – viena žinutė apie atsistatymą. Būsena – talpykloje (D-171, be naujų stulpelių). Kai žinutės išsiųsti
 * nepavyksta, būsena nerašoma ir kitas tikrinimas bando vėl. Po talpyklos nuvalymo epizodas gali sukelti vieną papildomą
 * žinutę; to sąmoningai nesaugome duomenų bazėje.
 *
 * Be archive.copy.enabled nieko netikrinama ir nesiunčiama: be kopijavimo „nėra kopijos“ yra amžina tiesa, o vietinis
 * .env gali rodyti į tikrus tiekėjus. Žinutėse yra tik skaičiai, nuotraukų id ir klaidų klasės, jokių fotografų duomenų.
 */
final class SecondCopyMonitor
{
    /**
     * Kada nuotrauka tapo „Paruošta“. Šio laiko stulpelio nėra (D-171): markReady viena transakcija sukuria peržiūras
     * ir pakeičia būseną, o peržiūros kuriamos vieną kartą, todėl ankstyviausia peržiūra – tikras laikas. Be peržiūrų
     * (nuotrauka be jų) imamas updated_at: jis pakeičiamas „Paruošta“ įrašymu, o archived_at jo neliečia.
     */
    private const READY_SINCE = 'coalesce((select min(previews.created_at) from previews where previews.photo_id = photos.id), photos.updated_at)';

    private const LOCK = 'second-copy-check';

    /**
     * Kanalas imamas tik siunčiant: blogai sukonfigūruotas kanalas (pvz., Telegram be žetono) neturi sustabdyti komandų,
     * kurioms jis nereikalingas, pirmiausia kopijavimo (ArchiveOriginals).
     */
    public function __construct(
        private readonly Container $container,
        private readonly ArchiveProblems $problems,
    ) {}

    /**
     * Laukiančios kopijos nuotraukos (Photo::scopeAwaitingSecondCopy: tas pats apibrėžimas, iš kurio albumas gauna „Dvi kopijos“),
     * pasirinktinai tik vieno albumo.
     *
     * @return Builder<Photo>
     */
    public function waiting(?string $albumId = null): Builder
    {
        return Photo::query()
            ->awaitingSecondCopy()
            ->when($albumId !== null && $albumId !== '', fn ($query) => $query->where('album_id', $albumId));
    }

    /**
     * Seniausia laukiančios nuotraukos „paruošta nuo“ (žr. READY_SINCE); tą patį rodo ir ftdsk:archive-originals.
     *
     * @param  Builder<Photo>  $waiting
     */
    public function oldestReadySince(Builder $waiting): ?CarbonImmutable
    {
        $oldest = (clone $waiting)->selectRaw('min('.self::READY_SINCE.') as oldest')->value('oldest');

        return is_string($oldest) ? CarbonImmutable::parse($oldest) : null;
    }

    /**
     * Tik skaito: nieko neįrašo ir nieko nesiunčia (jį kviečia ir komanda su --dry-run bei --album).
     */
    public function snapshot(?string $albumId = null): SecondCopySnapshot
    {
        $minutes = (int) config('ftdsk.alerts.second_copy.stale_after_minutes');
        $cutoff = now()->subMinutes($minutes)->toDateTimeString();

        $waiting = $this->waiting($albumId);
        $mismatches = $this->openMismatches($albumId);

        return new SecondCopySnapshot(
            pending: (clone $waiting)->count(),
            // Nuotraukos su neatitikimu pranešamos kitu perspėjimu (D-172): čia jų nebekartojame.
            stale: (clone $waiting)
                ->whereRaw(self::READY_SINCE.' < ?', [$cutoff])
                ->when($mismatches !== [], fn ($query) => $query->whereNotIn('id', array_keys($mismatches)))
                ->count(),
            oldestReadySince: $this->oldestReadySince($waiting),
            mismatches: $mismatches,
            storeUnreachable: $this->problems->breakerOpen(),
            staleAfterMinutes: $minutes,
        );
    }

    /**
     * Patikrina ir, jei reikia, išsiunčia. Grąžina, ką padarė kiekvienas perspėjimas: disabled, busy, quiet (sąlygos nėra),
     * open (epizodas jau pranešta), sent, reminded, recovered arba failed (žinutės išsiųsti nepavyko).
     *
     * @return array{stale: string, mismatch: string}
     */
    public function check(): array
    {
        if (! (bool) config('ftdsk.archive.copy.enabled')) {
            return ['stale' => 'disabled', 'mismatch' => 'disabled'];
        }

        $lock = Cache::lock(self::LOCK, (int) config('ftdsk.alerts.second_copy.check_lock_seconds'));

        if (! $lock->get()) {
            return ['stale' => 'busy', 'mismatch' => 'busy'];
        }

        try {
            $this->forgetSettledMismatches();
            $snapshot = $this->snapshot();

            return [
                'stale' => $this->episode('stale', $snapshot->stale > 0, fn (string $prefix): string => $this->staleMessage($snapshot, $prefix), 'ftdsk OK: no ready photo has been waiting for its second copy longer than '.$this->hours($snapshot->staleAfterMinutes).'.'),
                'mismatch' => $this->episode('mismatch', $snapshot->mismatches !== [], fn (string $prefix): string => $this->mismatchMessage($snapshot, $prefix), 'ftdsk OK: no copy checksum mismatches left.'),
            ];
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  callable(string): string  $alert  žinutė pagal priešdėlį (tuščias pirmą kartą, primenant – „REMINDER ...“)
     */
    private function episode(string $kind, bool $active, callable $alert, string $recovery): string
    {
        $key = 'alerts:second-copy:'.$kind;
        $state = Cache::get($key);
        $state = is_array($state) ? $state : null;

        if (! $active) {
            if ($state === null) {
                return 'quiet';
            }

            return $this->deliver($kind, $recovery, fn () => Cache::forget($key)) ?? 'recovered';
        }

        if ($state === null) {
            $now = now()->toIso8601String();

            return $this->deliver($kind, $alert(''), fn () => Cache::forever($key, ['since' => $now, 'last_sent' => $now])) ?? 'sent';
        }

        $since = CarbonImmutable::parse((string) ($state['since'] ?? now()->toIso8601String()));
        $last = CarbonImmutable::parse((string) ($state['last_sent'] ?? $since->toIso8601String()));

        if ($last->addMinutes((int) config('ftdsk.alerts.second_copy.reminder_every_minutes'))->isFuture()) {
            return 'open';
        }

        return $this->deliver($kind, $alert('REMINDER (open since '.$this->time($since).'): '), fn () => Cache::forever($key, ['since' => $since->toIso8601String(), 'last_sent' => now()->toIso8601String()])) ?? 'reminded';
    }

    /**
     * Siunčia, o tik pavykus įrašo būseną. Grąžina „failed“ arba null, kai pavyko.
     *
     * @param  callable(): mixed  $remember
     */
    private function deliver(string $kind, string $message, callable $remember): ?string
    {
        try {
            $this->channel()->send($message);
        } catch (AlertChannelUnavailable|InvalidArgumentException $exception) {
            // InvalidArgumentException – kanalas sukonfigūruotas neteisingai (nėra žetono, nežinomas draiveris). Tai
            // neturi nutraukti kito perspėjimo tikrinimo; komanda baigiasi klaida, o žurnale pasakyta kodėl.
            Log::error('Alert not delivered, will try again at the next check.', ['kind' => $kind, 'error' => $exception->getMessage()]);

            return 'failed';
        }

        $remember();

        return null;
    }

    /**
     * Atskiras metodas be „throws“ žymos: neteisingai sukonfigūruotas kanalas meta InvalidArgumentException
     * (AppServiceProvider, TelegramAlertChannel), o Container::make jos nedeklaruoja.
     */
    private function channel(): AlertChannel
    {
        return $this->container->make(AlertChannel::class);
    }

    /**
     * Neatitikimų sąrašas be nuotraukų, kurios nebelaukia kopijos (kopija jau padaryta, nuotrauka ištrinta).
     * Tik skaito; pasirinktinai tik vieno albumo.
     *
     * @return array<string, array{reason: string, at: string}>
     */
    private function openMismatches(?string $albumId): array
    {
        $index = $this->problems->mismatches();

        if ($index === []) {
            return [];
        }

        $still = $this->waiting($albumId)->whereIn('id', array_keys($index))->pluck('id')->all();

        return array_intersect_key($index, array_flip($still));
    }

    /**
     * Iš sąrašo išima nuotraukas, kurios nebelaukia kopijos. Šiuo metu tai vienintelė vieta, kuri sąrašą valo, ir ji
     * kviečiama tik iš check() po užraktu.
     */
    private function forgetSettledMismatches(): void
    {
        $index = $this->problems->mismatches();

        if ($index === []) {
            return;
        }

        $still = $this->waiting()->whereIn('id', array_keys($index))->pluck('id')->all();
        $this->problems->forgetMismatches(array_values(array_diff(array_keys($index), $still)));
    }

    private function staleMessage(SecondCopySnapshot $snapshot, string $prefix): string
    {
        return $prefix.'ftdsk ALERT: second copy missing'."\n"
            .$snapshot->stale.' ready photo(s) have had no second copy for more than '.$this->hours($snapshot->staleAfterMinutes)
            .($snapshot->oldestReadySince !== null ? ' (the oldest waiting photo has been ready since '.$this->time($snapshot->oldestReadySince).')' : '').".\n"
            .'Waiting in total: '.$snapshot->pending.($snapshot->mismatches !== [] ? ' (photos with a checksum mismatch are reported separately).' : '.')."\n"
            .'Archive store: '.($snapshot->storeUnreachable ? 'did not answer recently.' : 'no recent connection failure recorded.')."\n"
            .'Check: php artisan ftdsk:check-second-copy';
    }

    private function mismatchMessage(SecondCopySnapshot $snapshot, string $prefix): string
    {
        $limit = max(1, (int) config('ftdsk.alerts.second_copy.list_limit'));
        $lines = [];

        foreach (array_slice($snapshot->mismatches, 0, $limit, true) as $photoId => $problem) {
            $lines[] = $photoId.' ('.class_basename($problem['reason']).', '.$problem['at'].')';
        }

        $more = count($snapshot->mismatches) - count($lines);

        return $prefix.'ftdsk ALERT: checksum mismatch'."\n"
            .count($snapshot->mismatches).' photo(s) whose original or copy does not match the SHA-256 in the database; archived_at was NOT set.'."\n"
            .implode("\n", $lines).($more > 0 ? "\n+ ".$more.' more' : '')."\n"
            .'Retried automatically after the pause; a repeated mismatch needs a person.';
    }

    private function hours(int $minutes): string
    {
        return $minutes % 60 === 0 ? ($minutes / 60).' h' : $minutes.' min';
    }

    private function time(CarbonImmutable $time): string
    {
        return $time->format('Y-m-d H:i T');
    }
}
