<?php

namespace App\Jobs;

use App\Models\Photo;
use App\Services\PhotoProcessor;
use App\Services\PhotoTransitions;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * Vienos nuotraukos apdorojimas (D-029). Bandymų skaičius, pauzė ir eilė – config/ftdsk.php.
 * Nepavykus visiems bandymams nuotrauka tampa „failed“; kitų albumo nuotraukų tai neliečia.
 */
class ProcessPhoto implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries;

    public int $timeout;

    public bool $failOnTimeout = true;

    public function __construct(public readonly string $photoId)
    {
        $this->tries = (int) config('ftdsk.processing.tries');
        $this->timeout = (int) config('ftdsk.processing.timeout_seconds');
        $this->onQueue((string) config('ftdsk.processing.queue'));
    }

    public function backoff(): int
    {
        return (int) config('ftdsk.processing.retry_after_seconds');
    }

    public function handle(PhotoProcessor $processor): void
    {
        $photo = Photo::query()->find($this->photoId);

        if ($photo === null) {
            return;
        }

        $processor->process($photo);
    }

    public function failed(Throwable $exception): void
    {
        $photo = Photo::query()->find($this->photoId);

        if ($photo === null) {
            return;
        }

        app(PhotoTransitions::class)->failProcessing($photo, $exception::class.': '.$exception->getMessage());
    }
}
