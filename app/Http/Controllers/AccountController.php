<?php

namespace App\Http\Controllers;

use App\Http\CurrentDevice;
use App\Models\Account;
use App\Services\AlbumPublisher;
use App\Support\AccountEmail;
use App\Support\Locales;
use App\Support\PlainText;
use App\Support\PublicLink;
use App\Support\Referral;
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

        // Tos pačios patikros kaip administratoriaus el. pašto keitimui (W5a): AccountEmail.
        $email = AccountEmail::validate($request->input('email'));

        // Atominis įrašas: du vienalaikiai pateikimai negali vienas kito perrašyti, o to paties pašto kitai paskyrai
        // neleidžia unikalus indeksas (tikrinimas aukščiau tik gražesniam pranešimui).
        try {
            $saved = Account::query()->whereKey($account->id)->whereNull('email')->update(['email' => $email]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => __('ftdsk.email.taken')]);
        }

        abort_if($saved === 0, 409);

        $publisher->publishFinished($account);

        return redirect()->route('app.albums');
    }

    /** Fotografo duomenys, kuriuos svečiai mato galerijos pabaigoje (D-121) ir fotografo puslapyje, bei paskyros kalba. */
    public function profile(Request $request): View
    {
        $account = CurrentDevice::of($request)->account;

        return view('app.profile', [
            'account' => $account,
            'locale' => Locales::ofAccount($account) ?? Locales::default(),
            'hasInvoices' => $account->invoices()->exists(),
            'referralUrl' => Referral::code($account->slug) === null ? null : Referral::link((string) $account->slug),
        ]);
    }

    /**
     * Visi laukeliai neprivalomi, tuščias – NULL. Keičiama tik prisijungusio įrenginio paskyra. Nuorodas tikrina
     * PublicLink – ta pati taisyklė, pagal kurią jos rodomos svečiams. Kalba – tik iš Locales sąrašo; neatsiųsta
     * (senas atidarytas puslapis) nekeičiama. Kabinetas nauja kalba atsidaro jau po šio nukreipimo.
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
            ...$request->only('locale'),
        ];

        $validated = Validator::make($input, [
            'display_name' => ['nullable', 'string', 'max:'.$nameMax, 'regex:'.PlainText::PATTERN],
            'website_url' => ['nullable', self::passing(PublicLink::address(...), __('ftdsk.profile.website_invalid'))],
            'instagram' => ['nullable', self::passing(PublicLink::instagramName(...), __('ftdsk.profile.instagram_invalid'))],
            'booking_url' => ['nullable', self::passing(PublicLink::address(...), __('ftdsk.profile.booking_invalid'))],
            'locale' => ['sometimes', 'required', 'string', Rule::in(Locales::all())],
        ], ['display_name.*' => $name, 'locale.*' => __('ftdsk.profile.locale_invalid')])->validate();

        CurrentDevice::of($request)->account->forceFill($validated)->save();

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
