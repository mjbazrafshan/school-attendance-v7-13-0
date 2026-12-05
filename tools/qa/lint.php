<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$git = proc_open(['git', 'ls-files', '-z', '--cached', '--others', '--exclude-standard', '--', '*.php',
    ':(exclude)config/config.php'], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w']], $pipes, $root);
if (!is_resource($git)) {
    throw new RuntimeException('Git unavailable for PHP inventory');
}
$paths = array_filter(explode("\0", stream_get_contents($pipes[1])));
fclose($pipes[1]);
if (proc_close($git) !== 0 || !$paths) {
    throw new RuntimeException('PHP lint inventory unavailable');
}
foreach (array_unique($paths) as $path) {
    if (!is_file($root . '/' . $path) || realpath($root . '/' . $path) !== $root . '/' . $path) {
        throw new RuntimeException('PHP lint source missing or unsafe');
    }
    $child = proc_open([PHP_BINARY, '-l', $root . '/' . $path], [
        0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => STDERR,
    ], $pipes, $root);
    if (!is_resource($child) || proc_close($child) !== 0) {
        throw new RuntimeException('PHP lint failed');
    }
}
