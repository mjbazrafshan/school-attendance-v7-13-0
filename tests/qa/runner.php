<?php
declare(strict_types=1);

require_once __DIR__ . '/../../tools/qa/runner.php';

$qaRoot = dirname(__DIR__, 2);
$qaFixtures = qa_new_temp($qaRoot);
$qaInterrupted = false;
pcntl_async_signals(true);
pcntl_signal(SIGTERM, static function () use (&$qaInterrupted): void {
    $qaInterrupted = true;
});
$qaNever = static function () use (&$qaInterrupted): bool {
    return $qaInterrupted;
};
$qaStarted = hrtime(true);
$qaCheck = static function (bool $ok, string $test): void {
    if (!$ok) {
        throw new RuntimeException('Runner self-test failed: ' . $test);
    }
};
try {
    [$inventory, $suites] = require "$qaRoot/tools/qa/inventory.php";
    $sources = array_map(static fn(array $job): string => $job['source'] ?? $job['file'], $inventory);
    $catalog = array_filter($sources, static fn(string $path): bool => dirname($path) === 'tests');
    $disk = array_map(static fn(string $path): string => substr($path, strlen($qaRoot) + 1), glob("$qaRoot/tests/*.php"));
    sort($catalog);
    sort($disk);
    $qaCheck($catalog === $disk, 'inventory matches top-level PHP test files');
    foreach ($suites as $suite) {
        $qaCheck($suite === array_values(array_unique($suite)) && !array_diff($suite, array_keys($inventory)), 'suite inventory');
        foreach ($suite as $id) {
            $qaCheck(!array_intersect($inventory[$id]['covers'] ?? [], $suite), 'nested tests are counted only once');
        }
    }

    $bodies = [
        'pass' => 'echo "synthetic output";',
        'fail' => 'exit(9);',
        'legacy' => 'exit("FAIL: synthetic legacy zero exit");',
        'signal' => 'posix_kill(posix_getpid(), SIGKILL);',
        'timeout' => 'sleep(5);',
        'skip' => 'exit(77);',
        'optional' => 'exit(77);',
        'requires-extension' => '',
    ];
    foreach ($bodies as $name => $body) {
        file_put_contents("$qaFixtures/$name.php", "<?php $body");
    }

    $expected = [
        'pass' => ['PASS', null, 0],
        'fail' => ['FAIL', 'child_exit', 9],
        'legacy' => ['FAIL', 'missing_completion', 0],
        'signal' => ['FAIL', 'child_signal', null],
        'timeout' => ['FAIL', 'timeout', null],
        'skip' => ['SKIP', 'child_skip', 77],
        'optional' => ['SKIP', 'child_skip', 77],
        'requires-extension' => ['BLOCKED', 'php_extensions_missing', null],
        'missing' => ['NOT RUN', 'test_file_unavailable', null],
    ];
    $jobs = [];
    foreach ($expected as $name => $ignored) {
        $jobs[$name] = ['file' => "$name.php"];
    }
    $jobs['timeout']['timeout'] = 0.2;
    $jobs['optional']['required'] = false;
    $jobs['requires-extension']['extensions'] = ['qa_missing_extension_for_test'];
    [$results] = qa_run($jobs, $qaFixtures, null, $qaNever);
    $report = qa_report('synthetic', $results, null, $qaStarted);
    foreach ($results as $result) {
        $qaCheck([$result['status'], $result['reason'], $result['exit_code']] === $expected[$result['id']], $result['id']);
        $single = qa_report('synthetic', [$result], null, $qaStarted);
        $qaCheck($single['passed'] === ($result['status'] === 'PASS' || !$result['required']), 'individual gate');
        $qaCheck($result['duration_ms'] >= 0, 'duration');
    }
    $qaCheck(!$report['passed'] && $report['totals'] === [
        'PASS' => 1, 'FAIL' => 4, 'BLOCKED' => 1, 'NOT RUN' => 1, 'SKIP' => 2,
    ], 'totals and aggregate gate');

    $config = "$qaFixtures/database.json";
    $private = 'qa-self-test-sensitive-sentinel';
    file_put_contents($config, json_encode(['disposable' => false, 'host' => '192.0.2.1', 'password' => $private]));
    chmod($config, 0600);
    $qaCheck(qa_database_settings(null, $qaRoot) === [null, 'database_configuration_missing'], 'missing database configuration');
    $qaCheck(qa_database_settings($qaFixtures, $qaRoot) === [null, 'database_configuration_unsafe'], 'disposable opt-in');
    file_put_contents($config, json_encode([
        'disposable' => true, 'host' => '192.0.2.1', 'port' => 3306,
        'run' => str_repeat('a', 16), 'password' => str_repeat('b', 64), 'proof' => str_repeat('c', 64),
    ]));
    $qaCheck(qa_database_settings($qaFixtures, $qaRoot) === [null, 'database_configuration_unsafe'], 'non-loopback database');
    $qaCheck(qa_historical_schema($qaFixtures, $qaRoot) === null, 'historical schema missing');
    file_put_contents("$qaFixtures/historical.sql", 'invalid fixture');
    chmod("$qaFixtures/historical.sql", 0600);
    $qaCheck(qa_historical_schema($qaFixtures, $qaRoot) === null, 'historical schema mismatch');

    $command = [PHP_BINARY, "$qaRoot/tools/qa/child.php", "$qaRoot/tools/test_runner.php", 'invalid-suite'];
    [$status, $reason, $exit] = qa_process($command, $qaRoot, ['TMPDIR' => $qaFixtures], 5, $qaNever, false);
    $qaCheck([$status, $reason, $exit] === ['FAIL', 'child_exit', 2], 'invalid suite exit');

    $descendant = <<<'CODE'
file_put_contents(__DIR__ . '/ready', '');
usleep(700000);
file_put_contents(__DIR__ . '/orphan', '');
CODE;
    file_put_contents("$qaFixtures/descendant.php", '<?php ' . $descendant);
    $launcher = <<<'CODE'
$child = proc_open([PHP_BINARY, __DIR__ . '/descendant.php'], [
    0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w'],
], $pipes);
if (!is_resource($child)) throw new RuntimeException('Synthetic descendant unavailable');
for ($i = 0; $i < 100 && !is_file(__DIR__ . '/ready'); $i++) usleep(10000);
if (!is_file(__DIR__ . '/ready')) throw new RuntimeException('Synthetic descendant did not start');
CODE;
    file_put_contents("$qaFixtures/parent.php", '<?php ' . $launcher);
    [$cleanupResult] = qa_run(['descendant' => ['file' => 'parent.php']], $qaFixtures, null, $qaNever);
    usleep(800000);
    $qaCheck($cleanupResult[0]['status'] === 'PASS' && !is_file("$qaFixtures/orphan"), 'worker cleanup after normal exit');

    unlink("$qaFixtures/ready");
    file_put_contents("$qaFixtures/parent.php", '<?php ' . $launcher . "\nsleep(5);");
    [$cleanupResult] = qa_run(['descendant' => ['file' => 'parent.php', 'timeout' => 0.4]], $qaFixtures, null, $qaNever);
    usleep(800000);
    $qaCheck($cleanupResult[0]['reason'] === 'timeout' && is_file("$qaFixtures/ready")
        && !is_file("$qaFixtures/orphan"), 'worker cleanup after timeout');

    $json = "$qaFixtures/report.json";
    qa_write_report($json, $report);
    $contents = file_get_contents($json);
    $qaCheck(json_decode($contents, true) === $report, 'JSON report round trip');
    $qaCheck(!str_contains($contents, $private) && !str_contains($contents, $qaFixtures)
        && !str_contains($contents, 'synthetic output') && !str_contains($contents, 'synthetic legacy'), 'report sanitization');
    echo "PASS: runner status, exit, duration, process cleanup and report contracts.\n";
} finally {
    qa_remove_temp($qaFixtures);
}
