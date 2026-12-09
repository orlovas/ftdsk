<?php

namespace App\Support;

use App\Models\Account;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Paskyros el. pašto patikra (D-073, D-208) vienoje vietoje: fotografo pirmas adresas (AccountController::email) ir
 * administratoriaus prašymas pakeisti adresą (W5a). Adresas sutvarkomas (Account::normalizeEmail), tada – RFC, ilgis ir
 * ar domene yra taškas (a@b – ne) ir ar jo neturi kita paskyra. Užimtas adresas – tas pats pranešimas, nesakant, kieno jis.
 *
 * 254 ženklai – RFC 5321 riba; tiek telpa ir į email_change_requests.new_email (D-306).
 */
final class AccountEmail
{
    public const MAX_LENGTH = 254;

    /**
     * RFC leidžia „a@b“ (adresas be taško domene), bet paskyroms tokio adreso nereikia: tai beveik tikrai klaida rašant, o laiškų siunčiame į viešą internetą.
     */
    private const DOMAIN_WITH_DOT = '/@[^@\s]+\.[^@\s.]+$/D';

    /**
     * Adreso formos taisyklės ir jų pranešimai: tas pats rinkinys visur, kur adresas tikrinamas be unikalumo (registracija:
     * unikalumas pasakytų, ar toks adresas jau yra).
     *
     * @return list<string>
     */
    public static function rules(): array
    {
        return ['required', 'email:rfc', 'regex:'.self::DOMAIN_WITH_DOT, 'max:'.self::MAX_LENGTH];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(string $field = 'email'): array
    {
        return [
            $field.'.required' => __('ftdsk.email.invalid'),
            $field.'.email' => __('ftdsk.email.invalid'),
            $field.'.regex' => __('ftdsk.email.invalid'),
            $field.'.max' => __('ftdsk.email.invalid'),
        ];
    }

    /**
     * @return string sutvarkytas, patikrintas adresas
     *
     * @throws ValidationException klaida lauke $field
     */
    public static function validate(mixed $input, string $field = 'email'): string
    {
        $email = Account::normalizeEmail($input);

        $validated = Validator::make([$field => $email], [
            $field => [...self::rules(), Rule::unique('accounts', 'email')],
        ], [
            ...self::messages($field),
            $field.'.unique' => __('ftdsk.email.taken'),
        ])->validate();

        return (string) $validated[$field];
    }
}
