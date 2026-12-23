<?php

namespace Tests\Feature\Legal;

use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Teisinių puslapių šaltinio vientisumas, vertimo struktūra, skaičiai ir atvaizdavimas (24-LEGAL-PROD.md, D-504).
 */
class LegalPagesTest extends TestCase
{
    private const SOURCE_SHA256 = '1ed93617e51e5f25e841f3184bd7af6955512efc86bdb8515113e35467ecc24a';

    /** @var array<string, string> */
    private const ROUTES = [
        'tos' => '/salygos',
        'privacy' => '/privatumas',
        'dpa' => '/salygos/duomenu-tvarkymas',
        'subprocessors' => '/subtvarkytojai',
    ];

    /** @var list<string> */
    private const ENGLISH_LT_LETTER_EXCEPTIONS = [
        'Atšaukti ftdsk+',
        'Atsisakyti per 14 dienų',
        'Ryšių reguliavimo tarnyba',
        'Valstybinė vartotojų teisių apsaugos tarnyba',
        'Valstybinė duomenų apsaugos inspekcija',
    ];

    public function test_source_fixture_matches_approved_sha256(): void
    {
        $path = base_path('tests/Fixtures/legal/source.lt.md');
        $this->assertFileExists($path);
        $this->assertSame(self::SOURCE_SHA256, hash_file('sha256', $path));
    }

    public function test_lithuanian_legal_array_reconstructs_source_line_by_line(): void
    {
        $source = (string) file_get_contents(base_path('tests/Fixtures/legal/source.lt.md'));
        $expected = array_values(array_filter(
            preg_split('/\R/u', $source) ?: [],
            static fn (string $line): bool => $line !== '' && $line !== '---' && preg_match('/^## \d+\.\s+/', $line) !== 1,
        ));

        $lt = $this->loadLegal('lt');
        $rebuilt = [];
        foreach (array_keys(self::ROUTES) as $docKey) {
            $rebuilt = [...$rebuilt, ...$this->reconstructDocument($lt[$docKey])];
        }

        $this->assertSame($expected, $rebuilt);
    }

    public function test_source_counts_and_english_structure_match_completely(): void
    {
        $source = (string) file_get_contents(base_path('tests/Fixtures/legal/source.lt.md'));
        $lines = preg_split('/\R/u', $source) ?: [];

        $this->assertCount(31, array_filter($lines, static fn (string $l): bool => str_starts_with($l, '#### ')));
        $this->assertCount(86, array_filter($lines, static fn (string $l): bool => preg_match('/^\d+\.\d+\.\s/', $l) === 1));
        $this->assertCount(27, array_filter($lines, static fn (string $l): bool => str_starts_with($l, '|')));

        $lt = $this->loadLegal('lt');
        $en = $this->loadLegal('en');

        $this->assertSame(array_keys($lt), array_keys($en));

        foreach (['lt' => $lt, 'en' => $en] as $locale => $data) {
            $counts = $this->countElements($data);
            $this->assertSame(31, $counts['sections'], "Section count mismatch for {$locale}");
            $this->assertSame(86, $counts['items'], "Item count mismatch for {$locale}");
            $this->assertSame(27, $counts['table_lines'], "Table line count mismatch for {$locale}");
            $this->assertNoRawMarkupInStrings($data, $locale);
        }

        foreach (array_keys(self::ROUTES) as $docKey) {
            $this->assertSameStructure($lt[$docKey], $en[$docKey], $docKey);
        }
    }

