<?php

namespace Tests\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * K2: draudimas kopijuoti ilgus kodo gabalus tarp app/ failų (8 reikšmingų eilučių slenkantis langas).
 */
class DuplicationTest extends TestCase
{
    private const WINDOW_SIZE = 8;

    /** @var list<string> */
    private const SKIPPED_BRACKET_LINES = ['{', '}', ')', '];'];

    public function test_app_has_no_duplicate_eight_line_windows(): void
    {
        $sources = [];
        foreach ($this->appPhpFiles() as $relativePath) {
            $sources[$relativePath] = (string) file_get_contents($this->repoPath($relativePath));
        }

        $duplicates = $this->findDuplicateWindows($sources, self::WINDOW_SIZE);

        $this->assertSame(
            [],
            $duplicates,
            "Rasti pasikartojantys >= 8 reikšmingų eilučių kodo langai:\n".implode("\n", $duplicates),
        );
    }

    public function test_duplication_detector_catches_duplicates_and_ignores_boilerplate(): void
    {
        $duplicateSources = [
            'a.php' => implode("\n", [
                '<?php',
                'namespace App\\A;',
                'use App\\Models\\Album;',
                '// komentaras',
                '/* blokas',
                ' * vidus',
                ' */',
                '{',
                '    $a   =   1;',
                '',
                '    $b = 2;',
                '    # dar komentaras',
                '    $c = 3;',
                '    $d = 4;',
                '    $e = 5;',
                '    $f = 6;',
                '    $g = 7;',
                '    $h = 8;',
                '};',
            ]),
            'b.php' => implode("\n", [
                '<?php',
                'namespace App\\B;',
                'use App\\Models\\Photo;',
                '    $a = 1;',
                '    $b   = 2;',
                '    )',
                '    ];',
                '    $c = 3;',
                '    $d = 4;',
                '    $e = 5;',
                '    $f = 6;',
                '    $g = 7;',
                '    $h = 8;',
            ]),
        ];

        $this->assertSame(
            ['a.php:9 <-> b.php:4'],
            $this->findDuplicateWindows($duplicateSources, self::WINDOW_SIZE),
        );

        $sevenLineSources = [
            'a.php' => implode("\n", [
                '$a = 1;',
                '$b = 2;',
                '$c = 3;',
                '$d = 4;',
                '$e = 5;',
                '$f = 6;',
                '$g = 7;',
            ]),
            'b.php' => implode("\n", [
                '$a = 1;',
                '$b = 2;',
                '$c = 3;',
                '$d = 4;',
                '$e = 5;',
                '$f = 6;',
                '$g = 7;',
            ]),
        ];

        $this->assertSame([], $this->findDuplicateWindows($sevenLineSources, self::WINDOW_SIZE));
    }

    /**
     * @param  array<string, string>  $sources  path => PHP source
     * @return list<string>
     */
    private function findDuplicateWindows(array $sources, int $windowSize): array
    {
        $seen = [];
        $duplicates = [];

        foreach ($sources as $path => $content) {
            $significant = $this->significantLines($content);
            $count = count($significant);

            for ($i = 0; $i <= $count - $windowSize; $i++) {
                $chunk = array_slice($significant, $i, $windowSize);
                $hash = sha1(implode("\n", array_column($chunk, 'text')));
                $location = $path.':'.$chunk[0]['line'];

                if (isset($seen[$hash])) {
                    $duplicates[] = $seen[$hash].' <-> '.$location;
                } else {
                    $seen[$hash] = $location;
                }
            }
        }

        return $duplicates;
    }

    /**
     * @return list<array{line: int, text: string}>
     */
    private function significantLines(string $content): array
    {
        $result = [];
        $lines = preg_split('/\R/', $content) ?: [];

        foreach ($lines as $index => $rawLine) {
            $normalized = $this->normalizeLine($rawLine);
            if ($normalized === null) {
                continue;
            }

            $result[] = ['line' => $index + 1, 'text' => $normalized];
        }

        return $result;
    }

    private function normalizeLine(string $line): ?string
    {
        $normalized = preg_replace('/\s+/', ' ', trim($line)) ?? '';

        if ($normalized === '') {
            return null;
        }

        foreach (['//', '#', '*', '/*'] as $commentPrefix) {
            if (str_starts_with($normalized, $commentPrefix)) {
                return null;
            }
        }

        if (preg_match('/^use\s+.+;$/', $normalized) === 1) {
            return null;
        }

        if (in_array($normalized, self::SKIPPED_BRACKET_LINES, true)) {
            return null;
        }

        return $normalized;
    }

    private function repoPath(string $relative): string
    {
        return dirname(__DIR__, 2).'/'.$relative;
    }

    /**
     * @return list<string>
     */
    private function appPhpFiles(): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->repoPath('app'), FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $info) {
            if ($info->isFile() && str_ends_with($info->getFilename(), '.php')) {
                $files[] = ltrim(substr($info->getPathname(), strlen($this->repoPath(''))), '/');
            }
        }

        sort($files);

        return $files;
    }
}
