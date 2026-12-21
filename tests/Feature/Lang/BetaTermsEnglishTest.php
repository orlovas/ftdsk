<?php

namespace Tests\Feature\Lang;

use Tests\TestCase;

/**
 * D-331 (LOC5): /salygos anglų kalba. Kalbą renkasi maršrutas (SetLocale, kaip svečiui), todėl testas siunčia Accept-Language.
 */
class BetaTermsEnglishTest extends TestCase
{
    public function test_the_english_terms_page_has_the_translation_notice_and_every_section(): void
    {
        $response = $this->withHeader('Accept-Language', 'en')->get('/salygos')
            ->assertOk()
            ->assertSeeText('ftdsk beta terms')
            ->assertSeeText('This is a translation. If the English and Lithuanian texts differ, the Lithuanian text applies.');

        $sections = (array) trans('ftdsk.beta_terms.sections', [], 'en');
        $this->assertCount(9, $sections);

        foreach ($sections as $section) {
            $response->assertSeeText($section['title'])->assertSeeText(explode(':report', $section['text'])[0]);
        }
    }

    public function test_the_lithuanian_terms_page_has_no_translation_notice(): void
    {
        $this->withHeader('Accept-Language', 'lt')->get('/salygos')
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
