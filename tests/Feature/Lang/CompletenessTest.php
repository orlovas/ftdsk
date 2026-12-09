<?php

namespace Tests\Feature\Lang;

use Tests\TestCase;

/**
 * LOC3: lang/lt ir lang/en raktų pilnumas ir vietos žymių (:placeholder) atitikimas.
 */
class CompletenessTest extends TestCase
{
    /**
     * Failai, kurie nėra verčiami į kitas kalbas:
     * admin.php — админка только для оператора (план качества).
     */
    private const array NON_TRANSLATED_FILES = [
        'admin.php',
    ];

    /**
     * Failai, kurie kol kas yra tik lang/lt/ (juodraštis, LOC2/LIM5 išvers). Sąrašas gali tik mažėti:
     * atsiradus lang/en/ failui, įrašą būtina pašalinti – tada jo raktai tikrinami kaip visi kiti.
     */
    private const array LT_ONLY_FILES = [
        'plan.php',
        'register.php',
    ];

    public function test_language_files_match_and_keys_are_complete(): void
    {
        $ltFiles = $this->phpFiles(lang_path('lt'));
        $enFiles = $this->phpFiles(lang_path('en'));

        $expectedEnFiles = array_values(array_diff($ltFiles, self::NON_TRANSLATED_FILES, self::LT_ONLY_FILES));

        $translatedLtOnly = array_values(array_intersect(self::LT_ONLY_FILES, $enFiles));
        $this->assertSame([], $translatedLtOnly, 'LT_ONLY_FILES įrašas jau išverstas lang/en – pašalinkite: '.implode(', ', $translatedLtOnly));

        $staleLtOnly = array_values(array_diff(self::LT_ONLY_FILES, $ltFiles));
        $this->assertSame([], $staleLtOnly, 'LT_ONLY_FILES įrašo nėra lang/lt – pašalinkite: '.implode(', ', $staleLtOnly));

        $missingEnFiles = array_values(array_diff($expectedEnFiles, $enFiles));
        $this->assertSame([], $missingEnFiles, 'Trūksta angliškų vertimų failų: '.implode(', ', $missingEnFiles));

        $extraEnFiles = array_values(array_diff($enFiles, $ltFiles));
        $this->assertSame([], $extraEnFiles, 'lang/en turi failų, kurių nėra lang/lt: '.implode(', ', $extraEnFiles));

        $ltKeys = [];
        $enKeys = [];

        foreach ($enFiles as $file) {
            $prefix = basename($file, '.php');
            /** @var array<array-key, mixed> $ltData */
            $ltData = require lang_path('lt/'.$file);
            /** @var array<array-key, mixed> $enData */
            $enData = require lang_path('en/'.$file);

            $ltKeys += $this->flatten($ltData, $prefix);
            $enKeys += $this->flatten($enData, $prefix);
        }

        $extraInEn = array_keys(array_diff_key($enKeys, $ltKeys));
        $this->assertSame([], $extraInEn, 'lang/en turi raktų, kurių nėra lang/lt: '.implode(', ', $extraInEn));

        /** @var list<string> $untranslated */
        $untranslated = require __DIR__.'/untranslated.php';
        $this->assertSame(array_values(array_unique($untranslated)), $untranslated, 'untranslated.php turi pasikartojančių įrašų.');

        $missingInEn = [];
        foreach (array_keys($ltKeys) as $key) {
            if (! array_key_exists($key, $enKeys) && ! $this->matchesAnyPattern($key, $untranslated)) {
                $missingInEn[] = $key;
            }
        }
        $this->assertSame([], $missingInEn, 'Trūksta raktų lang/en (išverskite arba įrašykite į untranslated.php): '.implode(', ', $missingInEn));

        foreach ($untranslated as $pattern) {
            $matchedLt = array_filter(array_keys($ltKeys), fn (string $k): bool => $this->keyMatchesPattern($k, $pattern));
            $this->assertNotEmpty($matchedLt, "Įrašas '{$pattern}' iš untranslated.php neatitinka nė vieno rakto lang/lt – pašalinkite.");

            $alreadyInEn = array_values(array_filter(array_keys($enKeys), fn (string $k): bool => $this->keyMatchesPattern($k, $pattern)));
            $this->assertSame(
                [],
                $alreadyInEn,
                "Įrašas '{$pattern}' iš untranslated.php apima jau išverstus raktus (".implode(', ', $alreadyInEn).') – sumažinkite arba pašalinkite.'
            );
        }
    }

    public function test_placeholders_match_between_lt_and_en(): void
    {
        $enFiles = $this->phpFiles(lang_path('en'));
        $mismatches = [];

        foreach ($enFiles as $file) {
            $prefix = basename($file, '.php');
            /** @var array<array-key, mixed> $ltData */
            $ltData = require lang_path('lt/'.$file);
            /** @var array<array-key, mixed> $enData */
            $enData = require lang_path('en/'.$file);

            $ltKeys = $this->flatten($ltData, $prefix);
            $enKeys = $this->flatten($enData, $prefix);

            foreach (array_intersect_key($ltKeys, $enKeys) as $key => $ltValue) {
                $ltPlaceholders = $this->placeholders($ltValue);
                $enPlaceholders = $this->placeholders($enKeys[$key]);

                if ($ltPlaceholders !== $enPlaceholders) {
                    $mismatches[$key] = [
                        'lt' => $ltPlaceholders,
                        'en' => $enPlaceholders,
                    ];
                }
            }
        }

        $this->assertSame([], $mismatches, 'Nesutampa vietos žymės (:placeholder) tarp lang/lt ir lang/en.');
    }

    /**
     * @return list<string>
     */
    private function phpFiles(string $dir): array
    {
        $entries = scandir($dir);
        $this->assertIsArray($entries);

        $files = array_values(array_filter(
            $entries,
            fn (string $name): bool => str_ends_with($name, '.php') && is_file($dir.'/'.$name)
        ));
        sort($files);

        return $files;
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<string, string>
     */
    private function flatten(array $data, string $prefix): array
    {
        $flat = [];

        foreach ($data as $key => $value) {
            $full = $prefix.'.'.$key;
            if (is_array($value)) {
                if ($value === []) {
                    $flat[$full] = '';
                } else {
                    $flat += $this->flatten($value, $full);
                }
            } else {
                $flat[$full] = is_scalar($value) ? (string) $value : '';
            }
        }

        return $flat;
    }

    /**
     * @param  list<string>  $patterns
     */
    private function matchesAnyPattern(string $key, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if ($this->keyMatchesPattern($key, $pattern)) {
                return true;
            }
        }

        return false;
    }

    private function keyMatchesPattern(string $key, string $pattern): bool
    {
        if (str_ends_with($pattern, '.*')) {
            return str_starts_with($key, substr($pattern, 0, -1));
        }

        return $key === $pattern;
    }

    /**
     * @return list<string>
     */
    private function placeholders(string $text): array
    {
        preg_match_all('/(?<![a-z0-9]):[a-z_][a-z0-9_]*/i', $text, $matches);
        $unique = array_values(array_unique($matches[0]));
        sort($unique);

        return $unique;
    }
}
