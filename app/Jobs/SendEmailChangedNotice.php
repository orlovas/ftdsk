<?php

namespace App\Jobs;

use App\Mail\EmailChanged;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;

/**
 * Pranešimas senam adresui, kad paskyros el. paštas pakeistas (D-208). Be nuorodų ir be naujo adreso. Senas adresas
 * paskyrai nebepriklauso, todėl jos kalba perduodama kartu; null – numatytoji.
 */
final class SendEmailChangedNotice implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(
        public readonly string $oldEmail,
        public readonly ?string $locale = null,
    ) {
        $this->onQueue((string) config('ftdsk.login.mail_queue'));
    }

    public function handle(): void
    {
        // „?? null“: užduotis, pastatyta į eilę dar be šio lauko, atkuriama be konstruktoriaus, todėl laukas neinicijuotas.
        Mail::to($this->oldEmail)->locale($this->locale ?? null)->send(new EmailChanged);
    }
}
