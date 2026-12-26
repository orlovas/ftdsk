<?php

namespace App\Http\Controllers;

use App\Enums\ActorType;
use App\Enums\LoggedAction;
use App\Enums\Plan;
use App\Http\DeviceCookie;
use App\Jobs\SendLoginLink;
use App\Models\Account;
use App\Rules\PhotographerSlug;
use App\Services\ActionLog;
use App\Services\GalleryAccess;
use App\Services\LoginMailLimiter;
use App\Support\AccountEmail;
use App\Support\HumanCheck;
use App\Support\Referral;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Atvira registracija ftdsk.com/registracija (D-316…D-319, G2): el. paštas, fotografo adresas ir sutikimas su sąlygomis.
 * Sukuriama Free paskyra be įrenginio ir be email_verified_at; įrenginys atsiranda tik atidarius nuorodą iš laiško
 * (LoginController::show/activate → LoginLinkActivator: el. paštas patvirtinamas toje pačioje transakcijoje).
 *
 * Atsakymas tas pats, ar toks el. paštas jau yra, ar ne: paskyra nekuriama, o laiškas eina per SendLoginLink
 * (nepatvirtintai – nauja patvirtinimo nuoroda, patvirtintai – prisijungimo). Užimtas adresas (vardas) klaida laukelyje:
 * jis ir taip viešas. Užklausų iš vieno tinklo (IPv6 /48) riba – throttle:register (D-415), laiškų riba – adresui (su tinklu).
 *
 * Žinoma riba: vardas užimamas iš karto, todėl užimtas vardas po bandymo (E, S) išduoda, kad E buvo naujas (naujam E paskyra su S
 * sukuriama, žinomam – ne). Kainuoja sudegintą vardą ir nepatvirtintą registraciją; pašalinti nepašalinus rezervavimo negalima.
 */
final class RegisterController extends Controller
{
    public function create(Request $request): Response
    {
        if (DeviceCookie::device($request) !== null) {
            return redirect()->route('app.albums');
        }

        $sent = $request->session()->get('register_sent');

        if (is_string($sent)) {
            return response()->view('register.sent', [
                'email' => $sent,
                'minutes' => (int) config('ftdsk.login.link_ttl_minutes'),
            ]);
        }

        return response()->view('register.create', [
            ...HumanCheck::fields(),
            'ref' => Referral::code($request->old('ref', $request->query('ref'))),
        ]);
    }

    public function store(Request $request, LoginMailLimiter $limiter, GalleryAccess $networks, ActionLog $log): RedirectResponse
    {
        $request->merge([
            'email' => Account::normalizeEmail($request->input('email')),
            'slug' => is_string($request->input('slug')) ? Str::lower(trim($request->input('slug'))) : '',
        ]);

        $email = $this->validated($request);

        $check = HumanCheck::verdict($request, (int) config('ftdsk.register.min_fill_seconds'));

        if ($check !== 'ok') {
            // Robotui – tas pats atsakymas kaip tikram. Žmogų, kurį sustabdė tik skubėjimas ar užstrigusi pildymo pradžia
            // (naršyklės automatinis pildymas) arba pasenusi forma, neapgaudinėjame: jis mato klaidą ir pateikia dar kartą.
            return $check === 'trapped'
                ? $this->sent($email)
                : back()->withInput()->withErrors(['form' => __($check === 'stale' ? 'register.error.expired' : 'register.error.too_fast')]);
        }

        if (Account::query()->where('email', $email)->doesntExist()) {
            $this->createAccount($email, (string) $request->string('slug'), Referral::code($request->input('ref')), $log);
        }

        // Laiškų riba – adresui iš to paties tinklo ir adresui per parą (kaip prisijungime): kitaip vienas tinklas, žinodamas
        // svetimą el. paštą, užverstų jį laiškais ir gesintų nepanaudotą nuorodą. Tinklo ribą taiko maršrutas (D-415).
        if ($limiter->attempt($email, $networks->loginNetwork($request))) {
            SendLoginLink::dispatch($email);
        }

        return $this->sent($email);
    }

    /**
     * Adreso (vardo) unikalumas tikrinamas ir čia, ir duomenų bazėje: lenktynes išsprendžia unique, o ne patikra prieš įrašymą.
     *
     * @return string sutvarkytas el. paštas
     */
    private function validated(Request $request): string
    {
        return (string) $request->validate([
            'email' => AccountEmail::rules(),
            'slug' => [new PhotographerSlug, 'unique:accounts,slug'],
            'terms' => ['accepted'],
        ], [
            ...AccountEmail::messages(),
            'slug.unique' => __('register.slug_taken'),
            'terms.*' => __('register.error.terms'),
        ])['email'];
    }

    /**
     * Sukuria paskyrą ir sutikimo įrašą vienoje transakcijoje: sutikimas be paskyros ar paskyra be sutikimo neatsiranda.
     */
    private function createAccount(string $email, string $slug, ?string $ref, ActionLog $log): void
    {
        try {
            DB::transaction(function () use ($email, $slug, $ref, $log): void {
                $account = new Account(['plan' => Plan::Free]);
                $account->slug = $slug;
                $account->email = $email;
                // Formos kalba lieka paskyrai: ja siunčiamas patvirtinimo laiškas ir rodomas kabinetas.
                $account->locale = app()->getLocale();

                // „Atvedė“: įrašoma tik esančio fotografo adreso dalis; nežinomas kodas registracijai netrukdo.
                if ($ref !== null && Account::query()->where('slug', $ref)->exists()) {
                    $account->referred_by = $ref;
                }

                $account->save();

                $log->record(ActorType::System, null, LoggedAction::TermsAccepted, $account, [], null);
            });
        } catch (UniqueConstraintViolationException $exception) {
            // Du vienalaikiai prašymai. Jei el. paštas jau įrašytas – laimėjo kitas prašymas to paties adreso, atsakymas tas pats;
            // kitaip užimtas buvo vardas.
            if (Account::query()->where('email', $email)->doesntExist()) {
                throw ValidationException::withMessages(['slug' => __('register.slug_taken')]);
            }
        }
    }

    private function sent(string $email): RedirectResponse
    {
        return redirect()->route('register')->with('register_sent', $email);
    }
}
