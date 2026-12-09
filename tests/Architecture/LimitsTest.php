<?php

namespace Tests\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Paskyros limitus (D-326) sako tik App\Support\Limits: tarifo skaičiai iš config ir paskyros stulpelių. Kitur skaityti
 * tuos config raktus – tai apeiti paskyros ribą (sutartą su fotografu), todėl čia mašina tai sustabdo.
 * Pagalbiniai metodai kaip ActionLogTest; ArchitectureTest nekeičiame (15 taisyklė).
 */
class LimitsTest extends TestCase
{
    private const ONLY_READER = 'app/Support/Limits.php';

    /** Raktai, kurie turi paskyros pakaitalą. */
    private const KEYS = [
        'ftdsk.quota',
        'ftdsk.upload.max_file_bytes',
        'ftdsk.device.max_per_account',
    ];

    public function test_the_limit_keys_are_read_only_by_limits(): void
    {
        $violations = [];
        foreach ($this->phpFiles(['app', 'routes', 'resources', 'database']) as $file) {
            if ($file === self::ONLY_READER) {
                continue;
            }
            $code = $this->codeWithoutComments($file);

            foreach (self::KEYS as $key) {
                if (str_contains($code, $key)) {
                    $violations[] = "$file: $key";
                }
            }

            // config('ftdsk.upload') ar config('ftdsk')['upload'] su vėliau paimtu max_file_bytes taip pat apeitų Limits.
            // Paskyros stulpelių vardai modelyje (casts) ir migracijoje – ne skaitymas.
            $isColumnDefinition = str_starts_with($file, 'app/Models/') || str_starts_with($file, 'database/');
            if (! $isColumnDefinition && preg_match('/[\'"](max_file_bytes|max_per_account|free_bytes|free_tolerance_bytes)[\'"]/', $code) === 1) {
                $violations[] = "$file: skaičius be Limits";
            }
        }

        $this->assertSame([], $violations, 'Ribos – tik per '.self::ONLY_READER.'.');
    }

    /**
     * @param  list<string>  $directories
     * @return list<string>
     */
    private function phpFiles(array $directories): array
    {
        $files = [];
        foreach ($directories as $directory) {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($this->repoPath($directory), FilesystemIterator::SKIP_DOTS),
            );
            foreach ($iterator as $info) {
                if ($info->isFile() && str_ends_with($info->getFilename(), '.php')) {
                    $files[] = ltrim(substr($info->getPathname(), strlen($this->repoPath(''))), '/');
                }
            }
        }
        sort($files);

        return $files;
    }

    private function repoPath(string $relative): string
    {
        return dirname(__DIR__, 2).'/'.$relative;
    }

    private function codeWithoutComments(string $file): string
    {
        $code = '';
        foreach (token_get_all((string) file_get_contents($this->repoPath($file))) as $token) {
            if (is_array($token)) {
                if (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }
                $code .= $token[1];
            } else {
                $code .= $token;
            }
        }

        return $code;
    }
}
