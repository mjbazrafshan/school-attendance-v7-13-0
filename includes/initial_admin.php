<?php
declare(strict_types=1);

/** A deployment owner enables setup by replacing the example with a random secret. */
function initial_admin_setup_enabled(string $key): bool
{
    return strlen($key) >= 24 && strlen($key) <= 256
        && !str_starts_with($key, 'GENERATE_') && $key !== 'CHANGE_ME';
}

/** Creates only the first administrator, including when a previous admin is inactive. */
function initial_admin_create(PDO $pdo, string $configuredKey, array $input): int
{
    if (!initial_admin_setup_enabled($configuredKey)
        || !is_string($input['setup_key'] ?? null)
        || !hash_equals($configuredKey, $input['setup_key'])) {
        throw new RuntimeException('مجوز راه‌اندازی معتبر نیست.');
    }
    foreach (['username', 'first_name', 'last_name', 'password', 'password_confirm'] as $field) {
        if (!is_string($input[$field] ?? null)) {
            throw new RuntimeException('اطلاعات ساخت مدیر کامل نیست.');
        }
    }
    $username = trim($input['username']);
    $first = trim($input['first_name']);
    $last = trim($input['last_name']);
    if (preg_match('/\A[^\s\x00-\x1f\x7f]{1,80}\z/u', $username) !== 1
        || preg_match('/\A[^\x00-\x1f\x7f]{1,100}\z/u', $first) !== 1
        || preg_match('/\A[^\x00-\x1f\x7f]{1,100}\z/u', $last) !== 1) {
        throw new RuntimeException('نام و نام خانوادگی تا ۱۰۰ نویسه و نام کاربری بدون فاصله تا ۸۰ نویسه مجاز است.');
    }
    $password = $input['password'];
    if (strlen($password) < 10 || strlen($password) > 72 || str_contains($password, "\0")) {
        throw new RuntimeException('رمز عبور باید بین ۱۰ تا ۷۲ بایت باشد.');
    }
    if (!hash_equals($password, $input['password_confirm'])) {
        throw new RuntimeException('رمز عبور و تکرار آن یکسان نیستند.');
    }
    if ($pdo->inTransaction()) {
        throw new LogicException('ساخت مدیر باید در تراکنش مستقل انجام شود.');
    }
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $database = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
    $lockName = 'initial_admin_' . substr(hash('sha256', $database), 0, 40);
    $lock = $pdo->prepare('SELECT GET_LOCK(?, 5)');
    $lock->execute([$lockName]);
    if ((int)$lock->fetchColumn() !== 1) {
        throw new RuntimeException('راه‌اندازی دیگری در حال اجراست. دوباره تلاش کنید.');
    }
    try {
        $pdo->beginTransaction();
        $existing = $pdo->query("SELECT id FROM users WHERE role='admin' LIMIT 1 FOR UPDATE");
        if ($existing->fetchColumn() !== false) {
            throw new RuntimeException('مدیر اولیه قبلاً ساخته شده است.');
        }
        $insert = $pdo->prepare("INSERT INTO users
            (username,password_hash,role,first_name,last_name,active) VALUES (?,?,'admin',?,?,1)");
        $insert->execute([$username, $hash, $first, $last]);
        $id = (int)$pdo->lastInsertId();
        $pdo->commit();
        return $id;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    } finally {
        $release = $pdo->prepare('SELECT RELEASE_LOCK(?)');
        $release->execute([$lockName]);
    }
}
