<?php

declare(strict_types=1);

const ALLOWED_ACTIONS = ['IGNORE', 'INFO', 'WARN', 'FAIL', 'OUTOFSCOPE'];

/**
 * Parse and validate `.zap/rules.tsv`. Every IGNORE rule must carry a non-empty justification.
 *
 * @return array<string, array{action: string, reason: string}>
 */
function parseRules(string $rulesPath): array
{
    if (! is_file($rulesPath)) {
        throw new RuntimeException("ZAP rules file not found: {$rulesPath}");
    }

    $lines = file($rulesPath, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        throw new RuntimeException("Failed to read ZAP rules file: {$rulesPath}");
    }

    $rules = [];
    foreach ($lines as $index => $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#')) {
            continue;
        }

        $parts = explode("\t", rtrim($line, "\r\n"), 4);
        if (count($parts) < 3) {
            throw new RuntimeException('Invalid rules.tsv line '.($index + 1).': expected at least 3 tab-separated columns.');
        }

        $pluginId = trim($parts[0]);
        $action = trim($parts[1]);
        $col3 = ltrim(trim($parts[2]), "# \t");
        $col4 = isset($parts[3]) ? ltrim(trim($parts[3]), "# \t") : '';
        $reason = $col4 !== '' ? $col4 : $col3;

        if ($pluginId === '' || ! in_array($action, ALLOWED_ACTIONS, true)) {
            throw new RuntimeException('Invalid plugin id or action on rules.tsv line '.($index + 1).'.');
        }

        if ($action === 'IGNORE' && $reason === '') {
            throw new RuntimeException("IGNORE rule {$pluginId} on line ".($index + 1).' has no justification.');
        }

        $rules[$pluginId] = [
            'action' => $action,
            'reason' => $reason,
        ];
    }

    return $rules;
}

/**
 * Parse a ZAP JSON report and return aggregated alerts plus scanned site count.
 *
 * @return array{sites: int, alerts: array<string, array{pluginid: string, name: string, riskcode: int, riskdesc: string, count: int, sample: string}>}
 */
function parseZapReport(string $reportPath): array
{
    if (! is_file($reportPath)) {
        throw new RuntimeException("ZAP JSON report not found: {$reportPath}");
    }

    $raw = file_get_contents($reportPath);
    if ($raw === false || trim($raw) === '') {
        throw new RuntimeException("ZAP JSON report is empty: {$reportPath}");
    }

    $decoded = json_decode($raw, true);
    if (! is_array($decoded)) {
        throw new RuntimeException("Invalid JSON in ZAP report: {$reportPath}");
    }

    $sites = $decoded['site'] ?? null;
    if (! is_array($sites) || $sites === []) {
        throw new RuntimeException("ZAP report contains zero scanned sites: {$reportPath}");
    }

    $alerts = [];
    foreach ($sites as $site) {
        if (! is_array($site)) {
            continue;
        }
        $siteAlerts = $site['alerts'] ?? [];
        if (! is_array($siteAlerts)) {
            continue;
        }

        foreach ($siteAlerts as $alert) {
            if (! is_array($alert)) {
                continue;
            }

            $pluginId = (string) ($alert['pluginid'] ?? '');
            $riskCode = (int) ($alert['riskcode'] ?? 0);
            $name = (string) ($alert['name'] ?? $alert['alert'] ?? '');
            $key = $pluginId.':'.$riskCode.':'.$name;
            $instances = is_array($alert['instances'] ?? null) ? $alert['instances'] : [];
            $count = (int) ($alert['count'] ?? count($instances));
            if ($count <= 0) {
                $count = count($instances);
            }
            $sample = '';
            if (isset($instances[0]) && is_array($instances[0])) {
                $sample = (string) ($instances[0]['uri'] ?? '');
            }

            if (! isset($alerts[$key])) {
                $alerts[$key] = [
                    'pluginid' => $pluginId,
                    'name' => $name,
                    'riskcode' => $riskCode,
                    'riskdesc' => (string) ($alert['riskdesc'] ?? ''),
                    'count' => $count,
                    'sample' => $sample,
                ];
            } else {
                $alerts[$key]['count'] += $count;
                if ($alerts[$key]['sample'] === '' && $sample !== '') {
                    $alerts[$key]['sample'] = $sample;
                }
            }
        }
    }

    return [
        'sites' => count($sites),
        'alerts' => $alerts,
    ];
}

/**
 * Evaluate one or more ZAP reports against `.zap/rules.tsv`.
 *
 * @param  list<array{exitCode: int, path: string}>  $reports
 * @return array{exitCode: int, summary: string}
 */
