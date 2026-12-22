<?php

namespace App\Console\Commands;

use App\Alerts\AlertSender;
use App\Models\AccountExport;
use App\Services\ExportPreparer;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Laukiantys visų albumų eksportai (žr. ExportPreparer). Pagal tvarkaraštį (routes/console.php).
 */
class PrepareExports extends Command
{
    protected $signature = 'ftdsk:prepare-exports';

    protected $description = 'Paruošia laukiančius visų albumų eksportus';

    public function handle(ExportPreparer $preparer, AlertSender $alerts): int
    {
        $counts = ['ready' => 0, 'waiting' => 0, 'failed' => 0];

        foreach (AccountExport::query()->whereNull('ready_at')->with('account')->orderBy('requested_at')->get() as $export) {
            try {
                $counts[$preparer->prepare($export) ? 'ready' : 'waiting']++;
            } catch (Throwable $exception) {
                // Vieno eksporto klaida neturi sustabdyti kitų; ji įrašoma, o komanda baigiasi klaida.
                Log::error('Preparing an export failed.', ['export' => $export->id, 'exception' => $exception]);
                $counts['failed']++;
            }
        }

        $this->warnAboutStuck($alerts);
        $this->line('ready: '.$counts['ready'].', waiting: '.$counts['waiting'].', failed: '.$counts['failed']);

        return $counts['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Eksportas laukia per ilgai (nuolat krentanti ZIP dalis, nesibaigiantis įkėlimas): pats fotografas to nesužinotų, o termino
     * laukimui nėra. Ne dažniau kaip kartą per parą vienam eksportui; žinutėje – tik id (Q-091).
     */
    private function warnAboutStuck(AlertSender $alerts): void
    {
        $since = Carbon::now()->subHours((int) config('ftdsk.export.alert_after_hours'));

        foreach (AccountExport::query()->whereNull('ready_at')->where('requested_at', '<', $since)->pluck('account_id', 'id') as $id => $accountId) {
            if (Cache::add('export-stuck:'.$id, true, 86400)) {
                $alerts->send('ftdsk: export '.$id.' of account '.$accountId.' is still not ready. Check its ZIP parts.', 'Stuck export alert not delivered.', ['export' => $id]);
            }
        }
    }
}
