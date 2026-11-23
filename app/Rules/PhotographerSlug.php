<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * Fotografo adreso dalis ftd.sk/{fotografas}/{galerija} (B-02, 0.5). Po pirmos paskelbtos galerijos jos keisti negalima,
 * todėl taisyklės griežtos. Ilgis ir rezervuoti žodžiai – config/ftdsk.php, „account“.
 */
final class PhotographerSlug implements ValidationRule
{
    /** Tuščias adresas taip pat klaida: be šio požymio Laravel tuščių reikšmių netikrina. */
    public bool $implicit = true;

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail(__('ftdsk.slug.format'));

            return;
        }

        $slug = $value;
        $min = (int) config('ftdsk.account.slug_min_length');
        $max = (int) config('ftdsk.account.slug_max_length');

        if (mb_strlen($slug) < $min || mb_strlen($slug) > $max) {
            $fail(__('ftdsk.slug.length', ['min' => $min, 'max' => $max]));
        } elseif (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug) !== 1) {
            $fail(__('ftdsk.slug.format'));
        } elseif (in_array($slug, (array) config('ftdsk.account.reserved_slugs'), true)) {
            $fail(__('ftdsk.slug.reserved'));
        }
    }
}
