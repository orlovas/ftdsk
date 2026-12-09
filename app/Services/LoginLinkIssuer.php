<?php

namespace App\Services;

use App\Mail\LoginLink;
use App\Mail\VerifyEmail;
use App\Models\Account;
use App\Models\LoginToken;
use App\Support\SecretToken;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

/**
 * Prisijungimo nuorodos išdavimas (D-073), kviečiamas iš eilės (SendLoginLink). Adresui be paskyros – nieko.
 *
 * Registracijai, kuri laukia patvirtinimo (Account::awaitsVerification), laiškas kitas – „patvirtink el. paštą“, o ankstesnės
 * nepanaudotos nuorodos užgesinamos: galioja tik naujausia. Nuoroda ta pati (login.show) ir tas pats aktyvatorius.
 */
final class LoginLinkIssuer
{
    public function send(string $email): void
    {
        $account = Account::query()->where('email', $email)->first();

        if ($account === null) {
            return;
        }

        $awaiting = $account->awaitsVerification();

        if ($awaiting) {
            LoginToken::query()->where('account_id', $account->id)->whereNull('used_at')->update(['used_at' => Carbon::now()]);
        }

        $token = SecretToken::generate();
        $minutes = (int) config('ftdsk.login.link_ttl_minutes');

        LoginToken::query()->create([
            'account_id' => $account->id,
            'token_hash' => SecretToken::hash($token),
            'expires_at' => Carbon::now()->addMinutes($minutes),
        ]);

        // Adresas – iš APP_URL, ne iš užklausos Host antraštės: kitaip svetimas galėtų įrašyti savo domeną
        // į laišką ir gauti žetoną, kai savininkas paspaus nuorodą.
        $url = rtrim((string) config('app.url'), '/').route('login.show', ['token' => $token], false);

        Mail::to($account->email)->send($awaiting ? new VerifyEmail($url, $minutes) : new LoginLink($url, $minutes));
    }
}
