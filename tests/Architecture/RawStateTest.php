<?php

namespace Tests\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * RAW būsena keičiama vienoje vietoje (Q-106). Čia tikrinama, kad uploaded_at rašo tik App\Services\RawTransitions, o
 * pats jis neliečia nuotraukų: ArchitectureTest jam leidžia deleted_at, ir ši išimtis skirta tik RAW eilutėms.
 */
class RawStateTest extends TestCase
{
    private const OWNER = 'app/Services/RawTransitions.php';

    /** Modelis aprašo tik stulpelio tipą ('uploaded_at' => 'datetime'), nieko nerašo. */
    private const MODEL = 'app/Models/RawFile.php';

    public function test_raw_transitions_never_touches_photos(): void
    {
        $code = (string) file_get_contents(dirname(__DIR__, 2).'/'.self::OWNER);

        $this->assertDoesNotMatchRegularExpression('/\bPhoto\b|\bphotos\b|PhotoTransitions/', $code);
    }

    public function test_uploaded_at_is_written_only_by_raw_transitions(): void
    {
        $violations = [];
        $app = dirname(__DIR__, 2).'/app';

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($app, FilesystemIterator::SKIP_DOTS)) as $info) {
            $file = 'app'.substr($info->getPathname(), strlen($app));

            $code = (string) file_get_contents($info->getPathname());

            if ($file === self::MODEL) {
                $code = str_replace("'uploaded_at' => 'datetime'", '', $code);
            }

            if ($file !== self::OWNER && preg_match('/->uploaded_at\s*=(?!=)|[\'"]uploaded_at[\'"]\s*=>/', $code) === 1) {
                $violations[] = $file;
            }
        }

        $this->assertSame([], $violations, 'uploaded_at rašo tik '.self::OWNER.'.');
        $this->assertFileExists(dirname(__DIR__, 2).'/'.self::OWNER);
    }
}
