<?php

namespace Tests\Architecture;

use ColinODell\Json5\Json5Decoder;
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
    private const MIN_MSI_FLOOR = 74;

    private const KNOWN_RISKY_TEST_EXCLUDE = '--exclude-filter=test_every_reserved_slug_fails_with_reserved_message';

    public function test_every_non_route_red_zone_file_and_zip_file_is_in_mutation_sources(): void
    {
        $sources = mutationSourceFiles($this->repoPath(''));
        $this->assertNotSame([], $sources);
        $this->assertSame($sources, array_values(array_unique($sources)), 'Infection šaltiniuose yra dublikatų.');

        $redZone = redZoneFiles($this->repoPath(''));
        $this->assertNotSame([], $redZone);

        foreach ($redZone as $redFile) {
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

        $zipRoot = $this->repoPath('app/Zip');
        $zipIterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($zipRoot, FilesystemIterator::SKIP_DOTS));
        foreach ($zipIterator as $info) {
            if ($info->isFile() && str_ends_with($info->getFilename(), '.php')) {
                $relative = ltrim(substr($info->getPathname(), strlen($this->repoPath(''))), '/');
                $this->assertContains($relative, $sources, "ZIP failas {$relative} neįtrauktas į Infection šaltinius.");
            }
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
        $extraArgs = trim((string) ($config['testFrameworkExtraArgs'] ?? ''));
        $this->assertContains(
            $extraArgs,
            [
                '--testsuite=Feature,Architecture',
                '--testsuite=Feature,Architecture '.self::KNOWN_RISKY_TEST_EXCLUDE,
            ],
            'testFrameworkExtraArgs negali tyliai atjungti testų per --filter ar papildomą --exclude-filter.',
        );

        $minMsi = $config['minMsi'] ?? null;
        $this->assertIsInt($minMsi, 'minMsi turi būti sveikasis skaičius (floor).');
        $this->assertGreaterThanOrEqual(self::MIN_MSI_FLOOR, $minMsi, 'minMsi slenkstis gali tik kilti.');
    }

    public function test_mutation_workflow_runs_on_schedule_and_fails_on_git_diff_error(): void
    {
        $workflow = (string) file_get_contents($this->repoPath('.github/workflows/mutation.yml'));

        $this->assertMatchesRegularExpression('/^\s*workflow_dispatch:/m', $workflow);
        $this->assertMatchesRegularExpression('/^\s*schedule:/m', $workflow);
        $this->assertMatchesRegularExpression('/^\s*pull_request:/m', $workflow);
        $this->assertMatchesRegularExpression('/set\s+-[^\n]*o\s+pipefail[^\n]*\n[^\n]*git\s+diff\b/', $workflow);
        $this->assertStringContainsString("github.event_name == 'workflow_dispatch' || github.event_name == 'schedule'", $workflow);
        $this->assertStringContainsString('github.event_name == "schedule"', str_replace("'", '"', $workflow));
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
        $decoded = Json5Decoder::decode($raw, true);
        $this->assertIsArray($decoded);

        return $decoded;
    }

    private function repoPath(string $relative): string
    {
        return rtrim(dirname(__DIR__, 2).'/'.$relative, '/').($relative === '' ? '/' : '');
    }
}
