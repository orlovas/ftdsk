<?php

namespace App\Http\Controllers;

use App\Http\CurrentDevice;
use App\Models\Account;
use App\Services\AlbumPublisher;
use App\Support\PublicLink;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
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

    /** Fotografo duomenys, kuriuos svečiai mato galerijos pabaigoje (D-121). */
    public function profile(Request $request): View
    {
        return view('app.profile', ['account' => CurrentDevice::of($request)->account]);
    }

    /**
     * Visi laukeliai neprivalomi, tuščias – NULL. Keičiama tik prisijungusio įrenginio paskyra. Nuorodas tikrina
     * PublicLink – ta pati taisyklė, pagal kurią jos rodomos svečiams.
     */
    public function updateProfile(Request $request): RedirectResponse
    {
        $nameMax = (int) config('ftdsk.account.display_name_max_length');
        $name = __('ftdsk.profile.display_name_invalid', ['max' => $nameMax]);

        // Tvarkoma kopija, ne pati užklausa: po klaidos formoje lieka tai, ką fotografas įrašė.
        $input = [
            'display_name' => $request->input('display_name'),
            'website_url' => PublicLink::withScheme($request->input('website_url')),
            'instagram' => PublicLink::withoutAt($request->input('instagram')),
            'booking_url' => PublicLink::withScheme($request->input('booking_url')),
        ];

        $validated = Validator::make($input, [
            'display_name' => ['nullable', 'string', 'max:'.$nameMax, 'regex:/^[^\p{Cc}\p{Zl}\p{Zp}\x{202A}-\x{202E}\x{2066}-\x{2069}]+$/uD'],
            'website_url' => ['nullable', self::passing(PublicLink::address(...), __('ftdsk.profile.website_invalid'))],
            'instagram' => ['nullable', self::passing(PublicLink::instagramName(...), __('ftdsk.profile.instagram_invalid'))],
            'booking_url' => ['nullable', self::passing(PublicLink::address(...), __('ftdsk.profile.booking_invalid'))],
        ], ['display_name.*' => $name])->validate();

        CurrentDevice::of($request)->account->fill($validated)->save();

        return redirect()->route('app.profile')->with('profile_saved', true);
    }

    /**
     * Taisyklė iš PublicLink funkcijos: null reiškia, kad reikšmė netinka.
     *
     * @param  Closure(mixed): ?string  $accepted
     */
    private static function passing(Closure $accepted, string $message): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($accepted, $message): void {
            if ($accepted($value) === null) {
                $fail($message);
            }
        };
    }
}
