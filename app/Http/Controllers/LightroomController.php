<?php

namespace App\Http\Controllers;

use App\Exceptions\ApiTokenIssuerRevoked;
use App\Exceptions\ApiTokenLimitReached;
use App\Http\CurrentDevice;
use App\Models\ApiToken;
use App\Models\DeviceSession;
use App\Services\ApiTokens;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Kabineto puslapis „Lightroom“: įskiepio tokenai (L6, L7).
 */
class LightroomController extends Controller
{
    public function index(Request $request): Response
    {
        return $this->page($request);
    }

    /**
     * Tokenas parodomas šio atsakymo puslapyje, o ne po peradresavimo: kitaip jis atsidurtų sesijoje (duomenų bazėje).
     * Todėl F5 ir dvigubas paspaudimas siunčia formą dar kartą: forma turi žymeklį (žr. issueForForm()).
     */
    public function store(Request $request, ApiTokens $tokens): Response
    {
        $invalid = __('lightroom.name_invalid', ['max' => ApiToken::NAME_LENGTH]);
        // Šis puslapis – POST atsakymas, todėl po klaidos grįžtama į sąrašą, o ne „atgal“ (ten būtų 405).
        $back = route('app.lightroom');

        try {
            $data = $request->validate(['name' => ['required', 'string', 'max:'.ApiToken::NAME_LENGTH]], ['name.*' => $invalid]);
            $device = CurrentDevice::of($request);
            $issued = $this->issueForForm($tokens, $device, $data['name'], $request->post('form'));
        } catch (ApiTokenIssuerRevoked) {
            abort(403);
        } catch (ApiTokenLimitReached $e) {
            throw ValidationException::withMessages(['name' => __('lightroom.limit', ['max' => $e->limit])])->redirectTo($back);
        } catch (ValidationException $e) {
            throw $e->redirectTo($back);
        }

        return $this->page($request, $issued['secret'], $issued['replaced']);
    }

    public function revoke(Request $request, ApiTokens $tokens, string $token): RedirectResponse
    {
        abort_unless($tokens->revoke(CurrentDevice::of($request)->account, $token), 404);

        return redirect()->route('app.lightroom');
    }

    /**
     * Viena forma – daugiausia vienas galiojantis tokenas. Išsiųsta dar kartą, ankstesnis jos tokenas atšaukiamas ir
     * išduodamas naujas: pirmo atsakymo (dvigubas paspaudimas) naršyklė neparodo, o paslapties iš naujo parodyti
     * negalima. Jei ankstesnį jau atšaukė pats fotografas, naujo nebekuriama.
     *
     * @return array{secret: string, replaced: bool}
     */
    private function issueForForm(ApiTokens $tokens, DeviceSession $device, string $name, mixed $form): array
    {
        if (! is_string($form) || $form === '') {
            return ['secret' => $tokens->issue($device->account, $name, $device)['secret'], 'replaced' => false];
        }

        $key = 'lightroom-form:'.$device->account_id.':'.hash('sha256', $form);

        // Du prašymai su ta pačia forma eina po vieną: antras jau randa pirmojo tokeną.
        return Cache::lock($key.':lock', 10)->block(5, function () use ($tokens, $device, $name, $key): array {
            $previous = Cache::get($key);

            if (is_string($previous) && ! $tokens->revoke($device->account, $previous)) {
                throw ValidationException::withMessages(['name' => __('lightroom.repeated')]);
            }

            $issued = $tokens->issue($device->account, $name, $device);
            Cache::put($key, $issued['token']->id, now()->addMinutes((int) config('session.lifetime')));

            return ['secret' => $issued['secret'], 'replaced' => is_string($previous)];
        });
    }

    private function page(Request $request, ?string $secret = null, bool $replaced = false): Response
    {
        $account = CurrentDevice::of($request)->account;
        $url = config('ftdsk.plugin.download_url');

        return response()
            ->view('app.lightroom', [
                'tokens' => $account->apiTokens()->active()->orderByDesc('id')->get(),
                'secret' => $secret,
                'replaced' => $replaced,
                'idleDays' => (int) config('ftdsk.device.idle_days'),
                'formId' => (string) Str::ulid(),
                'downloadUrl' => is_string($url) && $url !== '' ? $url : null,
            ])
            // Puslapis su tokenu neturi likti naršyklės podėlyje.
            ->header('Cache-Control', 'no-store, private');
    }
}
