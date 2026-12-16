<?php
/** Personnel credentials only. Loading this file never opens a database connection. */
declare(strict_types=1);

/** auth_version is INT UNSIGNED in schema.sql and the existing password-state upgrade. */
const PERSONNEL_PASSWORD_AUTH_VERSION_MAX = 4294967295;

/** PDOException also extends RuntimeException; never expose its diagnostic message. */
function personnel_password_error_message(Throwable $error): string
{
    if ($error instanceof RuntimeException && !($error instanceof PDOException)) return $error->getMessage();
    return 'عملیات انجام نشد. اطلاعات ورودی و اتصال دیتابیس را بررسی کنید.';
}

/** Limits are bytes (strlen), not Unicode characters. Existing hashes remain verifiable. */
function personnel_password_validate(string $password, bool $reset = true): void
{
    $minimum = $reset ? 12 : 10;
    if (strlen($password) < $minimum || strlen($password) > 72 || str_contains($password, "\0")
        || ($reset && (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)))) {
        throw new RuntimeException($reset
            ? 'رمز باید ۱۲ تا ۷۲ بایت و شامل حرف انگلیسی و عدد باشد.'
            : 'رمز حساب جدید باید ۱۰ تا ۷۲ بایت باشد.');
    }
}

/** Savepoints keep a failed operation atomic without committing or aborting the caller's row. */
function personnel_password_transaction(PDO $pdo, callable $operation): mixed
{
    $owned = !$pdo->inTransaction();
    $savepoint = 'personnel_password_' . bin2hex(random_bytes(6));
    if ($owned) $pdo->beginTransaction();
    else $pdo->exec('SAVEPOINT ' . $savepoint);
    try {
        $result = $operation();
        if ($owned) $pdo->commit();
        else $pdo->exec('RELEASE SAVEPOINT ' . $savepoint);
        return $result;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            if ($owned) $pdo->rollBack();
            else {
                $pdo->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
                $pdo->exec('RELEASE SAVEPOINT ' . $savepoint);
            }
        }
        throw $error;
    }
}

/** Shared actor lock allows concurrent administrators but prevents concurrent role revocation. */
function personnel_password_require_admin(PDO $pdo, int $actorId): void
{
    if (!$pdo->inTransaction()) throw new LogicException('Personnel operation requires a transaction');
    $q = $pdo->prepare('SELECT role,active FROM users WHERE id=? LOCK IN SHARE MODE');
    $q->execute([$actorId]);
    $actor = $q->fetch(PDO::FETCH_ASSOC);
    if (!$actor || $actor['role'] !== 'admin' || (int)$actor['active'] !== 1) {
        throw new RuntimeException('فقط مدیر اصلی فعال اجازه این عملیات را دارد.');
    }
}

function personnel_password_lock_target(PDO $pdo, int $userId): array
{
    if (!$pdo->inTransaction()) throw new LogicException('Personnel operation requires a transaction');
    $q = $pdo->prepare("SELECT id,password_hash,active FROM users WHERE id=? AND role='teacher' FOR UPDATE");
    $q->execute([$userId]);
    $target = $q->fetch(PDO::FETCH_ASSOC);
    if (!$target) throw new RuntimeException('حساب پرسنل یافت نشد.');
    return $target;
}

/** Internal: caller holds users FOR UPDATE. Missing state means generation 1, so first revoke is 2. */
function personnel_password_advance(PDO $pdo, int $userId, ?bool $mustChange): int
{
    if (!$pdo->inTransaction()) throw new LogicException('Personnel operation requires a transaction');
    $q = $pdo->prepare('SELECT auth_version FROM personnel_password_state WHERE user_id=? FOR UPDATE');
    $q->execute([$userId]);
    $current = $q->fetchColumn();
    if ($current !== false && ($current >= PERSONNEL_PASSWORD_AUTH_VERSION_MAX || $current >= PHP_INT_MAX)) {
        throw new RuntimeException('ظرفیت نسل نشست این حساب تکمیل شده است؛ برای بررسی با مدیر سامانه هماهنگ کنید.');
    }
    $sql = 'INSERT INTO personnel_password_state(user_id,auth_version,must_change_password) VALUES(?,2,?) '
        . 'ON DUPLICATE KEY UPDATE auth_version=auth_version+1';
    if ($mustChange !== null) $sql .= ',must_change_password=VALUES(must_change_password)';
    $pdo->prepare($sql)->execute([$userId, (int)($mustChange ?? false)]);
    $q = $pdo->prepare('SELECT auth_version FROM personnel_password_state WHERE user_id=?');
    $q->execute([$userId]);
    return (int)$q->fetchColumn();
}