    public function test_every_legal_page_renders_all_sections_without_raw_tokens_in_both_locales(): void
    {
        $replacements = [
            ':company' => 'MB Jodian',
            ':code' => '123456789',
            ':address' => 'Vilnius, Lietuva',
            ':date' => '2026-12-21',
        ];
        config([
            'ftdsk.landing.company_name' => $replacements[':company'],
            'ftdsk.landing.company_code' => $replacements[':code'],
            'ftdsk.landing.company_address' => $replacements[':address'],
            'ftdsk.billing.terms_version' => $replacements[':date'],
        ]);

        foreach (['lt', 'en'] as $locale) {
            $data = $this->loadLegal($locale);
            $labels = $data['link_labels'];

            foreach (self::ROUTES as $docKey => $path) {
                $doc = $data[$docKey];
                $response = $this->withHeader('Accept-Language', $locale)->get($path)
                    ->assertOk()
                    ->assertSee('<html lang="'.$locale.'"', false)
                    ->assertSeeText($doc['title'])
                    ->assertSeeText(strtr((string) $doc['date_line'], $replacements));

                $html = (string) $response->getContent();
                $this->assertStringNotContainsString(':company', $html, "{$locale} {$path}");
                $this->assertStringNotContainsString(':code', $html, "{$locale} {$path}");
                $this->assertStringNotContainsString(':address', $html, "{$locale} {$path}");
                $this->assertStringNotContainsString(':date', $html, "{$locale} {$path}");
                $this->assertStringNotContainsString('**', $html, "{$locale} {$path}");
                $this->assertStringNotContainsString('[[b]]', $html, "{$locale} {$path}");
                $this->assertStringNotContainsString('[[/b]]', $html, "{$locale} {$path}");

                if ($locale === 'en') {
                    $response->assertSeeText('This is a translation. If the English and Lithuanian texts differ, the Lithuanian text applies.');
                } else {
                    $response->assertDontSeeText('This is a translation');
                }

                $response->assertDontSeeText($data['draft']);

                foreach ((array) $doc['intro'] as $paragraph) {
                    $response->assertSeeText($this->plainText((string) $paragraph, $replacements));
                }
                $this->assertBlocksVisible($response, (array) $doc['blocks'], $replacements);

                foreach ($doc['sections'] as $section) {
                    $response->assertSee('id="'.$section['number'].'"', false);
                    $response->assertSeeText($section['number'].'. '.$section['title']);
                    $this->assertBlocksVisible($response, (array) $section['blocks'], $replacements);
                }

                if ($docKey === 'tos') {
                    $response->assertSee('<a class="legal__link" href="'.route('report').'">'.$labels['report'].'</a>', false);
                    $response->assertSee('<a class="legal__link" href="'.route('legal.dpa').'">'.$labels['dpa'].'</a>', false);
                    $response->assertSee('<a class="legal__link" href="'.route('legal.privacy').'">'.$labels['privacy'].'</a>', false);
                    $response->assertSee('<strong>', false);
                    $this->assertSame(1, substr_count($html, '<a class="legal__link" href="'.route('legal.dpa').'">'));
                    $this->assertSame(1, substr_count($html, '<a class="legal__link" href="'.route('legal.privacy').'">'));
                    $response->assertSeeText('MB Jodian')->assertSeeText('123456789')->assertSeeText('Vilnius, Lietuva')->assertSeeText('2026-12-21');
                } else {
                    $this->assertSame(0, substr_count($html, '<a class="legal__link" href="'.route('legal.dpa').'">'));
                    $this->assertSame(0, substr_count($html, '<a class="legal__link" href="'.route('legal.privacy').'">'));
                }

                if ($docKey === 'privacy' || $docKey === 'dpa') {
                    $response->assertSee('<a class="legal__link" href="'.route('legal.subprocessors').'">'.$labels['subprocessors'].'</a>', false);
                }
            }
        }
    }

    public function test_draft_notice_follows_terms_version(): void
    {
        config(['ftdsk.billing.terms_version' => 'draft-2026-12']);
        foreach (self::ROUTES as $path) {
            $this->withHeader('Accept-Language', 'lt')->get($path)->assertOk()->assertSeeText('Juodraštis');
            $this->withHeader('Accept-Language', 'en')->get($path)->assertOk()->assertSeeText('Draft');
        }

        config(['ftdsk.billing.terms_version' => '2026-12-21']);
        foreach (self::ROUTES as $path) {
            $this->withHeader('Accept-Language', 'lt')->get($path)->assertOk()->assertDontSeeText('Juodraštis');
            $this->withHeader('Accept-Language', 'en')->get($path)->assertOk()->assertDontSeeText('Draft');
        }
    }

