<?php

namespace App\Services;

use App\Mail\EmailChangeLink;
use App\Models\Account;
use App\Models\EmailChangeRequest;
use App\Support\SecretToken;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * El. pašto keitimo nuoroda (W5a, D-208), kviečiama iš eilės (SendEmailChangeLink): žetonas kuriamas tik čia, todėl jis
 * nepatenka nei į jobs, nei į failed_jobs, nei į žurnalą. Ankstesni nepanaudoti prašymai užgesinami toje pačioje
 * transakcijoje (D-208: naujas prašymas gesina ankstesnį). Laiškas – tik naujam adresui; senas adresas sužinos, kai
 * keitimas bus pritaikytas (W5b).
 */
final class EmailChangeIssuer
{
    public function send(string $accountId, string $newEmail): void
    {
        $token = SecretToken::generate();
        $hours = (int) config('ftdsk.email_change.link_ttl_hours');

        DB::transaction(function () use ($accountId, $newEmail, $token, $hours): void {
            $now = Carbon::now();

            EmailChangeRequest::query()
                ->where('account_id', $accountId)
                ->whereNull('used_at')
                ->where('expires_at', '>', $now)
                ->update(['expires_at' => $now]);

            EmailChangeRequest::query()->create([
                'account_id' => $accountId,
                'new_email' => $newEmail,
                'token_hash' => SecretToken::hash($token),
                'expires_at' => $now->copy()->addHours($hours),
            ]);
        });

        // Adresas – iš APP_URL, ne iš užklausos (kaip LoginLinkIssuer).
        $url = rtrim((string) config('app.url'), '/').route('email-change.show', ['token' => $token], false);

        // Naujas adresas dar ne paskyros, todėl kalba nurodoma atskirai.
        $locale = Account::query()->find($accountId)?->preferredLocale();

        Mail::to($newEmail)->locale($locale)->send(new EmailChangeLink($url, $hours));
    }
}
