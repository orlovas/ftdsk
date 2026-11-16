<?php

namespace App\Console\Commands;

use App\Enums\PhotoStatus;
use App\Models\Photo;
use App\Services\PhotoTransitions;
use App\Storage\OriginalStoreUnavailable;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Šlavėjas (D-027): saugykla apie įkeltą objektą nepraneša, todėl nuotraukas,
 * kurių naršyklė nepatvirtino, o nuoroda jau nebegalioja, patikriname patys.
 */
class SweepUploads extends Command
{
    protected $signature = 'ftdsk:sweep-uploads';

    protected $description = 'Patikrina nuotraukas, kurių įkėlimas liko nepatvirtintas';

    public function handle(PhotoTransitions $transitions): int
    {
        $counts = ['processing' => 0, 'failed' => 0, 'unavailable' => 0];

        Photo::query()
            ->where('status', PhotoStatus::Uploading)
            ->whereNull('deleted_at')
            ->where('upload_expires_at', '<=', Carbon::now())
            ->chunkById(200, function ($photos) use ($transitions, &$counts): void {
                foreach ($photos as $photo) {
                    try {
                        $status = $transitions->verifyUpload($photo)->status;
                    } catch (OriginalStoreUnavailable $e) {
                        // Viena nepasiekiama nuotrauka neturi sustabdyti kitų; ji liks kitam kartui.
                        report($e);
                        $counts['unavailable']++;

                        continue;
                    }

                    if ($status === PhotoStatus::Processing || $status === PhotoStatus::Failed) {
                        $counts[$status->value]++;
                    }
                }
            });

        $this->line(sprintf(
            'processing: %d, failed: %d, unavailable: %d',
            $counts['processing'],
            $counts['failed'],
            $counts['unavailable'],
        ));

        return $counts['unavailable'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