function personnel_password_admin_reset(PDO $pdo, int $actorId, int $userId, string $password): int
{
    personnel_password_validate($password);
    return personnel_password_transaction($pdo, function () use ($pdo, $actorId, $userId, $password): int {
        personnel_password_require_admin($pdo, $actorId);
        personnel_password_lock_target($pdo, $userId);
        $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($password, PASSWORD_DEFAULT), $userId]);
        $version = personnel_password_advance($pdo, $userId, true);
        $pdo->prepare("INSERT INTO personnel_password_events(user_id,actor_user_id,action) VALUES(?,?,'admin_reset')")->execute([$userId, $actorId]);
        return $version;
    });
}

function personnel_password_self_change(PDO $pdo, int $userId, string $old, string $password): int
{
    personnel_password_validate($password);
    return personnel_password_transaction($pdo, function () use ($pdo, $userId, $old, $password): int {
        $target = personnel_password_lock_target($pdo, $userId);
        $hash = (string)$target['password_hash'];
        if ((int)$target['active'] !== 1 || !password_verify($old, $hash)) throw new RuntimeException('رمز فعلی صحیح نیست.');
        if (password_verify($password, $hash)) throw new RuntimeException('رمز جدید باید با رمز فعلی متفاوت باشد.');
        $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($password, PASSWORD_DEFAULT), $userId]);
        $version = personnel_password_advance($pdo, $userId, false);
        $pdo->prepare("INSERT INTO personnel_password_events(user_id,actor_user_id,action) VALUES(?,?,'self_change')")->execute([$userId, $userId]);
        return $version;
    });
}

/** Invalidate grants in the account transaction, including before any future loss of teacher role.
 * Job titles are profile labels, not users.role. Never use auth_version for educational rights.
 */
function personnel_invalidate_history_access(PDO $pdo, int $userId): void
{
    if (!$pdo->inTransaction()) throw new LogicException('Account transaction required');
    $q = $pdo->prepare("UPDATE users SET history_access_epoch=history_access_epoch+1
        WHERE id=? AND role='teacher' AND history_access_epoch < 9223372036854775807");
    $q->execute([$userId]);
    if ($q->rowCount()!==1) throw new RuntimeException('ابطال دسترسی تاریخی حساب انجام نشد.');
}

/** Caller owns transaction AND existing resource-level activation permission (including delegates). */
function personnel_password_set_active(PDO $pdo, int $userId, int $active): void
{
    if (!$pdo->inTransaction()) throw new LogicException('Personnel operation requires a transaction');
    if (!in_array($active, [0, 1], true)) throw new LogicException('Invalid personnel active state');
    personnel_password_transaction($pdo, function () use ($pdo, $userId, $active): void {
        $target = personnel_password_lock_target($pdo, $userId);
        if ((int)$target['active'] === $active) return;
        personnel_invalidate_history_access($pdo, $userId);
        personnel_password_advance($pdo, $userId, null);
        $pdo->prepare("UPDATE users SET active=? WHERE id=? AND role='teacher'")->execute([$active, $userId]);
    });
}

/** Registration approval: hash read from the locked verified request, never supplied by HTTP.
 * Preserve its existing self-selected-password/forced-change semantics and registration audit.
 * The approving caller owns the transaction, identity matching, profile and approval event.
 */
function personnel_password_registration_activate(PDO $pdo, int $actorId, int $userId, string $storedHash): void
{
    if (!$pdo->inTransaction()) throw new LogicException('Personnel operation requires a transaction');
    personnel_password_transaction($pdo, function () use ($pdo, $actorId, $userId, $storedHash): void {
        personnel_password_require_admin($pdo, $actorId);
        $target = personnel_password_lock_target($pdo, $userId);
        if (!(int)$target['active']) personnel_invalidate_history_access($pdo, $userId);
        if (!password_get_info($storedHash)['algo']) throw new RuntimeException('رمز ثبت‌شده معتبر نیست.');
        personnel_password_advance($pdo, $userId, null);
        $pdo->prepare("UPDATE users SET active=1,password_hash=? WHERE id=? AND role='teacher'")->execute([$storedHash, $userId]);
    });
}
