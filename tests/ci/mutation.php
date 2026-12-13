<?php

declare(strict_types=1);

/**
 * Single source of truth for T5 mutation testing sources, CI gating, execution, and reporting.
 *
 * Usage:
 *   php tests/ci/mutation.php --list
 *   php tests/ci/mutation.php --should-run < changed-files.txt
 *   php tests/ci/mutation.php --run [--threads=4] [--json-log=PATH] [--text-log=PATH] [--summary-json=PATH] [--min-msi=N]
 *   php tests/ci/mutation.php --report /path/to/log.json
 *   php tests/ci/mutation.php --self-test
 */

/**
 * Parse the Red Zone file list from CLAUDE.md.
 *
 * @return list<string>
 */
function redZoneFiles(string $repoRoot): array
{
    $claudePath = rtrim($repoRoot, '/').'/CLAUDE.md';
    if (! is_file($claudePath)) {
        throw new RuntimeException("CLAUDE.md not found: {$claudePath}");
    }

    $lines = file($claudePath, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        throw new RuntimeException("Failed to read {$claudePath}");
    }

    $files = [];
    $inside = false;

    foreach ($lines as $line) {
        if (str_starts_with($line, '#')) {
            $inside = str_starts_with($line, '### Raudona zona');

            continue;
        }

        if ($inside && preg_match('/^- `([^`]+)`/', $line, $found) === 1) {
            $files[] = $found[1];
        }
    }

    return array_values(array_unique($files));
}

/**
 * Resolve all PHP source files targeted by Infection (non-route Red Zone files + app/Zip/).
 *
 * @return list<string>
 */
function mutationSourceFiles(string $repoRoot): array
{
    $root = rtrim(str_replace('\\', '/', $repoRoot), '/');
    $files = [];

    foreach (redZoneFiles($root) as $file) {
        if (str_starts_with($file, 'routes/')) {
            continue;
        }
        $files[] = $file;
    }

    $zipDir = $root.'/app/Zip';
    if (is_dir($zipDir)) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($zipDir, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $info) {
            if ($info->isFile() && str_ends_with($info->getFilename(), '.php')) {
                $path = str_replace('\\', '/', $info->getPathname());
                $files[] = ltrim(substr($path, strlen($root)), '/');
            }
        }
    }

    $files = array_values(array_unique($files));
    sort($files);

    return $files;
}

/**
 * Determine whether mutation testing should run for a list of changed repo-relative paths.
 *
 * @param  list<string>  $changedFiles
 */
function shouldRunForChangedFiles(array $changedFiles, string $repoRoot): bool
{
    $redZone = array_flip(redZoneFiles($repoRoot));
    $alwaysRun = [
        'CLAUDE.md' => true,
        'infection.json5' => true,
        'composer.json' => true,
        'composer.lock' => true,
        'phpunit.xml' => true,
        'tests/ci/mutation.php' => true,
        '.github/workflows/mutation.yml' => true,
        'tests/Architecture/MutationSourcesTest.php' => true,
    ];

    foreach ($changedFiles as $rawPath) {
        $path = ltrim(str_replace('\\', '/', trim($rawPath)), '/');
        if ($path === '') {
            continue;
        }

        if (isset($alwaysRun[$path]) || isset($redZone[$path])) {
            return true;
        }

        if (str_starts_with($path, 'tests/')) {
            return true;
        }

        if (str_starts_with($path, 'app/Zip/') && str_ends_with($path, '.php')) {
            return true;
        }
    }

    return false;
}

/**
 * Normalize an Infection JSON log file path to a repo-relative path when possible.
 */
function normalizeMutantPath(string $rawPath, string $repoRoot): string
{
    $normalized = str_replace('\\', '/', $rawPath);
    $prefix = rtrim(str_replace('\\', '/', $repoRoot), '/').'/';

    return str_starts_with($normalized, $prefix)
        ? ltrim(substr($normalized, strlen($prefix)), '/')
        : (preg_match('#^(?:.*/)?(app/.+)$#', $normalized, $matches) === 1 ? $matches[1] : $normalized);
}

