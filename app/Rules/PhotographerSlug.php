<?php

namespace App\Rules;

use App\Support\SlugPolicy;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * Fotografo adreso dalis: {fotografas}.ftd.sk arba ftdsk.com/{fotografas}/{galerija} (B-02, 0.5). Po pirmos paskelbtos galerijos jos keisti negalima,
 * todėl taisyklės griežtos. Kas tinka, sprendžia SlugPolicy (ilgis – config „account“, rezervuoti vardai ir šablonai – „names“).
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

        $violation = SlugPolicy::violation($value);

        if ($violation === SlugPolicy::LENGTH) {
            $fail(__('ftdsk.slug.length', ['min' => (int) config('ftdsk.account.slug_min_length'), 'max' => (int) config('ftdsk.account.slug_max_length')]));
        } elseif ($violation === SlugPolicy::FORMAT) {
            $fail(__('ftdsk.slug.format'));
        } elseif ($violation !== null) {
            $fail(__('ftdsk.slug.reserved'));
        }
    }
}
