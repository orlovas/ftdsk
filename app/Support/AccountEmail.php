<?php

namespace App\Support;

use App\Models\Account;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Paskyros el. pašto patikra (D-073, D-208) vienoje vietoje: fotografo pirmas adresas (AccountController::email) ir
 * administratoriaus prašymas pakeisti adresą (W5a). Adresas sutvarkomas (Account::normalizeEmail), tada – RFC, ilgis ir
 * ar jo neturi kita paskyra. Užimtas adresas – tas pats pranešimas, nesakant, kieno jis.
 *
 * 254 ženklai – RFC 5321 riba; tiek telpa ir į email_change_requests.new_email (D-306).
 */
final class AccountEmail
{
    public const MAX_LENGTH = 254;

    /**
     * @return string sutvarkytas, patikrintas adresas
     *
     * @throws ValidationException klaida lauke $field
     */
    public static function validate(mixed $input, string $field = 'email'): string
    {
        $email = Account::normalizeEmail($input);

        $validated = Validator::make([$field => $email], [
            $field => ['required', 'email:rfc', 'max:'.self::MAX_LENGTH, Rule::unique('accounts', 'email')],
        ], [
            $field.'.required' => __('ftdsk.email.invalid'),
            $field.'.email' => __('ftdsk.email.invalid'),
            $field.'.max' => __('ftdsk.email.invalid'),
            $field.'.unique' => __('ftdsk.email.taken'),
        ])->validate();

        return (string) $validated[$field];
    }
}