/**
 * Condense a unified diff to a compact single-line summary for Markdown tables.
 */
function summarizeMutantDiff(string $diff): string
{
    $removed = [];
    $added = [];

    foreach (preg_split('/\R/', $diff) ?: [] as $line) {
        if (str_starts_with($line, '---') || str_starts_with($line, '+++') || str_starts_with($line, '@@')) {
            continue;
        }
        if (str_starts_with($line, '-')) {
            $removed[] = trim(substr($line, 1));
        } elseif (str_starts_with($line, '+')) {
            $added[] = trim(substr($line, 1));
        }
    }

    $before = implode(' ', array_filter($removed, static fn (string $part): bool => $part !== ''));
    $after = implode(' ', array_filter($added, static fn (string $part): bool => $part !== ''));

    $summary = $before !== '' || $after !== ''
        ? $before.' => '.$after
        : trim((string) preg_replace('/\s+/', ' ', $diff));

    $summary = str_replace(['`', '|'], ["'", '/'], $summary);
    if (strlen($summary) > 120) {
        return substr($summary, 0, 117).'...';
    }

    return $summary;
}

/**
 * Compute Markdown summary (overall stats, per-file MSI table, top-20 escaped mutants) from Infection JSON log.
 */
function formatMutationReport(string $jsonLogPath, string $repoRoot): string
{
    if (! is_file($jsonLogPath)) {
        throw new RuntimeException("Infection JSON log not found: {$jsonLogPath}");
    }

    $raw = (string) file_get_contents($jsonLogPath);
    /** @var array<string, mixed> $data */
    $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

    /** @var array<string, int|float> $stats */
    $stats = is_array($data['stats'] ?? null) ? $data['stats'] : [];

    $total = (int) ($stats['totalMutantsCount'] ?? 0);
    $killed = (int) ($stats['killedCount'] ?? 0) + (int) ($stats['killedByStaticAnalysisCount'] ?? 0);
    $escaped = (int) ($stats['escapedCount'] ?? 0);
    $timedOut = (int) ($stats['timeOutCount'] ?? 0);
    $errored = (int) ($stats['errorCount'] ?? 0) + (int) ($stats['syntaxErrorCount'] ?? 0);
    $notCovered = (int) ($stats['notCoveredCount'] ?? 0);
    $msi = (float) ($stats['msi'] ?? 0.0);
    $coveredMsi = (float) ($stats['coveredCodeMsi'] ?? 0.0);
    $floorMsi = (int) floor($msi);

    $buckets = [
        'killed' => 'killed',
        'killedByStaticAnalysis' => 'killed',
        'escaped' => 'escaped',
        'timeouted' => 'timedOut',
        'errored' => 'errored',
        'syntaxErrors' => 'errored',
        'uncovered' => 'notCovered',
    ];

    /** @var array<string, array{killed: int, escaped: int, timedOut: int, errored: int, notCovered: int}> $byFile */
    $byFile = [];
    /** @var list<array{file: string, line: int, mutator: string, diff: string}> $escapedRows */
    $escapedRows = [];

    foreach ($buckets as $jsonKey => $metricKey) {
        $items = $data[$jsonKey] ?? [];
        if (! is_array($items)) {
            continue;
        }

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $mutatorInfo = is_array($item['mutator'] ?? null) ? $item['mutator'] : [];
            $path = normalizeMutantPath((string) ($mutatorInfo['originalFilePath'] ?? 'unknown'), $repoRoot);

            if (! isset($byFile[$path])) {
                $byFile[$path] = ['killed' => 0, 'escaped' => 0, 'timedOut' => 0, 'errored' => 0, 'notCovered' => 0];
            }

            $byFile[$path][$metricKey]++;

            if ($jsonKey === 'escaped') {
                $escapedRows[] = [
                    'file' => $path,
                    'line' => (int) ($mutatorInfo['originalStartLine'] ?? 0),
                    'mutator' => (string) ($mutatorInfo['mutatorName'] ?? 'Unknown'),
                    'diff' => summarizeMutantDiff((string) ($item['diff'] ?? '')),
                ];
            }
        }
    }

    /** @var list<array{file: string, tested: int, killed: int, escaped: int, notCovered: int, msi: float}> $fileStats */
    $fileStats = [];
    $msiByFile = [];

    foreach ($byFile as $path => $counts) {
        $tested = $counts['killed'] + $counts['escaped'] + $counts['timedOut'] + $counts['errored'] + $counts['notCovered'];
        $detected = $counts['killed'] + $counts['errored'] + $counts['timedOut'];
        $fileMsi = $tested > 0 ? round(100 * $detected / $tested, 2) : 0.0;
        $msiByFile[$path] = $fileMsi;

        $fileStats[] = [
            'file' => $path,
            'tested' => $tested,
            'killed' => $counts['killed'],
            'escaped' => $counts['escaped'],
            'notCovered' => $counts['notCovered'],
            'msi' => $fileMsi,
        ];
    }

    usort(
        $fileStats,
        static fn (array $a, array $b): int => [$a['msi'], $a['file']] <=> [$b['msi'], $b['file']],
    );

    usort(
        $escapedRows,
        static fn (array $a, array $b): int => [
            $msiByFile[$a['file']] ?? 100.0,
            $a['file'],
            $a['line'],
            $a['mutator'],
        ] <=> [
            $msiByFile[$b['file']] ?? 100.0,
            $b['file'],
            $b['line'],
            $b['mutator'],
        ],
    );

    $topEscaped = array_slice($escapedRows, 0, 20);

    $lines = [
        '### Mutation Testing Report (Infection)',
        '',
        sprintf(
            '- **Total**: %d | **Killed**: %d | **Escaped**: %d | **Timed Out**: %d | **Errored**: %d | **Not Covered**: %d',
            $total,
            $killed,
            $escaped,
            $timedOut,
            $errored,
            $notCovered,
        ),
        sprintf('- **MSI**: %.2f%% (`floor(MSI) = %d`) | **Covered Code MSI**: %.2f%%', $msi, $floorMsi, $coveredMsi),
        '',
        '#### MSI by File',
        '',
        '| File | Mutants | Killed | Escaped | Not Covered | MSI |',
        '| --- | ---: | ---: | ---: | ---: | ---: |',
    ];

    foreach ($fileStats as $row) {
        $lines[] = sprintf(
            '| `%s` | %d | %d | %d | %d | %.2f%% |',
            $row['file'],
            $row['tested'],
            $row['killed'],
            $row['escaped'],
            $row['notCovered'],
            $row['msi'],
        );
    }

    $lines[] = '';
    $lines[] = '#### Top-20 Escaped Mutants';
    $lines[] = '';

    if ($topEscaped === []) {
        $lines[] = 'No escaped mutants.';
    } else {
        $lines[] = '| # | Location | Mutator | Diff |';
        $lines[] = '| ---: | --- | --- | --- |';
        foreach ($topEscaped as $index => $row) {
            $lines[] = sprintf(
                '| %d | `%s:%d` | `%s` | `%s` |',
                $index + 1,
                $row['file'],
                $row['line'],
                $row['mutator'],
                $row['diff'],
            );
        }
    }

    return implode("\n", $lines)."\n";
}

