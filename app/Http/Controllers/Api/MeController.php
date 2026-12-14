<?php

namespace App\Http\Controllers\Api;

use App\Enums\Plan;
use App\Http\Controllers\Controller;
use App\Http\CurrentApiToken;
use App\Support\Limits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Ką įskiepis turi žinoti paleidžiamas: paskyra, ar galima kelti, failo riba, įskiepio versijos (L11).
 */
class MeController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $account = CurrentApiToken::of($request)->account;

        return response()->json([
            'account' => ['email' => $account->email, 'name' => $account->display_name],
            'plus_active' => $account->effectivePlan() === Plan::Plus,
            'file_limit_bytes' => Limits::for($account)->maxFileBytes(),
            'plugin' => config('ftdsk.plugin'),
        ]);
    }
}
