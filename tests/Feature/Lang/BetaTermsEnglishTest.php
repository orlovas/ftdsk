<?php

namespace Tests\Feature\Lang;

use Illuminate\Support\Facades\App;
use Tests\TestCase;

/**
 * D-331 (LOC5): /salygos anglų kalba. Maršrutas kalbos dar nesirenka (užduotis C), todėl kalba nustatoma teste aiškiai.
 */
class BetaTermsEnglishTest extends TestCase
{
    public function test_the_english_terms_page_has_the_translation_notice_and_every_section(): void
    {
        App::setLocale('en');

        $response = $this->get('/salygos')
            ->assertOk()
            ->assertSeeText('ftdsk beta terms')
            ->assertSeeText('This is a translation. If the English and Lithuanian texts differ, the Lithuanian text applies.');

        $sections = (array) __('ftdsk.beta_terms.sections');
        $this->assertCount(9, $sections);

        foreach ($sections as $section) {
            $response->assertSeeText($section['title'])->assertSeeText(explode(':report', $section['text'])[0]);
        }
    }

    public function test_the_lithuanian_terms_page_has_no_translation_notice(): void
    {
        App::setLocale('lt');

        $this->get('/salygos')
            ->assertOk()
            ->assertDontSeeText('This is a translation')
            ->assertSeeText('ftdsk beta sąlygos');
    }

    public function test_the_english_terms_have_no_lithuanian_letters_and_keep_the_numbers_of_the_lithuanian_text(): void
    {
        $en = json_encode(trans('ftdsk.beta_terms', [], 'en'), JSON_UNESCAPED_UNICODE);
        $this->assertIsString($en);
        $this->assertSame(0, preg_match('/[ąčęėįšųūžĄČĘĖĮŠŲŪŽ]/u', $en), 'Lithuanian letters in the English terms.');

        $numbers = [];
        foreach (['lt', 'en'] as $locale) {
            $text = json_encode(trans('ftdsk.beta_terms.sections', [], $locale), JSON_UNESCAPED_UNICODE);
            $this->assertIsString($text);
            preg_match_all('/\d+/', $text, $found);
            $numbers[$locale] = $found[0];
        }

        $this->assertSame($numbers['lt'], $numbers['en'], 'Numbers (days, limits) must match the Lithuanian text.');
    }
}