function evaluateZap(string $rulesPath, array $reports): array
{
    $rules = parseRules($rulesPath);

    $combined = [];
    $badZapExit = [];

    foreach ($reports as $entry) {
        if (! in_array($entry['exitCode'], [0, 2], true)) {
            $badZapExit[] = "{$entry['path']} (exit {$entry['exitCode']})";
        }

        $parsed = parseZapReport($entry['path']);
        foreach ($parsed['alerts'] as $key => $alert) {
            if (! isset($combined[$key])) {
                $combined[$key] = $alert;
            } else {
                $combined[$key]['count'] += $alert['count'];
                if ($combined[$key]['sample'] === '' && $alert['sample'] !== '') {
                    $combined[$key]['sample'] = $alert['sample'];
                }
            }
        }
    }

    uasort($combined, static function (array $a, array $b): int {
        return [$b['riskcode'], $a['pluginid']] <=> [$a['riskcode'], $b['pluginid']];
    });

    $lines = [
        '### OWASP ZAP passive scan report',
        '',
        '| Plugin | Risk | Alert | Count | Status | Sample URL |',
        '| --- | --- | --- | ---: | --- | --- |',
    ];

    $failingAlerts = 0;

    foreach ($combined as $alert) {
        $pluginId = $alert['pluginid'];
        $rule = $rules[$pluginId] ?? null;

        if ($rule !== null && $rule['action'] === 'IGNORE') {
            $status = 'IGNORED: '.$rule['reason'];
        } elseif ($alert['riskcode'] >= 2 || ($rule !== null && $rule['action'] === 'FAIL')) {
            $status = 'FAIL';
            $failingAlerts++;
        } else {
            $status = 'WARN (Low/Info)';
        }

        $riskLabel = match ($alert['riskcode']) {
            3 => 'High',
            2 => 'Medium',
            1 => 'Low',
            default => 'Info',
        };

        $lines[] = sprintf(
            '| `%s` | %s | %s | %d | %s | `%s` |',
            $pluginId,
            $riskLabel,
            str_replace('|', '\\|', $alert['name']),
            $alert['count'],
            str_replace('|', '\\|', $status),
            str_replace('`', '', $alert['sample']),
        );
    }

    if ($combined === []) {
        $lines[] = '| — | — | No alerts | 0 | PASS | — |';
    }

    $lines[] = '';
    $exitCode = 0;
    if ($badZapExit !== []) {
        $lines[] = 'FAIL: ZAP exited unexpectedly on: '.implode(', ', $badZapExit);
        $exitCode = 1;
    }
    if ($failingAlerts > 0) {
        $lines[] = "FAIL: {$failingAlerts} non-ignored High/Medium or FAIL-rule alert(s) found.";
        $exitCode = 1;
    }
    if ($exitCode === 0) {
        $lines[] = 'OK: 0 non-ignored High/Medium alerts.';
    }

    return [
        'exitCode' => $exitCode,
        'summary' => implode("\n", $lines)."\n",
    ];
}

/**
 * @param  list<array<string, mixed>>  $alerts
 */
function makeTempJson(array $alerts): string
{
    $path = tempnam(sys_get_temp_dir(), 'zap-test-');
    if ($path === false) {
        throw new RuntimeException('Cannot allocate temp file.');
    }

    $payload = [
        'site' => [
            [
                '@name' => 'http://localhost:8000',
                'alerts' => $alerts,
            ],
        ],
    ];
    file_put_contents($path, json_encode($payload, JSON_THROW_ON_ERROR));

    return $path;
}

function makeTempRules(string $contents): string
{
    $path = tempnam(sys_get_temp_dir(), 'zap-rules-');
    if ($path === false) {
        throw new RuntimeException('Cannot allocate temp rules file.');
    }
    file_put_contents($path, $contents);

    return $path;
}

