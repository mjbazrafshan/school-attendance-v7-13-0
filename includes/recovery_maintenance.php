<?php
declare(strict_types=1);

require_once __DIR__ . '/export_temp_files.php';

final class RecoveryUnavailable extends RuntimeException {}

/** A gate protects admission and persistent state. Request locks protect the full PHP lifecycle. */
final class RecoveryMaintenance
{
    public const PREVIEW_TTL = 900;

    private string $directory;
    private int $uid;
    private array $identity;
    private $gate;
    private $requests;
    private bool $admitted = false;
    private bool $maintenance = false;

    public function __construct(string $appRoot, string $parent, string $webroot)
    {
        [$parent, $this->uid] = ExportTempFiles::privateLocation($parent, [$appRoot, $webroot]);
        $this->directory = rtrim($parent, '/') . '/school-recovery-' . substr(hash('sha256', $appRoot), 0, 32);
        @mkdir($this->directory, 0700);
        $stat = $this->stat($this->directory);
        if ($stat === false || ($stat['mode'] & 0170777) !== 0040700 || $stat['uid'] !== $this->uid) {
            throw new RecoveryUnavailable();
        }
        $this->identity = [$stat['dev'], $stat['ino'], $stat['uid'], $stat['mode']];
        $this->gate = $this->open('gate.lock', 'c+b');
        $this->requests = $this->open('requests.lock', 'c+b');
    }

    private function stat(string $path): array|false
    {
        clearstatcache(true, $path);
        return @lstat($path);
    }

    private function path(string $name): string
    {
        $stat = $this->stat($this->directory);
        if ($stat === false || [$stat['dev'], $stat['ino'], $stat['uid'], $stat['mode']] !== $this->identity) {
            throw new RecoveryUnavailable();
        }
        return $this->directory . '/' . $name;
    }

    private function ownedFile(array|false $stat): bool
    {
        return $stat !== false && ($stat['mode'] & 0170777) === 0100600
            && $stat['uid'] === $this->uid && $stat['nlink'] === 1;
    }

    private function open(string $name, string $mode)
    {
        $path = $this->path($name);
        $before = $this->stat($path);
        if ($before !== false && !$this->ownedFile($before)) throw new RecoveryUnavailable();
        $mask = umask(0077);
        try {
            $handle = @fopen($path, $mode);
        } finally {
            umask($mask);
        }
        if ($handle === false) throw new RecoveryUnavailable();
        $opened = fstat($handle);
        $current = $this->stat($path);
        if (!$this->ownedFile($opened) || !$this->ownedFile($current)
            || $opened['dev'] !== $current['dev'] || $opened['ino'] !== $current['ino']) {
            fclose($handle);
            throw new RecoveryUnavailable();
        }
        return $handle;
    }

    private function waitFor($handle, int $kind, int $milliseconds): bool
    {
        $deadline = hrtime(true) + $milliseconds * 1000000;
        do {
            if (@flock($handle, $kind | LOCK_NB)) return true;
            if (hrtime(true) >= $deadline) return false;
            usleep(5000);
        } while (true);
    }

    private function marked(): bool
    {
        // Any entry, including an unexpected type, closes admission.
        return $this->stat($this->path('maintenance')) !== false;
    }

    public function admit(): void
    {
        if ($this->marked() || !$this->waitFor($this->gate, LOCK_EX, 100)) throw new RecoveryUnavailable();
        try {
            if ($this->marked() || !@flock($this->requests, LOCK_SH | LOCK_NB)) throw new RecoveryUnavailable();
            $this->admitted = true;
        } finally {
            flock($this->gate, LOCK_UN);
        }
    }

    public function begin(callable $closeSession, int $milliseconds = 5000, ?string $upgradeId = null): void
    {
        // An admitted request must never wait for the gate while retaining its shared lock.
        if (!$this->admitted || !@flock($this->gate, LOCK_EX | LOCK_NB)) throw new RecoveryUnavailable();
        if ($this->marked()) throw new RecoveryUnavailable();
        $marker = $this->open('maintenance', 'x+b');
        $this->maintenance = true;
        try {
            if ($upgradeId !== null && (fwrite($marker,$upgradeId)!==strlen($upgradeId) || !fflush($marker))) {
                throw new RecoveryUnavailable();
            }
            if (!@fsync($marker)) throw new RecoveryUnavailable();
            $closeSession();
            if (!flock($this->requests, LOCK_UN)) throw new RecoveryUnavailable();
            $this->admitted = false;
            if (!$this->waitFor($this->requests, LOCK_EX, $milliseconds)) throw new RecoveryUnavailable();
        } catch (Throwable $failure) {
            if ($upgradeId === null) $this->complete(); // No restore transaction has started.
            throw $failure;
        } finally {
            fclose($marker);
        }
    }

