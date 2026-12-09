<?php

declare(strict_types=1);

const TRACKED_DIRECTORIES = [
    'app/Services',
    'app/Storage',
    'app/Zip',
    'app/Http',
    'app/Admin',
    'app/Alerts',
    'app/Models',
    'app/Support',
];

const MAX_DROP_PP = 0.5;
const SUGGEST_RAISE_PP = 1.0;

/**
 * Normalize an XML <file name="..."> path to a repository-relative path when it lives under app/.
 */
function normalizeAppPath(string $rawPath, string $repoRoot): ?string
{
    $normalized = str_replace('\\', '/', $rawPath);
    $prefix = rtrim(str_replace('\\', '/', $repoRoot), '/').'/';

    if (str_starts_with($normalized, $prefix)) {
        $relative = substr($normalized, strlen($prefix));

        return str_starts_with($relative, 'app/') ? $relative : null;
    }

    if (preg_match('#(?:^|.*/)(app/.+)$#', $normalized, $matches) === 1) {
        return $matches[1];
    }

    return null;
}

/**
 * Parse a Clover XML file and aggregate statement counts for tracked directories and total app/.
 *
 * @return array<string, array{covered: int, statements: int}>
 */
function parseCloverMetrics(string $cloverPath, string $repoRoot): array
{
    if (! is_file($cloverPath)) {
        throw new RuntimeException("Clover XML file not found: {$cloverPath}");
    }

    $previousUseErrors = libxml_use_internal_errors(true);
    libxml_clear_errors();
    $xml = simplexml_load_file($cloverPath);
    $errors = libxml_get_errors();
    libxml_clear_errors();
    libxml_use_internal_errors($previousUseErrors);

    if ($xml === false) {
        $message = $errors !== [] ? trim($errors[0]->message) : 'invalid XML';
        throw new RuntimeException("Failed to parse Clover XML {$cloverPath}: {$message}");
    }

    $totals = [];
    foreach (TRACKED_DIRECTORIES as $dir) {
        $totals[$dir] = ['covered' => 0, 'statements' => 0];
    }
    $totals['app/'] = ['covered' => 0, 'statements' => 0];

    $files = $xml->xpath('//file');
    if (! is_array($files)) {
        return $totals;
    }

    foreach ($files as $fileNode) {
        $rawName = (string) ($fileNode['name'] ?? '');
        $relative = normalizeAppPath($rawName, $repoRoot);
        if ($relative === null) {
            continue;
        }

        $metrics = $fileNode->metrics[0] ?? null;
        if ($metrics === null) {
            continue;
        }

        $statements = (int) ($metrics['statements'] ?? 0);
        $covered = (int) ($metrics['coveredstatements'] ?? 0);

        $totals['app/']['statements'] += $statements;
        $totals['app/']['covered'] += $covered;

        foreach (TRACKED_DIRECTORIES as $dir) {
            if (str_starts_with($relative, $dir.'/')) {
                $totals[$dir]['statements'] += $statements;
                $totals[$dir]['covered'] += $covered;
            }
        }
    }

    return $totals;
}

function formatPercentage(int $covered, int $statements): float
{
    if ($statements <= 0) {
        return 0.0;
    }

    return round(($covered / $statements) * 100, 2);
}

function readFloorValue(string $floorFile): float
{
    if (! is_file($floorFile)) {
        throw new RuntimeException("Coverage floor file not found: {$floorFile}");
    }

    $raw = trim((string) file_get_contents($floorFile));
    if (preg_match('/^\d+(?:\.\d+)?$/', $raw) !== 1) {
        throw new RuntimeException("Invalid coverage floor value in {$floorFile}: '{$raw}'");
    }

    return round((float) $raw, 2);
}

/**
 * Evaluate Clover coverage against a floor file and produce the Markdown summary + exit code.
 *
 * @return array{exitCode: int, summary: string, totalPct: float, floorPct: float}
 */
