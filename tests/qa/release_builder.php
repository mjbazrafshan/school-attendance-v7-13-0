<?php
declare(strict_types=1);

$process = proc_open(['python3', '-B', __DIR__ . '/release_builder_test.py'], [
    0 => ['file', '/dev/null', 'r'], 1 => STDOUT, 2 => STDERR,
], $pipes);
if (!is_resource($process) || proc_close($process) !== 0) {
    throw new RuntimeException('Release builder or its Python prerequisite failed');
}
