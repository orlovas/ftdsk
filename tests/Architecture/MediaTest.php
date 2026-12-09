<?php

namespace Tests\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Medijos tipai (MED1): kas priklauso nuo failo tipo, gyvena tik app/Media (ir jos klasėse), o config ftdsk.media
 * skaito tik registras. Taip naujas tipas nereikalauja keisti įkėlimo, ZIP ar saugyklos kodo.
 * Pagalbiniai metodai kaip LimitsTest; ArchitectureTest nekeičiame (15 taisyklė).
 */
class MediaTest extends TestCase
{
    /** Failai, kuriems leista kalbėti apie nuotraukos parašą ir libvips variantus. */
    private const IMAGE_ONLY = [
        'app/Processing/Signature.php' => ['Signature'],
        'app/Processing/PreviewRenderer.php' => ['PreviewRenderer'],
        'app/Media/ImageHandler.php' => ['Signature', 'PreviewRenderer'],
        'app/Providers/AppServiceProvider.php' => ['PreviewRenderer'],
    ];

    public function test_image_specific_classes_are_used_only_by_the_image_handler(): void
    {
        $violations = [];

        foreach ($this->phpFiles('app') as $file) {
            $code = $this->codeWithoutComments($file);

            foreach (['Signature', 'PreviewRenderer'] as $class) {
                if ($this->mentions($code, $class) && ! in_array($class, self::IMAGE_ONLY[$file] ?? [], true)) {
                    $violations[] = "$file: $class";
                }
            }
        }

        $this->assertSame([], $violations, 'Tipui būdingas kodas – tik per MediaHandler (app/Media).');
    }

    public function test_only_the_registry_binding_reads_the_media_config_and_the_old_keys_are_gone(): void
    {
        $violations = [];

        foreach ([...$this->phpFiles('app'), ...$this->phpFiles('routes'), ...$this->phpFiles('resources')] as $file) {
            $code = $this->codeWithoutComments($file);

            if ($file !== 'app/Providers/AppServiceProvider.php' && str_contains($code, 'ftdsk.media')) {
                $violations[] = "$file: ftdsk.media";
            }

            if (preg_match('/upload\.extensions|download\.content_types/', $code) === 1) {
                $violations[] = "$file: senas raktas";
            }
        }

        $this->assertSame([], $violations, 'Tipus skaito MediaRegistry; kiti klausia jo.');
    }

    /**
     * Failas mini App\Processing klasę: pilnu vardu arba trumpu (tik to paties vardų srities faile). Svetimas vardų
     * srities segmentas (pvz., Aws\Signature\…) – ne ta klasė.
     */
    private function mentions(string $code, string $class): bool
    {
        if (preg_match('/App\\\\Processing\\\\'.$class.'\b/', $code) === 1) {
            return true;
        }

        return preg_match('/namespace\s+App\\\\Processing\s*;/', $code) === 1 && preg_match('/\b'.$class.'\b/', $code) === 1;
    }

    /**
     * @return list<string>
     */
    private function phpFiles(string $directory): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->repoPath($directory), FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $info) {
            if ($info->isFile() && str_ends_with($info->getFilename(), '.php')) {
                $files[] = ltrim(substr($info->getPathname(), strlen($this->repoPath(''))), '/');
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
