<?php

namespace App\Services;

use App\Mail\LoginLink;
use App\Models\Account;
use App\Models\LoginToken;
use App\Support\SecretToken;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

/**
 * Prisijungimo nuorodos išdavimas (D-073). Kviečiantysis atsako vienodai, ar paskyra su tokiu adresu yra, ar ne.
 */
final class LoginLinkIssuer
{
    public function send(string $email): void
    {
        $account = Account::query()->where('email', $email)->first();

        if ($account === null) {
            return;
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

        Mail::to($account->email)->queue(
            (new LoginLink($url, $minutes))->onQueue((string) config('ftdsk.login.mail_queue')),
        );
    }
}
