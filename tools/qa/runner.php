<?php
declare(strict_types=1);

require_once __DIR__ . '/process.php';
require_once __DIR__ . '/environment.php';

function qa_result(string $id, array $test, string $status, ?string $reason, ?int $exit = null, int $elapsed = 0): array
{
    return [
        'id' => $id,
        'file' => $test['source'] ?? $test['file'],
        'required' => $test['required'] ?? true,
        'status' => $status,
        'reason' => $reason,
        'exit_code' => $exit,
        'duration_ms' => round($elapsed / 1e6, 2),
        'covers' => $test['covers'] ?? [],
    ];
}

function qa_run(array $tests, string $root, ?string $envDir, callable $interrupted, bool $verbose = false): array
{
    $runtime = extension_loaded('pcntl') && extension_loaded('posix') && function_exists('proc_open');
    $temp = $runtime ? qa_new_temp($root) : null;
    $results = [];
    $database = null;
    $databaseReason = null;
    $version = null;

    try {
        foreach ($tests as $id => $test) {
            $file = $root . '/' . $test['file'];
            $source = $root . '/' . ($test['source'] ?? $test['file']);
            $databaseTest = $test['database'] ?? false;
            $requires = [...($test['extensions'] ?? []), ...($databaseTest ? ['pdo_mysql', 'session', 'ctype'] : [])];
            $missing = array_filter($requires, static fn(string $extension): bool => !extension_loaded($extension));
            [$status, $reason] = match (true) {
                $interrupted() => ['NOT RUN', 'interrupted'],
                !is_file($file) || realpath($file) !== $file || !is_file($source) || realpath($source) !== $source => ['NOT RUN', 'test_file_unavailable'],
                !$runtime => ['BLOCKED', 'runner_process_support_missing'],
                $missing !== [] => ['BLOCKED', 'php_extensions_missing'],
                default => [null, null],
            };

            $history = null;
            if ($status === null && $databaseTest) {
                if (($test['historical'] ?? false) && $envDir !== null && qa_private_directory($envDir, $root)) {
                    $history = qa_historical_schema($envDir, $root);
                    if ($history === null) {
                        $reason = 'historical_schema_unavailable';
                    }
                }
                if ($reason === null && $database === null && $databaseReason === null) {
                    [$database, $databaseReason] = qa_database_preflight($envDir, $root, $temp, $interrupted);
                    $version = $database['version'] ?? null;
                }
                $reason ??= $databaseReason;
                if ($reason !== null) {
                    $status = 'BLOCKED';
                }
            }

            if ($status !== null) {
                $results[] = qa_result($id, $test, $status, $reason);
                continue;
            }

            $environment = ['PATH' => getenv('PATH') ?: '/usr/bin:/bin', 'TMPDIR' => $temp];
            if ($databaseTest) {
                $configuration = $temp . '/database.php';
                $settings = $database;
                if ($history !== null) {
                    $settings['historical_schema'] = $history;
                }
                $handle = fopen($configuration, 'xb');
                if ($handle === false) {
                    throw new RuntimeException('Cannot create private integration configuration');
                }
                chmod($configuration, 0600);
                $contents = '<?php return ' . var_export($settings, true) . ';';
                $bytes = fwrite($handle, $contents);
                fclose($handle);
                if ($bytes !== strlen($contents)) {
                    throw new RuntimeException('Cannot write private integration configuration');
                }
                foreach (['STAB001', 'SEC001', 'SEC001_R1', 'DATA001'] as $name) {
                    $environment[$name . '_TEST_CONFIG'] = $configuration;
                    $environment[$name . '_PHP_BIN'] = PHP_BINARY;
                }
            }

            try {
                [$status, $reason, $exit, $time, $diagnostic] = qa_process(
                    [PHP_BINARY, __DIR__ . '/child.php', $file, ...($test['args'] ?? [])],
                    $root, $environment, $test['timeout'] ?? 20, $interrupted, $verbose
                );
                if ($diagnostic !== null) fwrite(STDERR, $diagnostic . "\n");
                $results[] = qa_result($id, $test, $status, $reason, $exit, $time);
            } finally {
                if ($databaseTest && !unlink($configuration)) {
                    throw new RuntimeException('Cannot remove integration configuration');
                }
            }
        }
    } finally {
        if ($temp !== null) {
            qa_remove_temp($temp);
        }
    }

    return [$results, $version];
}

function qa_report(string $selection, array $results, ?string $version, int $started): array
{
    $totals = array_fill_keys(['PASS', 'FAIL', 'BLOCKED', 'NOT RUN', 'SKIP'], 0);
    $passed = $results !== [];
    foreach ($results as $result) {
        $totals[$result['status']]++;
        if ($result['required'] && $result['status'] !== 'PASS') {
            $passed = false;
        }
    }
    return [
        'schema_version' => 1,
        'selection' => $selection,
        'php_version' => PHP_VERSION,
        'mariadb_version' => $version,
        'duration_ms' => round((hrtime(true) - $started) / 1e6, 2),
        'passed' => $passed,
        'totals' => $totals,
        'tests' => $results,
    ];
}

function qa_write_report(string $path, array $report): void
{
    $json = json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION) . "\n";
    if ($path === '-') {
        if (fwrite(STDOUT, $json) !== strlen($json)) {
            throw new RuntimeException('Cannot write JSON report');
        }
        return;
    }
    $dir = dirname($path);
    if (!is_dir($dir) || !is_writable($dir)) {
        throw new RuntimeException('JSON report directory must exist and be writable');
    }
    $temporary = tempnam($dir, '.qa-report-');
    if ($temporary === false) {
        throw new RuntimeException('Cannot prepare JSON report');
    }
    try {
        if (file_put_contents($temporary, $json) !== strlen($json) || !rename($temporary, $path)) {
            throw new RuntimeException('Cannot write JSON report');
        }
    } finally {
        if (is_file($temporary)) {
            unlink($temporary);
        }
    }
}
