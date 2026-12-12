<?php

namespace Tests\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

require_once dirname(__DIR__).'/ci/mutation.php';

/**
 * T5: kiekvienas CLAUDE.md raudonos zonos failas (be maršrutų) ir app/Zip patenka į Infection šaltinius.
 * Kai prie raudonos zonos pridedamas naujas failas (pvz., RawTransitions), jis privalo atsirasti sąraše automatiškai.
 */
class MutationSourcesTest extends TestCase
{
    public function test_every_non_route_red_zone_file_and_zip_file_is_in_mutation_sources(): void
    {
        $sources = mutationSourceFiles($this->repoPath(''));
        $this->assertNotSame([], $sources);
        $this->assertSame($sources, array_values(array_unique($sources)), 'Infection šaltiniuose yra dublikatų.');

        foreach ($this->redZoneFilesFromClaude() as $redFile) {
            if (str_starts_with($redFile, 'routes/')) {
                $this->assertNotContains($redFile, $sources, 'Maršrutų failai neturi būti mutuojami.');

                continue;
            }

            $this->assertContains(
                $redFile,
                $sources,
                "Raudonos zonos failas {$redFile} neįtrauktas į Infection šaltinius.",
            );
        }

        foreach ($this->zipPhpFiles() as $zipFile) {
            $this->assertContains(
                $zipFile,
                $sources,
                "ZIP failas {$zipFile} neįtrauktas į Infection šaltinius.",
            );
        }
    }

    public function test_all_mutation_sources_exist_and_live_inside_infection_directories(): void
    {
        $config = $this->infectionConfig();
        $directories = $config['source']['directories'] ?? [];
        $this->assertIsArray($directories);
        $this->assertNotSame([], $directories);

        foreach (mutationSourceFiles($this->repoPath('')) as $source) {
            $this->assertFileExists($this->repoPath($source));

            $inside = array_any(
                $directories,
                static fn (string $dir): bool => str_starts_with($source, rtrim($dir, '/').'/'),
            );
            $this->assertTrue($inside, "Šaltinis {$source} nepriklauso infection.json5 source.directories.");
        }
    }

    public function test_infection_config_enforces_feature_architecture_suite_and_min_msi_floor(): void
    {
        $config = $this->infectionConfig();

        $this->assertSame('phpunit', $config['testFramework'] ?? null);
        $extraArgs = (string) ($config['testFrameworkExtraArgs'] ?? '');
        $this->assertStringContainsString('--testsuite=Feature,Architecture', $extraArgs);

        $minMsi = $config['minMsi'] ?? null;
        $this->assertIsInt($minMsi, 'minMsi turi būti sveikasis skaičius (floor).');
        $this->assertGreaterThanOrEqual(1, $minMsi);
    }

    public function test_mutation_ci_helper_self_test_passes(): void
    {
        runMutationSelfTest($this->repoPath(''));
        $this->addToAssertionCount(1);
    }

    /**
     * @return array<string, mixed>
     */
    private function infectionConfig(): array
    {
        $raw = (string) file_get_contents($this->repoPath('infection.json5'));
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($decoded);

        return $decoded;
    }

    /**
     * @return list<string>
     */
    private function redZoneFilesFromClaude(): array
    {
        $files = [];
        $inside = false;

        foreach (file($this->repoPath('CLAUDE.md'), FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            if (str_starts_with($line, '#')) {
                $inside = str_starts_with($line, '### Raudona zona');

                continue;
            }

            if ($inside && preg_match('/^- `([^`]+)`/', $line, $found) === 1) {
                $files[] = $found[1];
            }
        }

        return $files;
    }

    /**
     * @return list<string>
     */
    private function zipPhpFiles(): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->repoPath('app/Zip'), FilesystemIterator::SKIP_DOTS),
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
        return rtrim(dirname(__DIR__, 2).'/'.$relative, '/').($relative === '' ? '/' : '');
    }
}
