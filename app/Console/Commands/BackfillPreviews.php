<?php

namespace App\Console\Commands;

use App\Enums\PhotoStatus;
use App\Jobs\BackfillPreview;
use App\Models\Photo;
use Illuminate\Console\Command;

/**
 * Stato užduotis paruoštoms nuotraukoms, kurioms trūksta varianto (D-283: „web“ nuotraukoms, apdorotoms prieš jį).
 * Paleidžiama rankiniu būdu po išleidimo; galima kartoti – nuotraukos su variantu praleidžiamos, o dviguba užduotis
 * nestatoma (ShouldBeUnique). --limit – kad viena komanda neužpildytų eilės.
 */
class BackfillPreviews extends Command
{
    protected $signature = 'ftdsk:backfill-previews {variant=web : variantas iš ftdsk.processing.variants} {--limit=1000 : daugiausia tiek nuotraukų per paleidimą} {--dry-run : tik suskaičiuoti}';

    protected $description = 'Pastato trūkstamų peržiūros variantų sudarymą paruoštoms nuotraukoms';

    public function handle(): int
    {
        $variant = (string) $this->argument('variant');

        if (! array_key_exists($variant, (array) config('ftdsk.processing.variants'))) {
            $this->error('unknown variant: '.$variant);

            return self::FAILURE;
        }

        $missing = Photo::query()
            ->where('status', PhotoStatus::Ready)
            ->whereNull('deleted_at')
            ->whereDoesntHave('previews', fn ($previews) => $previews->where('variant', $variant))
            ->orderBy('id')
            ->limit(max(1, (int) $this->option('limit')))
            ->pluck('id');

        if (! $this->option('dry-run')) {
            foreach ($missing as $photoId) {
                BackfillPreview::dispatch((string) $photoId, $variant);
            }
        }

        $this->line(($this->option('dry-run') ? 'missing: ' : 'queued: ').$missing->count());

        return self::SUCCESS;
    }
}
