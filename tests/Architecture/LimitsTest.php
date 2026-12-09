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

    /**
     * Failai, kuriuose „max_file_bytes“ ir kt. – paskyros stulpelio ar žurnalo rakto vardas, ne config skaitymas (LIM3):
     * administratoriaus sąlygų forma rašo stulpelius, ActionLog leidžia juos kaip meta raktus. Config raktų („ftdsk.…“) tikrinimai
     * jiems galioja kaip ir visiems.
     */
    private const COLUMN_NAME_FILES = [
        'app/Admin/Http/Controllers/AccountController.php',
        'app/Admin/Http/Controllers/ChangeAccountTermsController.php',
        'app/Services/ActionLog.php',
    ];

    public function test_the_limit_keys_are_read_only_by_limits(): void
    {
        $violations = [];
        foreach ($this->phpFiles(['app', 'routes', 'resources', 'database']) as $file) {
            if ($file === self::ONLY_READER) {
                continue;
            }
            $code = $this->codeWithoutComments($file);

            // Visas „ftdsk.quota“ masyvas arba raktas su tašku (ne „ftdsk.quota_exceeded“ ir panašūs vertimų raktai).
            foreach (self::KEYS as $key) {
                if (preg_match('/'.preg_quote($key, '/').'(?![A-Za-z_])/', $code) === 1) {
                    $violations[] = "$file: $key";
                }
            }

            // Tas pats raktas be priekyje esančio „ftdsk.“ (Arr::get(config('ftdsk'), 'quota.free_bytes'), data_get).
            if (preg_match('/quota\.free_|upload\.max_file_bytes|device\.max_per_account/', $code) === 1) {
                $violations[] = "$file: sudėtinis raktas be Limits";
            }

            // config('ftdsk.upload') ar config('ftdsk')['upload'] su vėliau paimtu max_file_bytes taip pat apeitų Limits.
            // Paskyros stulpelių vardai jos modelyje (casts), migracijose ir COLUMN_NAME_FILES – ne skaitymas.
            $isColumnDefinition = $file === 'app/Models/Account.php' || str_starts_with($file, 'database/migrations/') || in_array($file, self::COLUMN_NAME_FILES, true);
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
