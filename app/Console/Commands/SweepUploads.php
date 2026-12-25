<?php

namespace App\Console\Commands;

use App\Enums\PhotoStatus;
use App\Jobs\VerifyRawFile;
use App\Models\Photo;
use App\Models\RawFile;
use App\Services\PhotoTransitions;
use App\Services\RawTransitions;
use App\Storage\OriginalStoreUnavailable;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Šlavėjas (D-027): saugykla apie įkeltą objektą nepraneša, todėl nuotraukas,
 * kurių naršyklė nepatvirtino, o nuoroda jau nebegalioja, patikriname patys.
 */
class SweepUploads extends Command
{
    protected $signature = 'ftdsk:sweep-uploads';

    protected $description = 'Patikrina nuotraukas, kurių įkėlimas liko nepatvirtintas';

    public function handle(PhotoTransitions $transitions, RawTransitions $rawTransitions): int
    {
        $counts = ['processing' => 0, 'failed' => 0, 'unavailable' => 0];
        // Tikrinama tik po klaidos: didelis, bet judantis sąrašas suvaikščiojamas visas.
        $giveUpAt = Carbon::now()->addMinutes((int) config('ftdsk.upload.sweep_gives_up_minutes'));

        Photo::query()
            ->where('status', PhotoStatus::Uploading)
            ->whereNull('deleted_at')
            ->where('upload_expires_at', '<=', Carbon::now())
            // Užblokuotoje galerijoje (D-416) nepatvirtintų įkėlimų nepriimame: jie lieka iki blokavimo panaikinimo.
            ->whereHas('album', fn (Builder $album) => $album->whereNull('blocked_at'))
            ->chunkById(200, function ($photos) use ($transitions, $giveUpAt, &$counts): bool {
                foreach ($photos as $photo) {
                    try {
                        $status = $transitions->verifyUpload($photo)->status;
                    } catch (OriginalStoreUnavailable $e) {
                        // Viena nepasiekiama nuotrauka neturi sustabdyti kitų; ji liks kitam kartui.
                        report($e);
                        $counts['unavailable']++;

                        if ($this->storeIsSilent()) {
                            return false;
                        }

                        continue;
                    }

                    $this->silent = 0;

                    if ($status === PhotoStatus::Processing || $status === PhotoStatus::Failed) {
                        $counts[$status->value]++;
                    }
                }

                return true;
            });

        $this->line(sprintf(
            'processing: %d, failed: %d, unavailable: %d',
            $counts['processing'],
            $counts['failed'],
            $counts['unavailable'],
        ));

        $rawUnavailable = $this->sweepRaw($rawTransitions);

        return $counts['unavailable'] + $rawUnavailable === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * RAW (D-352): nepatvirtinti įkėlimai – patvirtinami arba po ilgesnio laiko atsisakomi; dingę tikrinimai statomi iš naujo.
     *
     * @return int kiek nepavyko patikrinti dėl saugyklos
     */
    private function sweepRaw(RawTransitions $transitions): int
    {
        $unavailable = 0;
        $giveUpBefore = Carbon::now()->subHours((int) config('ftdsk.raw.abandon_after_hours'));

        $uploading = RawFile::query()
            ->whereNull('uploaded_at')
            ->whereNull('deleted_at')
            ->where('upload_expires_at', '<=', Carbon::now())
            ->whereHas('album', fn (Builder $album) => $album->whereNull('blocked_at'));

        // Nuotraukoms saugykla jau neatsakė: RAW jos nebeklausiama.
        if ($this->silent < (int) config('ftdsk.upload.sweep_gives_up_after')) {
            $uploading->chunkById(200, function ($files) use ($transitions, $giveUpBefore, &$unavailable): bool {
                foreach ($files as $raw) {
                    try {
                        $raw = $transitions->confirmUpload($raw);
                        $this->silent = 0;

                        if ($raw->uploaded_at === null && $raw->upload_expires_at->lessThan($giveUpBefore)) {
                            $transitions->abandon($raw, $giveUpBefore);
                        }
                    } catch (OriginalStoreUnavailable $e) {
                        report($e);
                        $unavailable++;

                        if ($this->storeIsSilent()) {
                            return false;
                        }
                    }
                }

                return true;
            });
        }

        // Valandą duodama eilei pačiai: tūkstančiai ką tik įkeltų failų tikrinami ne iš karto.
        foreach (RawFile::query()->whereNotNull('uploaded_at')->whereNull('deleted_at')->whereNull('sha256')
            ->where('uploaded_at', '<=', Carbon::now()->subHour())->select('id')->lazyById(500) as $raw) {
            VerifyRawFile::dispatch($raw->id);
        }

        return $unavailable;
    }

    private function storeIsSilent(): bool
    {
        return ++$this->silent >= (int) config('ftdsk.upload.sweep_gives_up_after');
    }
}
