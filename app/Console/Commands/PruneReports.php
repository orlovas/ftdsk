<?php

namespace App\Console\Commands;

use App\Models\ContentReport;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Pranešimai apie turinį saugomi reports.keep_years nuo sprendimo, o be sprendimo – nuo gavimo (D-304, 10-LEGAL-PACKAGE 8).
 * Senesnės eilutės ištrinamos iš duomenų bazės: tai ne nuotraukos ir ne saugykla (2 invariantas jų neliečia), o pranešėjo
 * asmens duomenys, kurių laikyti ilgiau nėra pagrindo. Paleidžia tvarkaraštis kasdien.
 */
class PruneReports extends Command
{
    protected $signature = 'ftdsk:prune-reports {--dry-run : tik suskaičiuoti}';

    protected $description = 'Ištrina pranešimus apie turinį, senesnius nei reports.keep_years';

    public function handle(): int
    {
        $before = Carbon::now()->subYears((int) config('ftdsk.reports.keep_years'));

        $old = ContentReport::query()->where(function ($query) use ($before): void {
            $query->where('decided_at', '<', $before)
                ->orWhere(fn ($undecided) => $undecided->whereNull('decided_at')->where('created_at', '<', $before));
        });

        if ($this->option('dry-run')) {
            $this->line('would delete '.$old->count().' report(s)');

            return self::SUCCESS;
        }

        $this->line('deleted '.$old->delete().' report(s)');

        return self::SUCCESS;
    }
}