/**
 * Execute Infection on the resolved mutation sources. Requires pcov or xdebug.
 *
 * @param  list<string>  $args
 */
function runMutationTests(string $repoRoot, array $args): int
{
    if (! extension_loaded('pcov') && ! extension_loaded('xdebug')) {
        fwrite(STDERR, "Infection requires pcov or xdebug (PHPUnit 13.5 dropped phpdbg support).\n");

        return 1;
    }

    $threads = '4';
    $jsonLog = null;
    $textLog = null;
    $summaryJson = null;
    $minMsi = null;

    foreach ($args as $arg) {
        if (str_starts_with($arg, '--threads=')) {
            $threads = substr($arg, strlen('--threads='));
        } elseif (str_starts_with($arg, '--json-log=')) {
            $jsonLog = substr($arg, strlen('--json-log='));
        } elseif (str_starts_with($arg, '--text-log=')) {
            $textLog = substr($arg, strlen('--text-log='));
        } elseif (str_starts_with($arg, '--summary-json=')) {
            $summaryJson = substr($arg, strlen('--summary-json='));
        } elseif (str_starts_with($arg, '--min-msi=')) {
            $minMsi = substr($arg, strlen('--min-msi='));
        } else {
            fwrite(STDERR, "Unknown --run option: {$arg}\n");

            return 2;
        }
    }

    $sources = mutationSourceFiles($repoRoot);
    if ($sources === []) {
        fwrite(STDERR, "No mutation source files resolved.\n");

        return 1;
    }

    $command = [
        PHP_BINARY,
        $repoRoot.'/vendor/bin/infection',
        'run',
        '--no-interaction',
        '--no-progress',
        '--with-uncovered',
        '--only-covering-test-cases',
        '--threads='.$threads,
    ];

    if ($jsonLog !== null) {
        $command[] = '--logger-json='.$jsonLog;
    }
    if ($textLog !== null) {
        $command[] = '--logger-text='.$textLog;
    }
    if ($summaryJson !== null) {
        $command[] = '--logger-summary-json='.$summaryJson;
    }
    if ($minMsi !== null) {
        $command[] = '--min-msi='.$minMsi;
    }

    $command[] = '--';
    foreach ($sources as $source) {
        $command[] = $source;
    }

    $descriptorSpec = [
        0 => STDIN,
        1 => STDOUT,
        2 => STDERR,
    ];

    $process = proc_open($command, $descriptorSpec, $pipes, $repoRoot);
    if (! is_resource($process)) {
        fwrite(STDERR, "Failed to launch Infection process.\n");

        return 1;
    }

    return proc_close($process);
}

