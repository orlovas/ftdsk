<?php

namespace Tests\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Kalbų sąrašą ir kalbos parinkimą žino tik App\Support\Locales (LOC1): kitur kode, maršrutuose ir šablonuose kalbos kodų
 * („lt“, „en“) ir jų palyginimų nėra, kitaip trečia kalba reikštų paiešką po visą projektą. Pagalbiniai metodai kaip
 * ActionLogTest; ArchitectureTest nekeičiame (15 taisyklė).
 */
class LocalesTest extends TestCase
{
    private const ONLY_READER = 'app/Support/Locales.php';

    public function test_language_codes_are_written_only_in_config_and_locales(): void
    {
        $violations = [];

        foreach ($this->files(['app', 'routes', 'resources/views', 'database/factories', 'database/seeders']) as $file) {
            $code = $this->code($file);

            // Šablonų, kuriais kalba rašoma ne kalbos kodu, o kalbos pavadinimu (Str::slug(..., language: 'lt')), čia nėra:
            // slug'o transliteracija nuo sąsajos kalbos nepriklauso.
            $code = str_replace("language: 'lt'", '', $code);

            if (preg_match('/[\'"](lt|en)[\'"]/', $code) === 1) {
                $violations[] = "$file: kalbos kodas";
            }

            if ($file !== self::ONLY_READER && preg_match('/ftdsk\.locales|[\'"]locales[\'"]/', $code) === 1) {
                $violations[] = "$file: kalbų sąrašas ne per Locales";
            }
        }

        $this->assertSame([], $violations, 'Kalbos kodai – tik config/ftdsk.php (locales) ir '.self::ONLY_READER.'.');
    }

    /**
     * @param  list<string>  $directories
     * @return list<string>
     */
    private function files(array $directories): array
    {
        $files = [];
        foreach ($directories as $directory) {
            if (! is_dir($this->repoPath($directory))) {
                continue;
            }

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

    private function code(string $file): string
    {
        $source = (string) file_get_contents($this->repoPath($file));

        // Šablonas: be jo komentarų, PHP kodas – be komentarų per žetonus.
        if (str_ends_with($file, '.blade.php')) {
            return (string) preg_replace('/\{\{--.*?--\}\}/s', '', $source);
        }

        $code = '';
        foreach (token_get_all($source) as $token) {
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
