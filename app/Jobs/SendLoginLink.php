<?php

namespace App\Jobs;

use App\Services\LoginLinkIssuer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Prisijungimo arba registracijos patvirtinimo laiškas (D-073, G2). Eilėje – tik adresas: paskyra ieškoma ir žetonas kuriamas jau užduotyje.
 * Todėl forma abiem atvejais daro tą patį (viena eilutė eilėje), o atviras žetonas nepatenka į jobs ir failed_jobs.
 */
final class SendLoginLink implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public readonly string $email)
    {
        $this->onQueue((string) config('ftdsk.login.mail_queue'));
    }

    public function handle(LoginLinkIssuer $issuer): void
    {
        $issuer->send($this->email);
    }
}
