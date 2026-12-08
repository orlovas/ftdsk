<?php

namespace App\Jobs;

use App\Services\EmailChangeIssuer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * El. pašto keitimo laiškas (W5a, D-208). Eilėje – paskyros id ir naujas adresas, be žetono (kaip SendLoginLink).
 */
final class SendEmailChangeLink implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(
        public readonly string $accountId,
        public readonly string $newEmail,
    ) {
        $this->onQueue((string) config('ftdsk.login.mail_queue'));
    }

    public function handle(EmailChangeIssuer $issuer): void
    {
        $issuer->send($this->accountId, $this->newEmail);
    }
}
