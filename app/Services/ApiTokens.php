<?php

namespace App\Services;

use App\Exceptions\ApiTokenLimitReached;
use App\Models\Account;
use App\Models\ApiToken;
use App\Support\Limits;
use App\Support\SecretToken;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * Lightroom įskiepio tokenai (L6–L8): išdavimas, patikra, atšaukimas. Tokenas galioja, kol neatšauktas, ir nėra
 * įrenginys: kabineto jis neatidaro. Pats tokenas grąžinamas tik išduodant ir niekur neįrašomas.
 */
final class ApiTokens
{
    /**
     * @return array{token: ApiToken, secret: string}
     *
     * @throws ApiTokenLimitReached
     */
    public function issue(Account $account, string $name): array
    {
        return DB::transaction(function () use ($account, $name): array {
            // Paskyros eilutė užrakinama, kad du vienalaikiai prašymai neperžengtų ribos.
            $locked = Account::query()->lockForUpdate()->findOrFail($account->id);
            $limit = Limits::for($locked)->maxApiTokens();

            if ($locked->apiTokens()->whereNull('revoked_at')->count() >= $limit) {
                throw new ApiTokenLimitReached($limit);
            }

            $secret = SecretToken::generate();
            $token = ApiToken::query()->create([
                'account_id' => $locked->id,
                'name' => $name,
                'token_hash' => SecretToken::hash($secret),
            ]);

            return ['token' => $token, 'secret' => $secret];
        });
    }

    /**
     * Galiojantis tokenas pagal tai, ką atsiuntė įskiepis, arba null. Pažymi, kada naudotas.
     */
    public function authenticate(#[SensitiveParameter] ?string $secret): ?ApiToken
    {
        if ($secret === null || $secret === '') {
            return null;
        }

        $token = ApiToken::query()->where('token_hash', SecretToken::hash($secret))->whereNull('revoked_at')->first();

        if ($token === null) {
            return null;
        }

        $threshold = Carbon::now()->subMinutes((int) config('ftdsk.api.touch_after_minutes'));

        if ($token->last_used_at === null || $token->last_used_at->lt($threshold)) {
            $token->last_used_at = Carbon::now();
            $token->save();
        }

        return $token;
    }

    /**
     * @return bool false – tokio aktyvaus tokeno šioje paskyroje nėra
     */
    public function revoke(Account $account, string $tokenId): bool
    {
        return $account->apiTokens()->whereKey($tokenId)->whereNull('revoked_at')->update(['revoked_at' => Carbon::now()]) === 1;
    }

    /** Pakeitus el. paštą: kartu su įrenginiais atjungiami ir įskiepiai. */
    public function revokeAll(Account $account): void
    {
        $account->apiTokens()->whereNull('revoked_at')->update(['revoked_at' => Carbon::now()]);
    }
}
