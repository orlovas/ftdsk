<?php

namespace App\Services;

use App\Enums\ActorType;
use App\Enums\LoggedAction;
use App\Jobs\SendEmailChangedNotice;
use App\Models\Account;
use App\Models\DeviceSession;
use App\Models\EmailChangeRequest;
use App\Models\LoginToken;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * El. pašto keitimo pritaikymas paspaudus nuorodą (W5b, D-208). Viena transakcija: pirma paskyros eilutė, paskui prašymo
 * (ta pati tvarka kaip LoginLinkActivator, kad lygiagretūs veiksmai su ta pačia paskyra eitų vienas po kito). Tada:
 * el. paštas → visi įrenginiai atjungiami (revoked_at) → nepanaudotos prisijungimo nuorodos ir kiti keitimo prašymai
 * užgesinami → žurnalas → pranešimas senam adresui (be nuorodų, tik po COMMIT).
 *
 * Jei naujas adresas jau priklauso kitai paskyrai – atsisakoma, nesakant kieno, o prašymas užgesinamas.
 */
final class EmailChangeApplier
{
    public const CHANGED = 'changed';

    public const NOT_FOUND = 'not_found';

    public const EXPIRED = 'expired';

    public const TAKEN = 'taken';

    public function __construct(
        private readonly ActionLog $log,
        private readonly ApiTokens $apiTokens,
    ) {}

    /**
     * @return self::CHANGED|self::NOT_FOUND|self::EXPIRED|self::TAKEN
     */
    public function apply(string $token, Request $request): string
    {
        $found = EmailChangeRequest::findByToken($token);

        if ($found === null) {
            return self::NOT_FOUND;
        }

        try {
            return DB::transaction(fn (): string => $this->applyLocked($found, $request));
        } catch (UniqueConstraintViolationException) {
            // Kita paskyra tą patį adresą įrašė tarp patikros ir įrašymo: transakcija atšaukta, prašymas lieka, bet
            // kitas bandymas atsimuš į patikrą ir jį užgesins.
            return self::TAKEN;
        }
    }

    /**
     * @return self::CHANGED|self::EXPIRED|self::TAKEN
     */
    private function applyLocked(EmailChangeRequest $found, Request $request): string
    {
        $account = Account::query()->lockForUpdate()->findOrFail($found->account_id);
        $change = EmailChangeRequest::query()->lockForUpdate()->findOrFail($found->id);
        $now = Carbon::now();

        if (! $change->usable()) {
            return self::EXPIRED;
        }

        if (Account::query()->where('email', $change->new_email)->whereKeyNot($account->id)->exists()) {
            EmailChangeRequest::query()->whereKey($change->id)->update(['expires_at' => $now]);

            return self::TAKEN;
        }

        $oldEmail = $account->email;

        Account::query()->whereKey($account->id)->update(['email' => $change->new_email]);
        EmailChangeRequest::query()->whereKey($change->id)->update(['used_at' => $now]);
        EmailChangeRequest::query()
            ->where('account_id', $account->id)
            ->whereKeyNot($change->id)
            ->whereNull('used_at')
            ->where('expires_at', '>', $now)
            ->update(['expires_at' => $now]);
        DeviceSession::query()->where('account_id', $account->id)->whereNull('revoked_at')->update(['revoked_at' => $now]);
        $this->apiTokens->revokeAll($account);
        LoginToken::query()->where('account_id', $account->id)->whereNull('used_at')->update(['used_at' => $now]);

        $this->log->record(ActorType::System, null, LoggedAction::EmailChanged, $account, [], $request);

        if ($oldEmail !== null && $oldEmail !== $change->new_email) {
            SendEmailChangedNotice::dispatch($oldEmail, $account->preferredLocale())->afterCommit();
        }

        return self::CHANGED;
    }
}
