<?php
declare(strict_types=1);

/** Private request storage under a parent whose directory entries are protected by the OS. */
final class ExportTempFiles
{
    private string $directory;
    private array $directoryIdentity;
    private array $files = [];

    public function __construct(string $temporaryRoot, array $webRoots)
    {
        [$parent, $uid] = self::privateLocation($temporaryRoot, $webRoots);
        $this->directory = rtrim($parent, '/') . '/school-export-' . bin2hex(random_bytes(16));
        if (!@mkdir($this->directory, 0700)) {
            throw new RuntimeException('Cannot create private export directory');
        }
        $stat = self::pathStat($this->directory);
        if ($stat === false || ($stat['mode'] & 0170777) !== 0040700 || $stat['uid'] !== $uid) {
            error_log('Export temporary directory identity could not be established.');
            throw new RuntimeException('Cannot establish private export directory');
        }
        $this->directoryIdentity = self::identity($stat);
    }

    /** Shared ownership and webroot policy for private, application-owned storage. */
    public static function privateLocation(string $path, array $webRoots): array
    {
        $uid = self::effectiveUid();
        $parent = self::trustedParent($path, $uid);
        foreach ($webRoots as $root) {
            if ($root === '') {
                continue;
            }
            $public = realpath($root);
            if ($public === false || str_starts_with(rtrim($parent, '/') . '/', rtrim($public, '/') . '/')) {
                throw new RuntimeException('Export temporary storage must be outside the webroot');
            }
        }

        return [$parent, $uid];
    }

    private static function effectiveUid(): int
    {
        if (function_exists('posix_geteuid')) {
            return posix_geteuid();
        }
        // Linux hosts can verify the worker identity even when the optional POSIX extension is disabled.
        $status = @file_get_contents('/proc/self/status');
        if ($status !== false && preg_match('/^Uid:[\t ]+\d+[\t ]+(\d+)[\t ]/m', $status, $matches) === 1) {
            return (int)$matches[1];
        }
        throw new RuntimeException('Cannot establish export process ownership');
    }

    private static function trustedParent(string $path, int $uid): string
    {
        $parent = '/' . ltrim(rtrim($path, '/'), '/');
        if (!str_starts_with($path, '/') || realpath($parent) !== $parent) {
            throw new RuntimeException('Untrusted export temporary parent');
        }
        // Check each component, including ancestors that can control the candidate parent entry.
        for ($directory = $parent; ; $directory = dirname($directory)) {
            $stat = self::pathStat($directory);
            if ($stat === false || ($stat['mode'] & 0170000) !== 0040000
                || !in_array($stat['uid'], [0, $uid], true)
                || (($stat['mode'] & 0022) !== 0 && ($stat['mode'] & 01000) === 0)) {
                throw new RuntimeException('Untrusted export temporary parent');
            }
            if ($directory === '/') {
                return $parent;
            }
        }
    }

    private static function pathStat(string $path): array|false
    {
        clearstatcache(true, $path);
        return @lstat($path);
    }

    private static function identity(array $stat): array
    {
        return [$stat['dev'], $stat['ino'], $stat['uid'], $stat['mode'] & 0170000];
    }

    private static function matches(string $path, array $identity): bool
    {
        $stat = self::pathStat($path);
        return $stat !== false && self::identity($stat) === $identity;
    }

    public function create(): string
    {
        if (!self::matches($this->directory, $this->directoryIdentity)) {
            throw new RuntimeException('Export temporary directory identity changed');
        }
        $path = $this->directory . '/' . count($this->files);
        $file = @fopen($path, 'x+b');
        if ($file === false) {
            throw new RuntimeException('Cannot create private export file');
        }
        try {
            $stat = @fstat($file);
            if ($stat === false || ($stat['mode'] & 0170000) !== 0100000 || $stat['uid'] !== $this->directoryIdentity[2]) {
                error_log('Export temporary file identity could not be established.');
                throw new RuntimeException('Cannot establish private export file');
            }
            $this->files[$path] = self::identity($stat);
            if (!self::matches($path, $this->files[$path]) || !@chmod($path, 0600)) {
                throw new RuntimeException('Cannot secure private export file');
            }
        } finally {
            fclose($file);
        }
        return $path;
    }

    public function cleanup(): void
    {
        if (!self::matches($this->directory, $this->directoryIdentity)) {
            error_log('Export temporary directory identity changed during cleanup.');
            return;
        }
        foreach ($this->files as $path => $identity) {
            if (!self::matches($path, $identity)) {
                error_log('Export temporary file identity changed during cleanup.');
                continue;
            }
            if (!@unlink($path)) {
                error_log('Export temporary file cleanup failed.');
            }
        }
        if (!@rmdir($this->directory)) {
            error_log('Export temporary directory cleanup failed.');
        }
    }
}

/** The request keeps abort handling enabled until its temporary files have been cleaned up. */
function export_stream_zip(string $path, int $length): void
{
    if (@readfile($path) !== $length || connection_aborted()) {
        throw new RuntimeException('ZIP download interrupted');
    }
}
