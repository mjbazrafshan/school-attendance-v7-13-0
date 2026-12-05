<?php
declare(strict_types=1);

function qa_process(array $command, string $root, array $environment, float $timeout, callable $interrupted, bool $verbose): array
{
    $started = hrtime(true);
    $process = @proc_open($command, [
        0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'], 3 => ['pipe', 'w'],
    ], $pipes, $root, $environment);
    if (!is_resource($process)) {
        return ['FAIL', 'spawn_failed', null, hrtime(true) - $started];
    }

    $protocol = '';
    $reason = null;
    $status = proc_get_status($process);
    $pid = $status['pid'];
    foreach ($pipes as $pipe) {
        stream_set_blocking($pipe, false);
    }
    $drain = static function () use ($pipes, &$protocol, $verbose): void {
        foreach ($pipes as $fd => $pipe) {
            $chunk = (string) fread($pipe, 8192);
            if ($fd === 3) {
                $protocol = substr($protocol . $chunk, 0, 100);
            } elseif ($verbose && $chunk !== '') {
                fwrite(STDERR, $chunk);
            }
        }
    };

    try {
        while ($status['running']) {
            $drain();
            if ($interrupted()) {
                $reason = 'interrupted';
                break;
            }
            if ((hrtime(true) - $started) / 1e9 >= $timeout) {
                $reason = 'timeout';
                break;
            }
            usleep(10000);
            $status = proc_get_status($process);
        }
        $drain();
    } finally {
        $groupExists = str_starts_with($protocol, "session\n") || posix_getpgid($pid) === $pid;
        if ($status['running'] && $groupExists) {
            // Give the worker a bounded chance to unwind any nested supervision.
            posix_kill(-$pid, SIGTERM);
            $grace = hrtime(true) + 300_000_000;
            do {
                usleep(10000);
                $status = proc_get_status($process);
            } while ($status['running'] && hrtime(true) < $grace);
        }
        // Reap descendants which outlived their immediate parent, even after normal completion.
        if ($groupExists) {
            posix_kill(-$pid, SIGKILL);
        }
        if ($status['running']) {
            proc_terminate($process, SIGKILL);
        }
        foreach ($pipes as $pipe) {
            fclose($pipe);
        }
        $closed = proc_close($process);
    }

    $exit = $status['exitcode'] >= 0 ? $status['exitcode'] : null;
    if ($exit === null && $reason === null && !$status['signaled'] && $closed >= 0) {
        $exit = $closed;
    }
    [$result, $reason] = match (true) {
        $reason !== null => ['FAIL', $reason],
        $status['signaled'] => ['FAIL', 'child_signal'],
        !str_starts_with($protocol, "session\n") => ['FAIL', 'worker_start_failed'],
        $exit === 77 => ['SKIP', 'child_skip'],
        $exit !== 0 => ['FAIL', 'child_exit'],
        $protocol !== "session\ncomplete\n" => ['FAIL', 'missing_completion'],
        default => ['PASS', null],
    };
    return [$result, $reason, $exit, hrtime(true) - $started];
}