/**
 * Run deterministic self-tests without external network or coverage drivers.
 */
function runMutationSelfTest(string $repoRoot): void
{
    $root = rtrim(str_replace('\\', '/', $repoRoot), '/');
    $redZone = redZoneFiles($root);
    if (! in_array('routes/web.php', $redZone, true)) {
        throw new RuntimeException('Expected routes/web.php in CLAUDE.md Red Zone.');
    }
    if (! in_array('app/Services/Quota.php', $redZone, true)) {
        throw new RuntimeException('Expected app/Services/Quota.php in CLAUDE.md Red Zone.');
    }

    $sources = mutationSourceFiles($repoRoot);
    if (in_array('routes/web.php', $sources, true)) {
        throw new RuntimeException('routes/web.php must not be included in mutationSourceFiles.');
    }
    if (! in_array('app/Services/Quota.php', $sources, true) || ! in_array('app/Zip/ZipPlanner.php', $sources, true)) {
        throw new RuntimeException('Expected Quota.php and ZipPlanner.php in mutationSourceFiles.');
    }

    if (! shouldRunForChangedFiles(['routes/web.php'], $repoRoot)) {
        throw new RuntimeException('Expected routes/web.php change to trigger mutation run.');
    }
    if (! shouldRunForChangedFiles(['app/Zip/ZipOffer.php'], $repoRoot)) {
        throw new RuntimeException('Expected app/Zip/ZipOffer.php change to trigger mutation run.');
    }
    if (! shouldRunForChangedFiles(['infection.json5'], $repoRoot)) {
        throw new RuntimeException('Expected infection.json5 change to trigger mutation run.');
    }
    if (! shouldRunForChangedFiles(['phpunit.xml'], $repoRoot) || ! shouldRunForChangedFiles(['composer.json'], $repoRoot)) {
        throw new RuntimeException('Expected phpunit.xml and composer.json changes to trigger mutation run.');
    }
    if (! shouldRunForChangedFiles(['tests/Feature/QuotaTest.php'], $repoRoot)) {
        throw new RuntimeException('Expected tests/ changes to trigger mutation run.');
    }
    if (shouldRunForChangedFiles(['resources/views/app/albums.blade.php', 'README.md'], $repoRoot)) {
        throw new RuntimeException('Expected unrelated file changes not to trigger mutation run.');
    }

    $fixture = [
        'stats' => [
            'totalMutantsCount' => 4,
            'killedCount' => 2,
            'killedByStaticAnalysisCount' => 0,
            'notCoveredCount' => 1,
            'escapedCount' => 1,
            'errorCount' => 0,
            'syntaxErrorCount' => 0,
            'timeOutCount' => 0,
            'msi' => 50.0,
            'coveredCodeMsi' => 66.67,
        ],
        'killed' => [
            [
                'mutator' => [
                    'mutatorName' => 'PublicVisibility',
                    'originalFilePath' => $root.'/app/Services/Quota.php',
                    'originalStartLine' => 10,
                ],
                'diff' => "-public function a()\n+protected function a()",
            ],
            [
                'mutator' => [
                    'mutatorName' => 'GreaterThan',
                    'originalFilePath' => $root.'/app/Services/Quota.php',
                    'originalStartLine' => 15,
                ],
                'diff' => "-if (\$a > 0)\n+if (\$a >= 0)",
            ],
        ],
        'escaped' => [
            [
                'mutator' => [
                    'mutatorName' => 'DecrementInteger',
                    'originalFilePath' => $root.'/app/Zip/ZipOffer.php',
                    'originalStartLine' => 22,
                ],
                'diff' => "--- a\n+++ b\n@@ -22 +22 @@\n-return 1;\n+return 0;",
            ],
        ],
        'uncovered' => [
            [
                'mutator' => [
                    'mutatorName' => 'TrueValue',
                    'originalFilePath' => $root.'/app/Zip/ZipOffer.php',
                    'originalStartLine' => 30,
                ],
                'diff' => "-return true;\n+return false;",
            ],
        ],
    ];

    $tmpPath = tempnam(sys_get_temp_dir(), 'mutation-self-test-');
    if ($tmpPath === false) {
        throw new RuntimeException('Failed to create temp file for self-test.');
    }

    try {
        file_put_contents($tmpPath, json_encode($fixture, JSON_THROW_ON_ERROR));
        $report = formatMutationReport($tmpPath, $repoRoot);

        foreach ([
            '`floor(MSI) = 50`',
            '| `app/Zip/ZipOffer.php` | 2 | 0 | 1 | 1 | 0.00% |',
            '| `app/Services/Quota.php` | 2 | 2 | 0 | 0 | 100.00% |',
            '| 1 | `app/Zip/ZipOffer.php:22` | `DecrementInteger` | `return 1; => return 0;` |',
        ] as $expected) {
            if (! str_contains($report, $expected)) {
                throw new RuntimeException("Report missing expected fragment: {$expected}\n{$report}");
            }
        }
    } finally {
        unlink($tmpPath);
    }
}

