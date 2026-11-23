<?php

namespace App\Http\Controllers;

use App\Http\CurrentDevice;
use App\Services\AlbumPublisher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AccountController extends Controller
{
    /**
     * Pirmas el. pašto nurodymas (D-073): be jo galerijos neskelbiamos. Laiškas dar nesiunčiamas (PR 4d).
     * Jau nurodyto pašto keitimas – ne šio PR: vėliau jis taps prisijungimo adresu.
     */
    public function email(Request $request, AlbumPublisher $publisher): RedirectResponse
    {
        $account = CurrentDevice::of($request)->account;

        abort_if($account->email !== null, 409);

        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);

        $validated = $request->validate(
            ['email' => ['required', 'email:rfc', 'max:255', Rule::unique('accounts', 'email')]],
            [
                'email.required' => __('ftdsk.email.invalid'),
                'email.email' => __('ftdsk.email.invalid'),
                'email.max' => __('ftdsk.email.invalid'),
                'email.unique' => __('ftdsk.email.taken'),
            ],
        );

        $account->email = $validated['email'];
        $account->save();

        $publisher->publishFinished($account);

        return redirect()->route('app.albums');
    }
}
