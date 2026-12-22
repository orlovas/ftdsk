<?php

namespace App\Console\Commands;

use App\Enums\LoggedAction;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\DeviceSession;
use App\Services\ActionLog;
use App\Services\ApiTokens;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Atšaukia pasirinktos paskyros arba visų paskyrų aktyvias įrenginių sesijas ir Lightroom API tokenus
 * ir įrašo veiksmą į action_log (CLI). Prieš atšaukiant įspėja apie paskyras be el. pašto.
 */
class RevokeSessions extends Command
{
    protected $signature = 'ftdsk:revoke-sessions
        {account? : paskyros ID, el. paštas arba adreso dalis (slug)}
        {--all : atšaukti visų paskyrų įrenginių sesijas ir API tokenus}';

    protected $description = 'Atšaukia paskyros arba visų paskyrų įrenginių sesijas ir API tokenus';

    public function handle(ActionLog $log, ApiTokens $apiTokens): int
    {
        $rawAccount = $this->argument('account');
        $identifier = is_string($rawAccount) ? trim($rawAccount) : '';
        $all = (bool) $this->option('all');

        if ($identifier === '' && ! $all) {
            $this->error('specify an account (id, email, or slug) or pass --all');

            return self::FAILURE;
        }

        if ($identifier !== '' && $all) {
            $this->error('cannot specify both an account and --all');

            return self::FAILURE;
        }

        if ($all) {
            return $this->revokeAll($log, $apiTokens);
        }

        return $this->revokeOne($identifier, $log, $apiTokens);
    }

    private function revokeAll(ActionLog $log, ApiTokens $apiTokens): int
    {
        $withoutEmail = Account::query()
            ->select(['id', 'slug'])
            ->where(function (Builder $query): void {
                $query->whereNull('email')->orWhereRaw("TRIM(email) = ''");
            })
            ->where(function (Builder $query): void {
                $query->whereHas('deviceSessions', fn (Builder $sessions) => $sessions->whereNull('revoked_at'))
                    ->orWhereHas('apiTokens', fn (Builder $tokens) => $tokens->whereNull('revoked_at'));
            })
            ->orderBy('id')
            ->get();

        if ($withoutEmail->isNotEmpty()) {
            $list = $withoutEmail
                ->map(fn (Account $account): string => filled($account->slug)
                    ? $account->id.' ('.$account->slug.')'
                    : $account->id)
                ->implode(', ');

            $this->warn("{$withoutEmail->count()} account(s) have no email and will not be able to sign back in on their own: {$list}");
        }

        $activeDevices = DeviceSession::query()->whereNull('revoked_at')->count();
        $activeTokens = ApiToken::query()->whereNull('revoked_at')->count();

        if (! $this->confirm("Revoke {$activeDevices} active device session(s) and {$activeTokens} active API token(s) for all accounts?", false)) {
            $this->line('aborted, nothing revoked');

            return self::FAILURE;
        }

        /** @var array{int, int} $counts */
        $counts = DB::transaction(function () use ($log, $apiTokens): array {
            // Užrakiname visas paskyras id tvarka, kad lygiagretus ApiTokens::issue() ar aktyvavimas neįrašytų naujos sesijos tarp patikros ir atšaukimo.
            $accounts = Account::query()->orderBy('id')->lockForUpdate()->get(['id']);
            $devices = 0;
            $tokens = 0;
            $now = Carbon::now();

            foreach ($accounts as $account) {
                [$accountDevices, $accountTokens] = $this->revokeAccountLocked($account, $apiTokens, $now);
                $devices += $accountDevices;
                $tokens += $accountTokens;
            }

            if ($devices > 0 || $tokens > 0) {
                $log->cli(LoggedAction::SessionsRevoked);
            }

            return [$devices, $tokens];
        });

        $this->info("revoked {$counts[0]} device session(s) and {$counts[1]} API token(s) for all accounts");

        return self::SUCCESS;
    }

    private function revokeOne(string $identifier, ActionLog $log, ApiTokens $apiTokens): int
    {
        $account = $this->findAccount($identifier);

        if ($account === null) {
            $this->error('account not found');

            return self::FAILURE;
        }

        if (blank($account->email)) {
            $this->warn("account {$account->id} has no email and will not be able to sign back in on its own");
        }

        /** @var array{int, int} $counts */
        $counts = DB::transaction(function () use ($account, $log, $apiTokens): array {
            $locked = Account::query()->lockForUpdate()->findOrFail($account->id);
            [$devices, $tokens] = $this->revokeAccountLocked($locked, $apiTokens, Carbon::now());

            if ($devices > 0 || $tokens > 0) {
                $log->cli(LoggedAction::SessionsRevoked, $locked);
            }

            return [$devices, $tokens];
        });

        $this->info("revoked {$counts[0]} device session(s) and {$counts[1]} API token(s) for account {$account->id}");

        return self::SUCCESS;
    }

    /**
     * Kviečiama tik turint paskyros eilutės užraktą (lockForUpdate).
     *
     * @return array{int, int}
     */
    private function revokeAccountLocked(Account $account, ApiTokens $apiTokens, Carbon $now): array
    {
        $devices = DeviceSession::query()
            ->where('account_id', $account->id)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => $now]);

        $tokens = $account->apiTokens()->whereNull('revoked_at')->count();

        if ($tokens > 0) {
            $apiTokens->revokeAll($account);
        }

        return [$devices, $tokens];
    }

    private function findAccount(string $identifier): ?Account
    {
        if (str_contains($identifier, '@')) {
            return Account::query()->where('email', Account::normalizeEmail($identifier))->first();
        }

        $lower = Str::lower($identifier);
        $byLowerKey = Account::query()->whereKey($lower)->first();

        if ($byLowerKey !== null) {
            return $byLowerKey;
        }

        if ($identifier !== $lower) {
            $byExactKey = Account::query()->whereKey($identifier)->first();

            if ($byExactKey !== null) {
                return $byExactKey;
            }
        }

        return Account::query()->where('slug', $lower)->first();
    }
}
