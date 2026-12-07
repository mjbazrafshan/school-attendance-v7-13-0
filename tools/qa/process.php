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
                $protocol = substr($protocol . $chunk, 0, 1024);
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
    // Only relay the bounded, field-allowlisted diagnostic records. Worker stdout
    // and stderr may contain request details and remain subject to the verbose policy.
    $diagnostic = null;
    $storageReason = null;
    if ($exit === 78 && preg_match(
        '/\Asession\n(SEC002_STORAGE reason=(temporary_(?:directory_unavailable|capacity_unavailable|not_writable|storage_insufficient)) available_bytes=[0-9]+ required_bytes=[0-9]+)\n\z/',
        $protocol, $matches
    )) {
        [, $diagnostic, $storageReason] = $matches;
    } elseif ($exit === 1 && preg_match(
        '/\Asession\n(SEC002_REJECTION case=[a-z0-9_]+\.[a-z0-9_]+ '
        . 'failed=(?:http_status|rejection_message|download_header|temporary_resources)'
        . '(?:,(?:http_status|rejection_message|download_header|temporary_resources)){0,3} '
        . 'expected_status=200 actual_status=[0-9]{1,3} message_present=[01] download_header_present=[01] '
        . 'temp_readable=[01] temp_other_entries=[0-9]+ sentinel_intact=[01] duration_ms=[0-9]+)\n\z/',
        $protocol, $matches
    )) {
        $diagnostic = $matches[1];
    }

    [$result, $reason] = match (true) {
        $reason !== null => ['FAIL', $reason],
        $status['signaled'] => ['FAIL', 'child_signal'],
        !str_starts_with($protocol, "session\n") => ['FAIL', 'worker_start_failed'],
        $storageReason !== null => ['BLOCKED', $storageReason],
        $exit === 77 => ['SKIP', 'child_skip'],
        $exit !== 0 => ['FAIL', 'child_exit'],
        $protocol !== "session\ncomplete\n" => ['FAIL', 'missing_completion'],
        default => ['PASS', null],
    };
    return [$result, $reason, $exit, hrtime(true) - $started, $diagnostic];
}
