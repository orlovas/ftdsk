<?php

namespace App\Admin\Http\Controllers;

use App\Admin\AccountTerms;
use App\Alerts\AdminActionAlerts;
use App\Enums\AdminAction;
use App\Enums\LoggedAction;
use App\Enums\Plan;
use App\Models\Account;
use App\Models\Admin;
use App\Services\ActionLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator as Validation;

use function Illuminate\Support\defer;

/**
 * LIM3: paskyros sąlygų keitimas (D-326): tarifas, ftdsk+ pabaiga, sutarta apimtis, failo dydis, įrenginių skaičius,
 * pastaba ir kas atvedė (D-477). Owner, šviežias kodas (AuthorizeAdminAction). Ribas sako Limits; čia jos tik įrašomos į paskyros stulpelius.
 *
 * Keičiami tik pakeisti laukai (forma lyginama su stulpeliu forma pavidalu, AccountTerms): nieko nepakeitus – klaida, eilutės
 * žurnale ir perspėjimo nėra. Žurnalo meta – naujos pakeistų laukų reikšmės (skaičiai ir data); pastabos tekstas nerašomas.
 * Nieko netrinama (2 invariantas): sumažinta apimtis stabdo tik naujus failus.
 */
final class ChangeAccountTermsController
{
    public function __invoke(Request $request, ActionLog $log, AdminActionAlerts $alerts, string $id): RedirectResponse
    {
        $admin = Admin::signedIn($request);
        $input = $this->validated($request);

        $changed = DB::transaction(function () use ($id, $input, $log, $request, $admin): ?Account {
            // Užraktas: du administratoriai vienu metu neperrašo vienas kito pakeitimų, o „pakeista“ lyginama su dabartine reikšme.
            $account = Account::query()->lockForUpdate()->findOrFail($id);
            $meta = $this->apply($account, $input);

            if ($meta === []) {
                return null;
            }

            $account->save();
            $log->admin($request, $admin, LoggedAction::AccountTermsChanged, $account, $meta);

            return $account;
        });

        $back = redirect()->route('admin.accounts.show', ['id' => $id]);

        if ($changed === null) {
            return $back->withInput($request->except('code'))->withErrors(['terms' => (string) __('admin.terms.unchanged')]);
        }

        defer(fn () => $alerts->performed($admin, AdminAction::ChangeTerms, $changed));

        return $back->with('admin_terms_changed', true);
    }

    /**
     * @return array{plan: string, plan_until: ?string, quota_gb: ?string, max_file_mb: ?string, max_devices: ?int, limits_note: ?string, referred_by: ?string}
     */
    private function validated(Request $request): array
    {
        // Lietuvis rašo „20,5“: kablelis prilyginamas taškui prieš tikrinant.
        $request->merge(array_map(
            fn (mixed $value): mixed => is_string($value) ? str_replace(',', '.', $value) : $value,
            $request->only(['quota_gb', 'max_file_mb']),
        ));

        $validator = Validator::make($request->all(), [
            'plan' => ['required', Rule::enum(Plan::class)],
            'plan_until' => ['nullable', 'date_format:Y-m-d'],
            'quota_gb' => ['nullable', 'regex:/^\d{1,6}(\.\d{1,2})?$/', 'numeric', 'min:0.01'],
            'max_file_mb' => ['nullable', 'regex:/^\d{1,6}(\.\d{1,2})?$/', 'numeric', 'min:0.01'],
            'max_devices' => ['nullable', 'integer', 'min:1', 'max:'.(int) config('ftdsk.admin.terms_max_devices')],
            'limits_note' => ['nullable', 'string', 'max:200'],
            'referred_by' => ['nullable', 'string', 'max:100'],
        ], $this->messages());

        $validator->after(function (Validation $validator): void {
            $fileMb = $validator->getData()['max_file_mb'] ?? null;

            // Failas turi tilpti į vieną ZIP dalį (ZipPlanner), kitaip jo nebūtų galima atsisiųsti archyve.
            if (is_numeric($fileMb) && (float) $fileMb * AccountTerms::BYTES_PER_MB >= (int) config('ftdsk.zip.max_part_bytes')) {
                $validator->errors()->add('max_file_mb', (string) __('admin.terms.file_too_big', [
                    'mb' => intdiv((int) config('ftdsk.zip.max_part_bytes'), AccountTerms::BYTES_PER_MB),
                ]));
            }
        });

        /** @var array{plan: string, plan_until?: ?string, quota_gb?: ?string, max_file_mb?: ?string, max_devices?: ?int, limits_note?: ?string, referred_by?: ?string} $data */
        $data = $validator->validate();

        return [
            'plan' => $data['plan'],
            'plan_until' => $data['plan_until'] ?? null,
            'quota_gb' => isset($data['quota_gb']) ? (string) $data['quota_gb'] : null,
            'max_file_mb' => isset($data['max_file_mb']) ? (string) $data['max_file_mb'] : null,
            'max_devices' => isset($data['max_devices']) ? (int) $data['max_devices'] : null,
            'limits_note' => isset($data['limits_note']) ? trim((string) $data['limits_note']) : null,
            // Null – lauko formoje nebuvo (sena atidaryta kortelė): nekeičiama. Tuščias – ištrinama.
            'referred_by' => array_key_exists('referred_by', $data) ? trim((string) $data['referred_by']) : null,
        ];
    }