function runSelfTest(): int
{
    $failures = [];
    $tempFiles = [];

    try {
        $emptyRules = makeTempRules("# empty\n");
        $tempFiles[] = $emptyRules;

        $mediumReport = makeTempJson([
            ['pluginid' => '10055', 'name' => 'CSP', 'riskcode' => '2', 'riskdesc' => 'Medium', 'instances' => [['uri' => 'http://localhost:8000/']]],
        ]);
        $tempFiles[] = $mediumReport;
        if (evaluateZap($emptyRules, [['exitCode' => 2, 'path' => $mediumReport]])['exitCode'] !== 1) {
            $failures[] = 'Expected non-ignored Medium alert to fail.';
        }

        $highReport = makeTempJson([
            ['pluginid' => '40012', 'name' => 'XSS', 'riskcode' => '3', 'riskdesc' => 'High', 'instances' => [['uri' => 'http://localhost:8000/']]],
        ]);
        $tempFiles[] = $highReport;
        if (evaluateZap($emptyRules, [['exitCode' => 2, 'path' => $highReport]])['exitCode'] !== 1) {
            $failures[] = 'Expected non-ignored High alert to fail.';
        }

        $lowReport = makeTempJson([
            ['pluginid' => '10021', 'name' => 'X-Content-Type-Options', 'riskcode' => '1', 'riskdesc' => 'Low', 'instances' => [['uri' => 'http://localhost:8000/']]],
            ['pluginid' => '10027', 'name' => 'Suspicious Comments', 'riskcode' => '0', 'riskdesc' => 'Informational', 'instances' => [['uri' => 'http://localhost:8000/']]],
        ]);
        $tempFiles[] = $lowReport;
        if (evaluateZap($emptyRules, [['exitCode' => 2, 'path' => $lowReport]])['exitCode'] !== 0) {
            $failures[] = 'Expected Low/Info-only alerts to pass.';
        }

        $justifiedRules = makeTempRules("10055\tIGNORE\tCSP Report-Only until S2b\n");
        $tempFiles[] = $justifiedRules;
        if (evaluateZap($justifiedRules, [['exitCode' => 2, 'path' => $mediumReport]])['exitCode'] !== 0) {
            $failures[] = 'Expected justified ignored Medium alert to pass.';
        }

        $unjustifiedRules = makeTempRules("10055\tIGNORE\t#\n");
        $tempFiles[] = $unjustifiedRules;
        $threw = false;
        try {
            evaluateZap($unjustifiedRules, [['exitCode' => 2, 'path' => $mediumReport]]);
        } catch (RuntimeException) {
            $threw = true;
        }
        if (! $threw) {
            $failures[] = 'Expected IGNORE rule without justification to throw.';
        }

        if (evaluateZap($emptyRules, [['exitCode' => 1, 'path' => $lowReport]])['exitCode'] !== 1) {
            $failures[] = 'Expected ZAP exit code 1 to fail.';
        }
        if (evaluateZap($emptyRules, [['exitCode' => 3, 'path' => $lowReport]])['exitCode'] !== 1) {
            $failures[] = 'Expected ZAP exit code 3 to fail.';
        }
    } finally {
        foreach ($tempFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    if ($failures !== []) {
        foreach ($failures as $failure) {
            fwrite(STDERR, "SELF-TEST FAIL: {$failure}\n");
        }

        return 1;
    }

    fwrite(STDOUT, "zap-check self-test passed (7/7 assertions).\n");

    return 0;
}

/**
 * @param  list<string>  $argv
 */
function main(array $argv): int
{
    if (($argv[1] ?? null) === '--self-test') {
        return runSelfTest();
    }

    if (count($argv) < 4) {
        fwrite(STDERR, "Usage:\n  php tests/ci/zap-check.php --self-test\n  php tests/ci/zap-check.php <rules.tsv> <zap-exit-code> <report1.json> [report2.json ...]\n  php tests/ci/zap-check.php <rules.tsv> <rc1:report1.json> [rc2:report2.json ...]\n");

        return 2;
    }

    $rulesPath = $argv[1];
    $reports = [];

    if (preg_match('/^\d+$/', $argv[2]) === 1) {
        $sharedCode = (int) $argv[2];
        foreach (array_slice($argv, 3) as $path) {
            $reports[] = ['exitCode' => $sharedCode, 'path' => $path];
        }
    } else {
        foreach (array_slice($argv, 2) as $spec) {
            $parts = explode(':', $spec, 2);
            if (count($parts) !== 2 || preg_match('/^\d+$/', $parts[0]) !== 1) {
                fwrite(STDERR, "Expected <exitCode>:<report.json>, got: {$spec}\n");

                return 2;
            }
            $reports[] = ['exitCode' => (int) $parts[0], 'path' => $parts[1]];
        }
    }

    $result = evaluateZap($rulesPath, $reports);
    fwrite(STDOUT, $result['summary']);

    $stepSummaryPath = getenv('GITHUB_STEP_SUMMARY');
    if (is_string($stepSummaryPath) && $stepSummaryPath !== '') {
        file_put_contents($stepSummaryPath, $result['summary'], FILE_APPEND);
    }

    return $result['exitCode'];
}

exit(main($argv));