function evaluateCoverage(string $cloverPath, string $floorFile, string $repoRoot): array
{
    $totals = parseCloverMetrics($cloverPath, $repoRoot);
    $floorPct = readFloorValue($floorFile);

    $totalStats = $totals['app/'];
    $totalPct = formatPercentage($totalStats['covered'], $totalStats['statements']);
    $diff = round($totalPct - $floorPct, 2);
    $drop = round($floorPct - $totalPct, 4);
    $gain = round($totalPct - $floorPct, 4);

    $lines = [
        '### Coverage report (`Feature,Architecture`)',
        '',
        '| Directory | Covered | Statements | Coverage |',
        '| --- | ---: | ---: | ---: |',
    ];

    foreach (TRACKED_DIRECTORIES as $dir) {
        $stats = $totals[$dir];
        $pct = formatPercentage($stats['covered'], $stats['statements']);
        $lines[] = sprintf('| `%s` | %d | %d | %.2f%% |', $dir, $stats['covered'], $stats['statements'], $pct);
    }

    $lines[] = sprintf('| **`app/`** | **%d** | **%d** | **%.2f%%** |', $totalStats['covered'], $totalStats['statements'], $totalPct);
    $lines[] = '';
    $lines[] = sprintf('Порог (`%s`): **%.2f%%**, разница: **%+.2f п.п.**', $floorFile, $floorPct, $diff);

    $exitCode = 0;
    if ($drop > MAX_DROP_PP) {
        $lines[] = sprintf(
            'FAIL: покрытие `app/` (%.2f%%) ниже порога (%.2f%%) более чем на %.1f п.п.',
            $totalPct,
            $floorPct,
            MAX_DROP_PP,
        );
        $exitCode = 1;
    } elseif ($gain >= SUGGEST_RAISE_PP) {
        $lines[] = sprintf('Покрытие выросло: подними порог в `%s` до %.2f', $floorFile, $totalPct);
    } else {
        $lines[] = 'OK: покрытие в пределах допустимого порога.';
    }

    return [
        'exitCode' => $exitCode,
        'summary' => implode("\n", $lines)."\n",
        'totalPct' => $totalPct,
        'floorPct' => $floorPct,
    ];
}

function runSelfTest(string $repoRoot): int
{
    $fixtures = __DIR__.'/fixtures';
    $floorFile = $fixtures.'/floor-80.txt';

    $failures = [];

    $drop06 = evaluateCoverage($fixtures.'/clover-drop-06.xml', $floorFile, $repoRoot);
    if ($drop06['exitCode'] !== 1) {
        $failures[] = 'Expected clover-drop-06.xml (79.40% vs 80.00%) to fail with exit code 1.';
    }

    $drop04 = evaluateCoverage($fixtures.'/clover-drop-04.xml', $floorFile, $repoRoot);
    if ($drop04['exitCode'] !== 0) {
        $failures[] = 'Expected clover-drop-04.xml (79.60% vs 80.00%) to pass with exit code 0.';
    }
    if (str_contains($drop04['summary'], 'подними')) {
        $failures[] = 'Expected clover-drop-04.xml summary not to contain raise notice.';
    }

    $expectedRows = [
        '| `app/Services` | 180 | 200 | 90.00% |',
        '| `app/Storage` | 75 | 100 | 75.00% |',
        '| `app/Zip` | 80 | 100 | 80.00% |',
        '| `app/Http` | 200 | 250 | 80.00% |',
        '| `app/Admin` | 105 | 150 | 70.00% |',
        '| `app/Alerts` | 86 | 100 | 86.00% |',
        '| `app/Models` | 35 | 50 | 70.00% |',
        '| `app/Support` | 35 | 50 | 70.00% |',
        '| **`app/`** | **796** | **1000** | **79.60%** |',
    ];
    foreach ($expectedRows as $expectedRow) {
        if (! str_contains($drop04['summary'], $expectedRow)) {
            $failures[] = "Missing expected summary row: {$expectedRow}";
        }
    }

    $gain10 = evaluateCoverage($fixtures.'/clover-gain-10.xml', $floorFile, $repoRoot);
    if ($gain10['exitCode'] !== 0) {
        $failures[] = 'Expected clover-gain-10.xml (81.00% vs 80.00%) to pass with exit code 0.';
    }
    if (! str_contains($gain10['summary'], 'подними') || ! str_contains($gain10['summary'], '81.00')) {
        $failures[] = 'Expected clover-gain-10.xml summary to recommend raising floor to 81.00.';
    }

    if ($failures !== []) {
        foreach ($failures as $failure) {
            fwrite(STDERR, "SELF-TEST FAIL: {$failure}\n");
        }

        return 1;
    }

    fwrite(STDOUT, "coverage-ratchet self-test passed (4/4 assertions).\n");

    return 0;
}

/**
 * @param  list<string>  $argv
 */
function main(array $argv): int
{
    $repoRoot = dirname(__DIR__, 2);

    if (($argv[1] ?? null) === '--self-test') {
        return runSelfTest($repoRoot);
    }

    if (count($argv) !== 3) {
        fwrite(STDERR, "Usage:\n  php tests/ci/coverage-ratchet.php --self-test\n  php tests/ci/coverage-ratchet.php <clover.xml> <floor-file>\n");

        return 2;
    }

    $result = evaluateCoverage($argv[1], $argv[2], $repoRoot);
    fwrite(STDOUT, $result['summary']);

    $stepSummaryPath = getenv('GITHUB_STEP_SUMMARY');
    if (is_string($stepSummaryPath) && $stepSummaryPath !== '') {
        file_put_contents($stepSummaryPath, $result['summary'], FILE_APPEND);
    }

    return $result['exitCode'];
}

exit(main($argv));