    public function test_replacements_are_escaped_against_html_and_marker_injection(): void
    {
        config([
            'ftdsk.landing.company_name' => '<script>alert(1)</script> [[b]]x[[/b]] ftd.sk/pranesti',
            'ftdsk.landing.company_code' => '<b>123</b>',
            'ftdsk.landing.company_address' => 'A & B',
            'ftdsk.billing.terms_version' => '<i>2026</i>',
        ]);

        $html = (string) $this->get('/salygos')->assertOk()->getContent();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<strong>x</strong>', $html);
        $this->assertStringNotContainsString('<b>123</b>', $html);
        $this->assertStringNotContainsString('<i>2026</i>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringContainsString('&lt;b&gt;123&lt;/b&gt;', $html);
        $this->assertStringContainsString('&lt;i&gt;2026&lt;/i&gt;', $html);
        $this->assertStringContainsString('A &amp; B', $html);
        // 10.1 p. turi vieną nuorodą į /pranesti, o įvestas įmonės vardas nuoroda nevirsta.
        $this->assertSame(1, substr_count($html, '<a class="legal__link" href="'.route('report').'">'));
    }

    public function test_english_numbers_match_lithuanian_and_lithuanian_letters_are_only_in_exceptions(): void
    {
        $lt = $this->loadLegal('lt');
        $en = $this->loadLegal('en');

        foreach (array_keys(self::ROUTES) as $docKey) {
            $this->assertNumbersMatch($lt[$docKey], $en[$docKey], $docKey);
        }

        $enJson = json_encode($en, JSON_UNESCAPED_UNICODE);
        $this->assertIsString($enJson);

        $filtered = str_replace(self::ENGLISH_LT_LETTER_EXCEPTIONS, '', $enJson);
        $this->assertSame(
            0,
            preg_match('/[ąčęėįšųūžĄČĘĖĮŠŲŪŽ]/u', $filtered),
            'Unexpected Lithuanian diacritics found in lang/en/legal.php outside allowlist.',
        );
    }

    /** @return array<string, mixed> */
    private function loadLegal(string $locale): array
    {
        /** @var array<string, mixed> $data */
        $data = require base_path("lang/{$locale}/legal.php");

        return $data;
    }

    /**
     * @param  array<string, mixed>  $doc
     * @return list<string>
     */
    private function reconstructDocument(array $doc): array
    {
        $lines = [
            '### '.$this->decodeBold((string) $doc['title']),
            $this->decodeBold((string) $doc['date_line']),
        ];

        foreach ((array) $doc['intro'] as $paragraph) {
            $lines[] = $this->decodeBold((string) $paragraph);
        }

        $lines = [...$lines, ...$this->reconstructBlocks((array) $doc['blocks'])];

        foreach ((array) $doc['sections'] as $section) {
            $lines[] = '#### '.$section['number'].'. '.$this->decodeBold((string) $section['title']);
            $lines = [...$lines, ...$this->reconstructBlocks((array) $section['blocks'])];
        }

        return $lines;
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @return list<string>
     */
    private function reconstructBlocks(array $blocks): array
    {
        $lines = [];
        foreach ($blocks as $block) {
            $type = $block['type'];
            if ($type === 'paragraph') {
                $lines[] = $this->decodeBold((string) $block['text']);
            } elseif ($type === 'item') {
                $lines[] = $block['number'].'. '.$this->decodeBold((string) $block['text']);
                foreach ((array) ($block['subitems'] ?? []) as $subitem) {
                    $lines[] = $subitem['label'].') '.$this->decodeBold((string) $subitem['text']);
                }
            } elseif ($type === 'list') {
                foreach ((array) $block['items'] as $item) {
                    $lines[] = '- '.$this->decodeBold((string) $item);
                }
            } elseif ($type === 'table') {
                $headers = (array) $block['headers'];
                $lines[] = '| '.implode(' | ', array_map($this->decodeBold(...), $headers)).' |';
                $lines[] = '|'.str_repeat('---|', count($headers));
                foreach ((array) $block['rows'] as $row) {
                    $lines[] = '| '.implode(' | ', array_map($this->decodeBold(...), (array) $row)).' |';
                }
            }
        }

        return $lines;
    }

    private function decodeBold(string $text): string
    {
        return str_replace(['[[b]]', '[[/b]]'], '**', $text);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{sections: int, items: int, table_lines: int}
     */
    private function countElements(array $data): array
    {
        $sections = 0;
        $items = 0;
        $tableLines = 0;

        $walkBlocks = static function (array $blocks) use (&$items, &$tableLines): void {
            foreach ($blocks as $block) {
                if ($block['type'] === 'item') {
                    $items++;
                } elseif ($block['type'] === 'table') {
                    $tableLines += 2 + count((array) $block['rows']);
                }
            }
        };

        foreach (array_keys(self::ROUTES) as $docKey) {
            $doc = $data[$docKey];
            $walkBlocks((array) $doc['blocks']);
            foreach ((array) $doc['sections'] as $section) {
                $sections++;
                $walkBlocks((array) $section['blocks']);
            }
        }

        return ['sections' => $sections, 'items' => $items, 'table_lines' => $tableLines];
    }

    private function assertNoRawMarkupInStrings(mixed $value, string $path): void
    {
        if (is_array($value)) {
            foreach ($value as $k => $v) {
                $this->assertNoRawMarkupInStrings($v, "{$path}.{$k}");
            }

            return;
        }

        if (! is_string($value)) {
            return;
        }

        $this->assertStringNotContainsString('**', $value, "Markdown bold found at {$path}");
        $this->assertStringNotContainsString('<', $value, "HTML angle bracket found at {$path}");
        $this->assertStringNotContainsString('>', $value, "HTML angle bracket found at {$path}");
        $this->assertSame(
            substr_count($value, '[[b]]'),
            substr_count($value, '[[/b]]'),
            "Unbalanced bold markers at {$path}",
        );
    }

    private function assertSameStructure(mixed $lt, mixed $en, string $path): void
    {
        if (is_string($lt) && is_string($en)) {
            $this->assertSame(substr_count($lt, '[[b]]'), substr_count($en, '[[b]]'), "Bold count mismatch at {$path}");
            foreach ([':company', ':code', ':address', ':date'] as $placeholder) {
                $this->assertSame(
                    substr_count($lt, $placeholder),
                    substr_count($en, $placeholder),
                    "Placeholder {$placeholder} mismatch at {$path}",
                );
            }

            return;
        }

        $this->assertIsArray($lt, "Expected array at {$path} (lt)");
        $this->assertIsArray($en, "Expected array at {$path} (en)");
        $this->assertSame(array_keys($lt), array_keys($en), "Keys mismatch at {$path}");

        foreach ($lt as $key => $value) {
            if (in_array($key, ['type', 'number', 'label'], true)) {
                $this->assertSame($value, $en[$key], "Structural field {$key} mismatch at {$path}");
            } else {
                $this->assertSameStructure($value, $en[$key], "{$path}.{$key}");
            }
        }
    }

    private function assertNumbersMatch(mixed $lt, mixed $en, string $path): void
    {
        if (is_string($lt) && is_string($en)) {
            preg_match_all('/\d+/', $lt, $ltNumbers);
            preg_match_all('/\d+/', $en, $enNumbers);
            $a = $ltNumbers[0];
            $b = $enNumbers[0];
            sort($a);
            sort($b);
            $this->assertSame($a, $b, "Numbers mismatch at {$path}: LT=".implode(',', $ltNumbers[0]).' EN='.implode(',', $enNumbers[0]));

            return;
        }

        $this->assertIsArray($lt);
        $this->assertIsArray($en);
        foreach ($lt as $key => $value) {
            $this->assertNumbersMatch($value, $en[$key], "{$path}.{$key}");
        }
    }

    /**
     * @param  TestResponse<Response>  $response
     * @param  list<array<string, mixed>>  $blocks
     * @param  array<string, string>  $replacements
     */
    private function assertBlocksVisible(TestResponse $response, array $blocks, array $replacements): void
    {
        foreach ($blocks as $block) {
            $type = $block['type'];
            if ($type === 'paragraph') {
                $response->assertSeeText($this->plainText((string) $block['text'], $replacements));
            } elseif ($type === 'item') {
                $response->assertSeeText($block['number'].'.');
                $response->assertSeeText($this->plainText((string) $block['text'], $replacements));
                foreach ((array) ($block['subitems'] ?? []) as $subitem) {
                    $response->assertSeeText($subitem['label'].')');
                    $response->assertSeeText($this->plainText((string) $subitem['text'], $replacements));
                }
            } elseif ($type === 'list') {
                foreach ((array) $block['items'] as $item) {
                    $response->assertSeeText($this->plainText((string) $item, $replacements));
                }
            } elseif ($type === 'table') {
                foreach ((array) $block['headers'] as $header) {
                    $response->assertSeeText($this->plainText((string) $header, $replacements));
                }
                foreach ((array) $block['rows'] as $row) {
                    foreach ((array) $row as $cell) {
                        $response->assertSeeText($this->plainText((string) $cell, $replacements));
                    }
                }
            }
        }
    }

    /**
     * @param  array<string, string>  $replacements
     */
    private function plainText(string $text, array $replacements): string
    {
        return str_replace(['[[b]]', '[[/b]]'], '', strtr($text, $replacements));
    }
}