if (PHP_SAPI === 'cli' && realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    $repoRoot = dirname(__DIR__, 2);
    $mode = $argv[1] ?? '';

    try {
        switch ($mode) {
            case '--list':
                foreach (mutationSourceFiles($repoRoot) as $file) {
                    echo $file."\n";
                }
                exit(0);

            case '--should-run':
                $stdin = (string) stream_get_contents(STDIN);
                $changed = preg_split('/\R/', $stdin) ?: [];
                $run = shouldRunForChangedFiles($changed, $repoRoot);
                echo 'run='.($run ? 'true' : 'false')."\n";
                exit(0);

            case '--run':
                exit(runMutationTests($repoRoot, array_slice($argv, 2)));

            case '--report':
                $logPath = $argv[2] ?? '';
                if ($logPath === '') {
                    fwrite(STDERR, "Usage: php tests/ci/mutation.php --report <json-log-path>\n");
                    exit(2);
                }
                echo formatMutationReport($logPath, $repoRoot);
                exit(0);

            case '--self-test':
                runMutationSelfTest($repoRoot);
                echo "Mutation helper self-test passed.\n";
                exit(0);

            default:
                fwrite(STDERR, "Usage: php tests/ci/mutation.php [--list|--should-run|--run|--report PATH|--self-test]\n");
                exit(2);
        }
    } catch (Throwable $e) {
        fwrite(STDERR, 'Error: '.$e->getMessage()."\n");
        exit(1);
    }
}
