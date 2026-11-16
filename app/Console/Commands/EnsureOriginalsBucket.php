<?php

namespace App\Console\Commands;

use App\Storage\S3OriginalStore;
use Illuminate\Console\Command;

/**
 * Vietinei aplinkai: sukuria originalų kibirą RustFS konteineryje.
 * Tikrą kibirą OVH sukuria ir CORS jam nustato žmogus, todėl ne vietinėje aplinkoje komanda atsisako dirbti.
 */
class EnsureOriginalsBucket extends Command
{
    protected $signature = 'ftdsk:originals-bucket';

    protected $description = 'Sukuria originalų kibirą vietinėje saugykloje, jei jo dar nėra';

    public function handle(S3OriginalStore $store): int
    {
        if (! app()->environment('local', 'testing')) {
            $this->error('Ši komanda skirta tik vietinei aplinkai.');

            return self::FAILURE;
        }

        $store->ensureBucketExists();

        $this->line((string) config('ftdsk.originals.bucket'));

        return self::SUCCESS;
    }
}
