<?php

namespace Tests\Feature\Lang;

use Tests\TestCase;

/**
 * D-331 (LOC5): /salygos anglų kalba. Kalbą renkasi maršrutas (SetLocale, kaip svečiui), todėl testas siunčia Accept-Language.
 */
class BetaTermsEnglishTest extends TestCase
{
    /** @var array<string, string> */
    private const PAGES = [
        'tos' => '/salygos',
        'privacy' => '/privatumas',
        'dpa' => '/salygos/duomenu-tvarkymas',
        'subprocessors' => '/subtvarkytojai',
    ];

    /** @var list<string> */
    private const ALLOWED_LITHUANIAN_NAMES = [
        'Atšaukti ftdsk+',
        'Atsisakyti per 14 dienų',
        'Ryšių reguliavimo tarnyba',
        'Valstybinė vartotojų teisių apsaugos tarnyba',
        'Valstybinė duomenų apsaugos inspekcija',
    ];

    public function test_the_english_terms_page_has_the_translation_notice_and_every_section(): void
    {
        foreach (self::PAGES as $key => $path) {
            $doc = (array) trans("legal.{$key}", [], 'en');
            $response = $this->withHeader('Accept-Language', 'en')->get($path)
                ->assertOk()
                ->assertSeeText((string) $doc['title'])
                ->assertSeeText('This is a translation. If the English and Lithuanian texts differ, the Lithuanian text applies.');

            foreach ((array) $doc['sections'] as $section) {
                $response->assertSeeText($section['number'].'. '.$section['title']);
            }
        }

        $this->assertCount(15, (array) trans('legal.tos.sections', [], 'en'));
        $this->assertCount(8, (array) trans('legal.privacy.sections', [], 'en'));
        $this->assertCount(8, (array) trans('legal.dpa.sections', [], 'en'));
    }

    public function test_the_lithuanian_terms_page_has_no_translation_notice(): void
    {
        foreach (self::PAGES as $key => $path) {
            $this->withHeader('Accept-Language', 'lt')->get($path)
                ->assertOk()
                ->assertDontSeeText('This is a translation')
                ->assertSeeText((string) trans("legal.{$key}.title", [], 'lt'));
        }
    }

    public function test_the_english_terms_have_no_lithuanian_letters_and_keep_the_numbers_of_the_lithuanian_text(): void
    {
        $en = json_encode(trans('legal', [], 'en'), JSON_UNESCAPED_UNICODE);
        $this->assertIsString($en);
        $withoutNames = str_replace(self::ALLOWED_LITHUANIAN_NAMES, '', $en);
        $this->assertSame(0, preg_match('/[ąčęėįšųūžĄČĘĖĮŠŲŪŽ]/u', $withoutNames), 'Lithuanian letters in the English legal texts.');

        foreach (array_keys(self::PAGES) as $key) {
            $numbers = [];
            foreach (['lt', 'en'] as $locale) {
                $text = json_encode(trans("legal.{$key}", [], $locale), JSON_UNESCAPED_UNICODE);
                $this->assertIsString($text);
                preg_match_all('/\d+/', $text, $found);
                sort($found[0]);
                $numbers[$locale] = $found[0];
            }

            $this->assertSame($numbers['lt'], $numbers['en'], "Numbers in legal.{$key} must match the Lithuanian text.");
        }
    }
}
