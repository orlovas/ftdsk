<?php

namespace App\Http\Controllers;

use App\Enums\AccessMode;
use App\Models\Account;
use App\Models\Album;
use App\Services\SharePanel;
use App\Support\AccessForm;
use App\Support\CommonPasswords;
use App\Zip\ZipPartTransitions;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

/**
 * Fotografo ekranas: kaip svečiai atidaro galeriją (D-131, D-132) ir jos slaptažodžiai (D-139). Ką režimas reiškia
 * svečiui, sprendžia App\Services\GalleryAccess. Slaptažodis saugomas tik maiša, todėl išsaugoto parodyti negalima:
 * tuščias laukelis palieka esamą, naujas pakeičia jį ir išmeta jau įėjusius svečius. Išsaugotas nuolatinis slaptažodis
 * (net toks pat) atšaukia ir paruoštas ZIP dalis (D-129); laikinas – ne, juo atsisiųsti negalima (D-139).
 */
class AlbumAccessController extends Controller
{
    /** Bcrypt naudoja tik pirmus 72 baitus: ilgesnis slaptažodis būtų tyliai nukirstas. */
    private const HASH_MAX_BYTES = 72;

    public function __construct(
        private readonly AccessForm $form,
        private readonly ZipPartTransitions $parts,
    ) {}

    public function edit(Request $request, Album $album): View
    {
        $old = $request->old('temporary_days');

        return view('app.access', [
            'album' => $album,
            'current' => $album->access_mode ?? AccessMode::Closed,
            'state' => $this->form->state($album),
            'hasPassword' => $this->form->hasPassword($album),
            'hasTemporary' => $this->form->hasTemporary($album),
            'days' => is_string($old) ? $old : $this->form->days($album),
            'maxDays' => (int) config('ftdsk.gallery_access.temporary_max_days'),
            'pinDigits' => (int) config('ftdsk.download_pin.digits'),
        ]);
    }

    public function update(Request $request, Album $album, SharePanel $panel): RedirectResponse|JsonResponse
    {
        // Tarpai pradžioje ir gale – dažniausiai įklijavimo likutis; svečias jų neįves.
        $request->merge([
            'password' => self::trimmed($request->input('password')),
            'temporary_password' => self::trimmed($request->input('temporary_password')),
        ]);

        $limits = (array) config('ftdsk.gallery_access');
        $length = __('ftdsk.access.password_length', ['min' => $limits['password_min_length'], 'max' => $limits['password_max_length']]);
        $days = __('ftdsk.access.days_invalid', ['max' => $limits['temporary_max_days']]);
        $bytes = __('ftdsk.access.password_bytes');
        $common = __('ftdsk.access.password_common');

        // Laukeliai, kurie nepriklauso pasirinktam režimui, neskaitomi (exclude_unless).
        $validated = $request->validate([
            'mode' => ['required', Rule::enum(AccessMode::class)],
            'password' => ['exclude_unless:mode,password', Rule::requiredIf(! $this->form->hasPassword($album)), 'nullable', ...$this->passwordRules($bytes, $common)],
            'temporary_password' => ['exclude_unless:mode,temporary', Rule::requiredIf(! $this->form->hasTemporary($album)), 'nullable', ...$this->passwordRules($bytes, $common)],
            'temporary_days' => ['exclude_unless:mode,temporary', 'required', 'integer', 'min:1', 'max:'.(int) $limits['temporary_max_days']],
        ], [
            'mode.*' => __('ftdsk.access.mode_invalid'),
            // Be „password.*“: šablonas perimtų ir 72 baitų taisyklės (uždarinio) pranešimą.
            'password.required' => __('ftdsk.access.password_required'),
            'password.string' => $length,
            'password.min' => $length,
            'password.max' => $length,
            'temporary_password.required' => __('ftdsk.access.password_required'),
            'temporary_password.string' => $length,
            'temporary_password.min' => $length,
            'temporary_password.max' => $length,
            'temporary_days.*' => $days,
        ]);

        $mode = AccessMode::from($validated['mode']);

        if (isset($validated['password'])) {
            $album->password_hash = Hash::make($validated['password']);
        }

        // Vienas laikinas slaptažodis galerijai (D-139); galiojimas skaičiuojamas nuo išsaugojimo.
        if ($mode === AccessMode::Temporary) {
            if (isset($validated['temporary_password'])) {
                $album->temp_password_hash = Hash::make($validated['temporary_password']);
            }

            $album->temp_password_expires_at = now()->addDays((int) $validated['temporary_days']);
        }

        $album->access_mode = $mode;

        // Kartu arba nieko: naujas slaptažodis neturi įsigalioti be ZIP dalių atšaukimo.
        DB::transaction(function () use ($album, $validated): void {
            // Paskyra užrakinama pirma, kaip PhotoTransitions: albumo eilutę keičiame du kartus, o antrąkart PostgreSQL
            // tikrina ryšį su paskyra ir jos eilutę užrakintų po albumo – tai abipusė aklavietė su failo priėmimu.
            Account::query()->lockForUpdate()->findOrFail($album->account_id);
            $album->save();

            if (isset($validated['password'])) {
                $this->parts->revoke($album);
            }
        });

        // Langas „Bendrinti“ (JSON): tas pats tikrinimas, tik atsakymas – naujas ekrano vaizdas be slaptažodžių.
        if ($request->wantsJson()) {
            return response()->json($panel->of($album) + [
                'access_state' => $this->form->state($album),
                'has_password' => $this->form->hasPassword($album),
                'has_temporary' => $this->form->hasTemporary($album),
                'days' => $this->form->days($album),
            ]);
        }

        return redirect()->route('app.albums.access', ['album' => $album->id])->with('access_saved', true);
    }

    /**
     * @return list<mixed>
     */
    private function passwordRules(string $bytesMessage, string $commonMessage): array
    {
        $limits = (array) config('ftdsk.gallery_access');

        return [
            'string',
            'min:'.(int) $limits['password_min_length'],
            'max:'.(int) $limits['password_max_length'],
            function (string $attribute, mixed $value, Closure $fail) use ($bytesMessage, $commonMessage): void {
                if (! is_string($value)) {
                    return;
                }

                if (strlen($value) > self::HASH_MAX_BYTES) {
                    $fail($bytesMessage);

                    return;
                }

                if (CommonPasswords::contains($value)) {
                    $fail($commonMessage);
                }
            },
        ];
    }

    private static function trimmed(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