    /**
     * Laukų klaidos – savo tekstu (projekte nėra lang/lt/validation.php: be šito administratorius matytų raktus).
     *
     * @return array<string, string>
     */
    private function messages(): array
    {
        $messages = [];

        foreach ([
            'plan' => ['required', 'enum'],
            'plan_until' => ['date_format'],
            'quota_gb' => ['regex', 'numeric', 'min'],
            'max_file_mb' => ['regex', 'numeric', 'min'],
            'max_devices' => ['integer', 'min', 'max'],
            'limits_note' => ['string', 'max'],
            'referred_by' => ['string', 'max'],
        ] as $field => $rules) {
            foreach ($rules as $rule) {
                $messages[$field.'.'.$rule] = (string) __('admin.terms.bad.'.$field, ['max' => (int) config('ftdsk.admin.terms_max_devices')]);
            }
        }

        return $messages;
    }

    /**
     * Įrašo pakeistus laukus į (užrakintą) paskyrą ir grąžina žurnalo meta; tuščias masyvas – nieko nepakeista.
     *
     * @param  array{plan: string, plan_until: ?string, quota_gb: ?string, max_file_mb: ?string, max_devices: ?int, limits_note: ?string, referred_by: ?string}  $input
     * @return array<string, int|bool|string|null>
     */
    private function apply(Account $account, array $input): array
    {
        $plan = Plan::from($input['plan']);
        $until = $input['plan_until'];
        $meta = [];

        if ($plan === Plan::Free) {
            // Free neturi pabaigos: data čia nieko nereiškia ir ignoruojama (forma Plus paskyrai ją rodo, o tarifą pakeitus ji
            // lieka lauke). Ankstesnio ftdsk+ pabaigos data (PlanExpirer) išlieka kaip buvo.
        } else {
            $becomesPlus = $account->plan !== Plan::Plus;
            $untilChanged = ($until ?? '') !== AccountTerms::date($account);

            // ftdsk+ be el. pašto neįjungiamas (Q-125). Jau turinčių ftdsk+ be adreso čia neliečiame.
            if ($becomesPlus && $account->email === null) {
                $this->refuse('plan', 'admin.terms.email_required');
            }

            // Plus – su pabaigos data (D-328): be jos paskyra liktų ftdsk+ amžinai. Plus be datos, jau buvęs toks, lieka toks.
            if ($until === null && ($becomesPlus || $untilChanged)) {
                $this->refuse('plan_until', 'admin.terms.until_required');
            }

            if ($until !== null && ($becomesPlus || $untilChanged) && AccountTerms::endOfDay($until)->isPast()) {
                $this->refuse('plan_until', 'admin.terms.until_past');
            }

            // Į Plus perėjimas visada rašo datą į žurnalą, net jei ji sutampa su saugoma: iš žurnalo turi matytis, iki kada išduota.
            if ($becomesPlus && ! $untilChanged) {
                $meta['plan_until'] = $until;
            }

            if ($untilChanged) {
                $account->plan_until = $until === null ? null : AccountTerms::endOfDay($until);
                $meta['plan_until'] = $until;
            }
        }

        if ($plan !== $account->plan) {
            $account->plan = $plan;
            $meta['plan'] = $plan->value;
        }

        $this->override($account, 'quota_bytes', $input['quota_gb'], AccountTerms::BYTES_PER_GB, $meta);
        $this->override($account, 'max_file_bytes', $input['max_file_mb'], AccountTerms::BYTES_PER_MB, $meta);

        if ($input['max_devices'] !== $account->max_devices) {
            $account->max_devices = $input['max_devices'];
            $meta['max_devices'] = $input['max_devices'];
        }

        $note = $input['limits_note'] === '' ? null : $input['limits_note'];

        if ($note !== $account->limits_note) {
            $account->limits_note = $note;
            $meta['note_changed'] = true;
        }

        $referredBy = $input['referred_by'] === '' ? null : $input['referred_by'];

        if ($input['referred_by'] !== null && $referredBy !== $account->referred_by) {
            $account->referred_by = $referredBy;
            $meta['referred_changed'] = true;
        }

        return $meta;
    }

    /**
     * @param  array<string, int|bool|string|null>  $meta
     */
    private function override(Account $account, string $column, ?string $input, int $unit, array &$meta): void
    {
        $current = $account->getAttribute($column);
        $current = is_int($current) ? $current : null;

        // Nepaliestas laukas: forma pavidalas sutampa, stulpelis lieka kaip yra (gali nesidalyti iš vieneto lygiai).
        if (AccountTerms::units(AccountTerms::bytes($input, $unit), $unit) === AccountTerms::units($current, $unit)) {
            return;
        }

        $bytes = AccountTerms::bytes($input, $unit);
        $account->setAttribute($column, $bytes);
        $meta[$column] = $bytes;
    }

    private function refuse(string $field, string $messageKey): never
    {
        throw ValidationException::withMessages([$field => (string) __($messageKey)]);
    }
}