    /** Release the persistent marker only on a known outcome. Locks remain held until request exit. */
    public function complete(): void
    {
        if (!$this->maintenance) throw new LogicException('Maintenance marker is not owned by this request');
        $path = $this->path('maintenance');
        if (!$this->ownedFile($this->stat($path)) || !@unlink($path)) throw new RecoveryUnavailable();
        $this->maintenance = false;
    }

    /** Leave the marker in place after this CLI process releases its exclusive locks. */
    public function beginUpgrade(): string
    {
        if (PHP_SAPI !== 'cli') throw new RecoveryUnavailable();
        $id = bin2hex(random_bytes(32));
        $this->admit();
        $this->begin(static function (): void {},5000,$id);
        return $id;
    }

    /** Reacquire exclusive ownership of an interrupted ATT-001 maintenance window. */
    public function holdUpgrade(): string
    {
        if (PHP_SAPI !== 'cli' || $this->admitted || !@flock($this->gate,LOCK_EX|LOCK_NB)
            || !@flock($this->requests,LOCK_EX|LOCK_NB)) throw new RecoveryUnavailable();
        $marker = $this->open('maintenance','rb');
        try {
            $id = stream_get_contents($marker,65);
            if (!is_string($id) || !preg_match('/\A[a-f0-9]{64}\z/',$id)) throw new RecoveryUnavailable();
        } finally {
            fclose($marker);
        }
        $this->maintenance = true;
        return $id;
    }

    /** Called under the service UID only after manual verification of the database outcome. */
    public function operatorReopen(): void
    {
        if (PHP_SAPI !== 'cli' || $this->admitted || !@flock($this->gate, LOCK_EX | LOCK_NB)
            || !@flock($this->requests, LOCK_EX | LOCK_NB)) throw new RecoveryUnavailable();
        $path = $this->path('maintenance');
        $stat = $this->stat($path);
        if (!$this->ownedFile($stat) || $stat['size']!==0 || !@unlink($path)) throw new RecoveryUnavailable();
    }

    public function storePreview(string $bytes): string
    {
        $name = 'preview-' . bin2hex(random_bytes(16));
        $handle = $this->open($name, 'x+b');
        try {
            if (@fwrite($handle, $bytes) !== strlen($bytes) || !@fflush($handle)) throw new RecoveryUnavailable();
        } catch (Throwable $failure) {
            $this->dropPreview($name);
            throw $failure;
        } finally {
            fclose($handle);
        }
        return $name;
    }

    public function readPreview(string $name, int $limit): string
    {
        if (!preg_match('/\Apreview-[a-f0-9]{32}\z/', $name)) throw new RecoveryUnavailable();
        $handle = $this->open($name, 'rb');
        try {
            $bytes = @stream_get_contents($handle, $limit + 1);
            if ($bytes === false || strlen($bytes) > $limit) throw new RecoveryUnavailable();
            return $bytes;
        } finally {
            fclose($handle);
        }
    }

    public function dropPreview(string $name): void
    {
        if (!preg_match('/\Apreview-[a-f0-9]{32}\z/', $name)) throw new RecoveryUnavailable();
        $path = $this->path($name);
        $stat = $this->stat($path);
        if ($stat !== false && (!$this->ownedFile($stat) || !@unlink($path))) throw new RecoveryUnavailable();
    }

    public function prunePreviews(int $now): void
    {
        foreach (new FilesystemIterator($this->path('.'), FilesystemIterator::SKIP_DOTS) as $entry) {
            $name = $entry->getFilename();
            if (!preg_match('/\Apreview-[a-f0-9]{32}\z/', $name)) continue;
            $stat = $this->stat($entry->getPathname());
            if ($this->ownedFile($stat) && $stat['mtime'] + self::PREVIEW_TTL <= $now) {
                try {
                    $this->dropPreview($name);
                } catch (RecoveryUnavailable) {
                    error_log('Recovery preview cleanup requires operator attention.');
                }
            }
        }
    }
}

function recovery_unavailable(): never
{
    http_response_code(503);
    header('Retry-After: 120');
    header('Cache-Control: no-store');
    header('Content-Type: text/plain; charset=utf-8');
    exit('سامانه در دوره نگهداری است یا وضعیت بازیابی به بررسی مسئول سامانه نیاز دارد.');
}
