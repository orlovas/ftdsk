<?php

namespace App\Http\Controllers;

use App\Exceptions\ApiTokenIssuerRevoked;
use App\Exceptions\ApiTokenLimitReached;
use App\Http\CurrentDevice;
use App\Models\ApiToken;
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
     * Todėl F5 siunčia formą dar kartą: forma turi vienkartinį žymeklį, ir pakartota antro tokeno nesukuria.
     */
    public function store(Request $request, ApiTokens $tokens): Response
    {
        $invalid = __('lightroom.name_invalid', ['max' => ApiToken::NAME_LENGTH]);
        // Šis puslapis – POST atsakymas, todėl po klaidos grįžtama į sąrašą, o ne „atgal“ (ten būtų 405).
        $back = route('app.lightroom');

        try {
            $data = $request->validate(['name' => ['required', 'string', 'max:'.ApiToken::NAME_LENGTH]], ['name.*' => $invalid]);
            $device = CurrentDevice::of($request);
            $this->refuseRepeated($request, $device->account_id);
            $issued = $tokens->issue($device->account, $data['name'], $device);
        } catch (ApiTokenIssuerRevoked) {
            abort(403);
        } catch (ApiTokenLimitReached $e) {
            throw ValidationException::withMessages(['name' => __('lightroom.limit', ['max' => $e->limit])])->redirectTo($back);
        } catch (ValidationException $e) {
            throw $e->redirectTo($back);
        }

        return $this->page($request, $issued['secret']);
    }

    public function revoke(Request $request, ApiTokens $tokens, string $token): RedirectResponse
    {
        abort_unless($tokens->revoke(CurrentDevice::of($request)->account, $token), 404);

        return redirect()->route('app.lightroom');
    }

    private function refuseRepeated(Request $request, string $accountId): void
    {
        $form = $request->post('form');

        if (is_string($form) && $form !== ''
            && ! Cache::add('lightroom-form:'.$accountId.':'.hash('sha256', $form), true, now()->addMinutes((int) config('session.lifetime')))) {
            throw ValidationException::withMessages(['name' => __('lightroom.repeated')]);
        }
    }

    private function page(Request $request, ?string $secret = null): Response
    {
        $account = CurrentDevice::of($request)->account;
        $url = config('ftdsk.plugin.download_url');

        return response()
            ->view('app.lightroom', [
                'tokens' => $account->apiTokens()->whereNull('revoked_at')->orderByDesc('id')->get(),
                'secret' => $secret,
                'formId' => (string) Str::ulid(),
                'downloadUrl' => is_string($url) && $url !== '' ? $url : null,
            ])
            // Puslapis su tokenu neturi likti naršyklės podėlyje.
            ->header('Cache-Control', 'no-store, private');
    }
}
