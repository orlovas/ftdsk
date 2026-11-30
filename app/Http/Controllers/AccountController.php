<?php

namespace App\Http\Controllers;

use App\Http\CurrentDevice;
use App\Models\Account;
use App\Services\AlbumPublisher;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    /**
     * Pirmas el. pašto nurodymas (D-073): be jo galerijos neskelbiamos. Tai ir prisijungimo adresas
     * naujame įrenginyje (LoginController). Jau nurodyto pašto keisti negalima.
     */
    public function email(Request $request, AlbumPublisher $publisher): RedirectResponse
    {
        $account = CurrentDevice::of($request)->account;

        abort_if($account->email !== null, 409);

        $request->merge(['email' => Account::normalizeEmail($request->input('email'))]);

        $validated = $request->validate(
            ['email' => ['required', 'email:rfc', 'max:255', Rule::unique('accounts', 'email')]],
            [
                'email.required' => __('ftdsk.email.invalid'),
                'email.email' => __('ftdsk.email.invalid'),
                'email.max' => __('ftdsk.email.invalid'),
                'email.unique' => __('ftdsk.email.taken'),
            ],
        );

        // Atominis įrašas: du vienalaikiai pateikimai negali vienas kito perrašyti, o to paties pašto kitai paskyrai
        // neleidžia unikalus indeksas (tikrinimas aukščiau tik gražesniam pranešimui).
        try {
            $saved = Account::query()->whereKey($account->id)->whereNull('email')->update(['email' => $validated['email']]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => __('ftdsk.email.taken')]);
        }

        abort_if($saved === 0, 409);

        $publisher->publishFinished($account);

        return redirect()->route('app.albums');
    }
}
