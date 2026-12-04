<?php

namespace App\Alerts;

use Carbon\CarbonImmutable;

/**
 * Antros kopijos būklė vienu metu: tie patys skaičiai patenka ir į perspėjimą, ir į komandos išvestį (6c).
 * „Paruošta nuo“ – žr. SecondCopyMonitor::waiting().
 */
final readonly class SecondCopySnapshot
{
    /**
     * @param  int  $pending  paruoštos, neištrintos nuotraukos be archived_at
     * @param  int  $stale  iš jų laukiančios ilgiau už alerts.second_copy.stale_after_minutes
     * @param  array<string, array{reason: string, at: string}>  $mismatches  nuotraukos id => paskutinė suma nesutampa
     * @param  bool  $storeUnreachable  antra saugykla neatsakė visai neseniai (kopijavimo jungiklis atidarytas)
     */
    public function __construct(
        public int $pending,
        public int $stale,
        public ?CarbonImmutable $oldestReadySince,
        public array $mismatches,
        public bool $storeUnreachable,
        public int $staleAfterMinutes,
    ) {}
}
