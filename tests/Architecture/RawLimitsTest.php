<?php

namespace Tests\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * RAW ribą sako tik App\Support\Limits (D-326, D-352): kitur nei config rakto, nei paskyros stulpelio neskaitome.
 */
class RawLimitsTest extends TestCase
{
    public function test_the_raw_quota_is_read_only_by_limits(): void
    {
        $violations = [];
        $app = dirname(__DIR__, 2).'/app';

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($app, FilesystemIterator::SKIP_DOTS)) as $info) {
            $file = 'app'.substr($info->getPathname(), strlen($app));

            if ($file === 'app/Support/Limits.php') {
                continue;
            }

            $code = (string) file_get_contents($info->getPathname());

            // Modelis aprašo tik stulpelį (casts ir phpdoc).
            if ($file === 'app/Models/Account.php') {
                $code = str_replace(["'raw_quota_bytes' => 'integer'", '$raw_quota_bytes'], '', $code);
            }

            if (preg_match('/raw\.quota_bytes|raw_quota_bytes/', $code) === 1) {
                $violations[] = $file;
            }
        }

        $this->assertSame([], $violations, 'RAW ribą skaitykite per App\\Support\\Limits.');
    }
}
