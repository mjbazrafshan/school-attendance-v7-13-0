<?php
declare(strict_types=1);

const QA_DATABASE_PREFLIGHT_SECONDS = 3.0;
const QA_HISTORY_HASH = '833ad1f8c3962ac0b384003b4879c05d9d4210e046929fd0d106c668828f57e5';

function qa_private_directory(string $dir, string $root): bool
{
    return realpath($dir) === $dir && is_dir($dir) && fileowner($dir) === posix_geteuid()
        && (fileperms($dir) & 0077) === 0 && $dir !== $root && !str_starts_with($dir, $root . '/');
}

function qa_private_file(string $file): bool
{
    return !is_link($file) && is_file($file) && fileowner($file) === posix_geteuid()
        && (fileperms($file) & 0077) === 0;
}

function qa_database_settings(?string $dir, string $root): array
{
    if ($dir === null) {
        return [null, 'database_configuration_missing'];
    }
    $file = $dir . '/database.json';
    if (!qa_private_directory($dir, $root) || !qa_private_file($file) || filesize($file) > 4096) {
        return [null, 'database_configuration_unsafe'];
    }
    $settings = json_decode((string) file_get_contents($file), true);
    if (!is_array($settings) || ($settings['disposable'] ?? null) !== true
        || ($settings['host'] ?? null) !== '127.0.0.1'
        || !is_int($settings['port'] ?? null) || $settings['port'] < 1024 || $settings['port'] > 65535
        || !is_string($settings['run'] ?? null) || !preg_match('/\A[a-f0-9]{16}\z/', $settings['run'])
        || !is_string($settings['password'] ?? null) || !preg_match('/\A[a-f0-9]{64}\z/', $settings['password'])
        || !is_string($settings['proof'] ?? null) || !preg_match('/\A[a-f0-9]{64}\z/', $settings['proof'])) {
        return [null, 'database_configuration_unsafe'];
    }

    $run = $settings['run'];
    $user = 'qa_' . $run;
    $metadata = 'qa_meta_' . $run;
    try {
        $pdo = new PDO('mysql:host=127.0.0.1;port=' . $settings['port'] . ';charset=utf8mb4',
            $user, $settings['password'], [PDO::ATTR_TIMEOUT => 3]);
    } catch (PDOException) {
        return [null, 'database_unavailable'];
    }

    try {
        $proof = $pdo->query("SELECT proof FROM `$metadata`.ownership WHERE id=1")->fetchColumn();
        $version = $pdo->query('SELECT VERSION()')->fetchColumn();
        if (!is_string($proof) || !hash_equals($settings['proof'], $proof)
            || !is_string($version) || !preg_match('/\A((?:10\.11|11\.4)\.\d+)-MariaDB\b/i', $version, $release)) {
            return [null, 'database_identity_unverified'];
        }
    } catch (PDOException) {
        return [null, 'database_identity_unverified'];
    }

    return [[
        'disposable' => true, 'host' => '127.0.0.1', 'port' => $settings['port'],
        'user' => $user, 'password' => $settings['password'], 'version' => $release[1],
        'database_scope' => $run,
    ], null];
}

function qa_database_preflight(?string $dir, string $root, string $temp, callable $interrupted): array
{
    if ($dir === null) {
        return [null, 'database_configuration_missing'];
    }

    $response = $temp . '/preflight.json';
    [$status, $reason] = qa_process(
        [PHP_BINARY, __DIR__ . '/child.php', __DIR__ . '/database_preflight.php', $dir, $root, $response],
        $root,
        ['TMPDIR' => $temp],
        QA_DATABASE_PREFLIGHT_SECONDS,
        $interrupted,
        false
    );
    if ($status !== 'PASS' || !qa_private_file($response)) {
        return [null, match ($reason) {
            'timeout' => 'database_preflight_timeout',
            'interrupted' => 'database_preflight_interrupted',
            default => 'database_preflight_failed',
        }];
    }

    $result = json_decode((string) file_get_contents($response), true, 512, JSON_THROW_ON_ERROR);
    if (!unlink($response)) {
        throw new RuntimeException('Cannot remove private preflight result');
    }
    return $result;
}

function qa_historical_schema(?string $dir, string $root): ?string
{
    $file = $dir . '/historical.sql';
    if ($dir === null || !qa_private_directory($dir, $root) || !qa_private_file($file)
        || hash_file('sha256', $file) !== QA_HISTORY_HASH) {
        return null;
    }
    return $file;
}

function qa_new_temp(string $root): string
{
    $base = realpath(sys_get_temp_dir());
    $dir = $base . '/school-qa-' . bin2hex(random_bytes(12));
    if ($base === false || $base === $root || str_starts_with($base, $root . '/') || !mkdir($dir, 0700)) {
        throw new RuntimeException('Cannot create private work directory outside checkout');
    }
    return $dir;
}

function qa_remove_temp(string $path): void
{
    if (is_dir($path) && !is_link($path)) {
        foreach (new FilesystemIterator($path) as $entry) {
            qa_remove_temp($entry->getPathname());
        }
        if (!rmdir($path)) {
            throw new RuntimeException('Cannot remove private QA directory');
        }
    } elseif (!unlink($path)) {
        throw new RuntimeException('Cannot remove private QA file');
    }
}
