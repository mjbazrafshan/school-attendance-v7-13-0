<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(2);
}
if (PHP_VERSION_ID < 80100) {
    fwrite(STDERR, "PHP 8.1+ is required.\n");
    exit(2);
}

require __DIR__ . '/qa/runner.php';

$root = dirname(__DIR__);
[$inventory, $suites] = require __DIR__ . '/qa/inventory.php';
$selection = $argv[1] ?? 'quick';
$json = null;
$environment = null;
$verbose = false;

foreach (array_slice($argv, 2) as $argument) {
    if (str_starts_with($argument, '--json=') && strlen($argument) > 7 && $json === null) {
        $json = substr($argument, 7);
    } elseif (str_starts_with($argument, '--environment=') && strlen($argument) > 14 && $environment === null) {
        $environment = substr($argument, 14);
    } elseif ($argument === '--verbose' && !$verbose) {
        $verbose = true;
    } else {
        fwrite(STDERR, "Invalid option. Run with --help.\n");
        exit(2);
    }
}

if ($selection === '--help') {
    echo "Usage: php tools/test_runner.php [list|quick|integration|full|staging-smoke|TEST]\n";
    echo "       [--environment=/absolute/private/dir] [--json=FILE|-] [--verbose]\n";
    exit(0);
}
if ($selection === 'list') {
    foreach ($suites as $name => $tests) {
        echo "$name (" . count($tests) . ' jobs): ' . implode(', ', $tests) . "\n";
    }
    foreach ($inventory as $name => $test) {
        echo "$name\t" . ($test['source'] ?? $test['file']) . "\n";
    }
    exit(0);
}
$selected = $suites[$selection] ?? (isset($inventory[$selection]) ? [$selection] : null);
if ($selected === null) {
    fwrite(STDERR, "Unknown test or suite. Run with list.\n");
    exit(2);
}

$signal = null;
if (extension_loaded('pcntl')) {
    pcntl_async_signals(true);
    foreach ([SIGINT, SIGTERM, SIGHUP] as $handled) {
        pcntl_signal($handled, static function (int $received) use (&$signal): void {
            $signal = $received;
        });
    }
}
$interrupted = static function () use (&$signal): bool {
    return $signal !== null;
};
$started = hrtime(true);
try {
    $jobs = [];
    foreach ($selected as $id) {
        $jobs[$id] = $inventory[$id];
    }
    [$results, $version] = qa_run($jobs, $root, $environment, $interrupted, $verbose);
    $report = qa_report($selection, $results, $version, $started);
    if ($json !== null) {
        qa_write_report($json, $report);
    }

    $output = $json === '-' ? STDERR : STDOUT;
    foreach ($report['tests'] as $result) {
        $reason = $result['reason'] === null ? '' : ' [' . $result['reason'] . ']';
        $coverage = $result['status'] === 'PASS' && $result['covers'] ? ' (includes ' . implode(', ', $result['covers']) . ')' : '';
        $exit = $result['exit_code'] === null ? '' : ' exit=' . $result['exit_code'];
        fprintf($output, "%-8s %-35s %8.2f ms%s%s%s\n",
            $result['status'], $result['id'], $result['duration_ms'], $exit, $reason, $coverage);
    }
    fprintf($output, "%s %s — %s in %.2f s\n",
        $selection, $report['passed'] ? 'PASS' : 'FAIL',
        implode(', ', array_map(static fn(string $name, int $count): string => "$name $count",
            array_keys($report['totals']), $report['totals'])), $report['duration_ms'] / 1000);
    exit($report['passed'] ? 0 : 1);
} catch (Throwable $error) {
    fwrite(STDERR, "QA runner error. Check private temporary storage and the report path.\n");
    if ($verbose) {
        fwrite(STDERR, $error->getMessage() . "\n");
    }
    exit(2);
}
