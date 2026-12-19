<?php

namespace App\Services;

use App\Enums\BuyerType;
use App\Models\Account;
use App\Models\BillingProfile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pirkėjo forma „Rinktis ftdsk+“ (B4, D-479, D-489): vienas įrašas paskyrai, duomenys kitoms sąskaitoms. Privatus asmuo – vardas,
 * šalis, sutikimas su sąlygomis ir atskira žyma „prašau pradėti iš karto“ (jos reikia tik asmeniui: įmonei 14 dienų atsisakymo
 * nėra, D-460). Įmonė – dar kodas ir adresas. Šalis – tik iš config (B11). Sutikimo laikas ir redakcija rašomi kiekvieną kartą.
 */
final class BillingProfileSaver
{
    /** Be valdymo ir krypties keitimo ženklų: tokį tekstą spausdintų sąskaita. */
    private const string PLAIN_TEXT = '/^[^\p{Cc}\p{Zl}\p{Zp}\x{202A}-\x{202E}\x{2066}-\x{2069}]+$/uD';

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function save(Account $account, array $input): BillingProfile
    {
        $input = array_map(static fn (mixed $value): mixed => is_string($value) ? trim($value) : $value, $input);
        $company = ($input['buyer_type'] ?? null) === BuyerType::Company->value;

        $valid = Validator::make($input, [
            'buyer_type' => ['required', Rule::enum(BuyerType::class)],
            'name' => ['required', 'string', 'max:200', 'regex:'.self::PLAIN_TEXT],
            'country' => ['required', Rule::in((array) config('ftdsk.billing.countries'))],
            'company_code' => [$company ? 'required' : 'nullable', 'string', 'max:20', 'regex:'.self::PLAIN_TEXT],
            'vat_code' => ['nullable', 'string', 'max:20', 'regex:'.self::PLAIN_TEXT],
            'address' => [$company ? 'required' : 'nullable', 'string', 'max:300', 'regex:'.self::PLAIN_TEXT],
            'terms' => ['accepted'],
            'immediate_start' => [$company ? 'nullable' : 'accepted'],
        ], $this->messages())->validate();

        $profile = BillingProfile::query()->find($account->id) ?? new BillingProfile;
        $profile->forceFill([
            'account_id' => $account->id,
            'buyer_type' => $valid['buyer_type'],
            'name' => $valid['name'],
            'company_code' => $company ? $valid['company_code'] : null,
            'vat_code' => $company && ($valid['vat_code'] ?? '') !== '' ? $valid['vat_code'] : null,
            'address' => $company ? $valid['address'] : null,
            'country' => $valid['country'],
            'terms_accepted_at' => Carbon::now(),
            'terms_version' => (string) config('ftdsk.billing.terms_version'),
            'immediate_start_at' => $company ? null : Carbon::now(),
        ])->save();

        return $profile;
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        $required = __('billing.error.required');
        $invalid = __('billing.error.invalid');

        return [
            'buyer_type.required' => $required,
            'buyer_type.enum' => $invalid,
            'name.required' => $required,
            'name.string' => $invalid,
            'name.max' => $invalid,
            'name.regex' => $invalid,
            'country.required' => $required,
            'country.in' => __('billing.only_lithuania'),
            'company_code.required' => $required,
            'company_code.string' => $invalid,
            'company_code.max' => $invalid,
            'company_code.regex' => $invalid,
            'vat_code.string' => $invalid,
            'vat_code.max' => $invalid,
            'vat_code.regex' => $invalid,
            'address.required' => $required,
            'address.string' => $invalid,
            'address.max' => $invalid,
            'address.regex' => $invalid,
            'terms.accepted' => __('billing.error.terms'),
            'immediate_start.accepted' => __('billing.error.immediate_start'),
        ];
    }
}
