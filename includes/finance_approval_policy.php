<?php
declare(strict_types=1);

final class FinanceApprovalPolicy
{
    public const DUAL = 'dual_admin';
    public const SINGLE = 'single_admin';
    private const SESSION_KEY = 'finance_approval_confirmation';

    /** Acquire the singleton before student locks and before any consistent read. */
    public static function lock(PDO $pdo, bool $exclusive): void
    {
        $lock = $exclusive ? ' FOR UPDATE' : ' LOCK IN SHARE MODE';
        if (!$pdo->query('SELECT id FROM finance_settings WHERE id=1'.$lock)->fetchColumn()) {
            throw new RuntimeException('تنظیمات مالی در دسترس نیست.');
        }
    }

    public const INVALID_HISTORY = 'زنجیرهٔ تغییر سیاست مالی نامعتبر است. بررسی مسئول سامانه لازم است.';

    /** Transactional callers acquire the singleton before any snapshot read. */
    public static function state(PDO $pdo): array
    {
        if ($pdo->inTransaction()) return self::readHistory($pdo);
        $pdo->beginTransaction();
        try {
            self::lock($pdo,false);
            $state=self::readHistory($pdo);
            $pdo->commit();
            return $state;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    private static function readHistory(PDO $pdo): array
    {
        $rows=$pdo->query("SELECT id,entity_id,entity_type,action_key,reason FROM finance_audit_events
            WHERE entity_type='finance_approval_policy' ORDER BY id");
        $mode=self::DUAL;
        $revision='0';
        foreach ($rows as $row) {
            $next=$mode===self::DUAL ? self::SINGLE : self::DUAL;
            if ($row['entity_type']!=='finance_approval_policy' || (string)$row['entity_id']!=='1'
                || $row['action_key']!=='finance.policy.'.$mode.'.'.$next || !is_string($row['reason'])) {
                throw new RuntimeException(self::INVALID_HISTORY);
            }
            try {
                self::reason($row['reason']);
            } catch (RuntimeException $e) {
                throw new RuntimeException(self::INVALID_HISTORY);
            }
            $mode=$next;
            $revision=(string)$row['id'];
        }
        return ['mode'=>$mode,'revision'=>$revision];
    }

    public static function requireAdmin(PDO $pdo, int $actor, bool $lock = false): array
    {
        $q = $pdo->prepare("SELECT id,password_hash FROM users WHERE id=? AND role='admin' AND active=1".($lock ? ' LOCK IN SHARE MODE' : ''));
        $q->execute([$actor]);
        $user = $q->fetch(PDO::FETCH_ASSOC);
        if (!$user) throw new RuntimeException('این تصمیم به مدیر فعال سامانه نیاز دارد.');
        return $user;
    }

    public static function reason(string $reason): string
    {
        // A visible character is required. Keep joiners and combining marks in meaningful text.
        if (preg_match('//u',$reason)!==1) throw new RuntimeException('کدگذاری دلیل نامعتبر است.');
        $reason=trim($reason);
        if (preg_match('/[^\p{Z}\p{C}\p{M}\x{115F}\x{1160}\x{2800}\x{3164}\x{FFA0}]/u',$reason)!==1
            || mb_strlen($reason,'UTF-8')>500) {
            throw new RuntimeException('دلیل معنادار با حداکثر ۵۰۰ نویسه الزامی است.');
        }
        return $reason;
    }

    public static function change(PDO $pdo, int $actor, string $next, string $revision, string $password, string $reason): void
    {
        if (!in_array($next,[self::DUAL,self::SINGLE],true)) throw new RuntimeException('سیاست مالی نامعتبر است.');
        $reason = self::reason($reason);
        $pdo->beginTransaction();
        try {
            self::lock($pdo,true);
            $active = self::state($pdo);
            self::verifyPassword($pdo,$actor,$password);
            if ($revision !== $active['revision'] || $next === $active['mode']) {
                throw new RuntimeException('سیاست یا فرم تغییر کرده است. صفحه را دوباره باز کنید.');
            }
            $q = $pdo->prepare("INSERT INTO finance_audit_events(actor_id,action_key,entity_type,entity_id,reason)
                VALUES(?,?,'finance_approval_policy',1,?)");
            $q->execute([$actor,'finance.policy.'.$active['mode'].'.'.$next,$reason]);
            $pdo->commit();
            unset($_SESSION[self::SESSION_KEY]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    public static function confirmSelf(PDO $pdo, int $actor, string $kind, int $request, string $password): void
    {
        unset($_SESSION[self::SESSION_KEY]);
        $table = match ($kind) {
            'discount' => 'finance_adjustment_requests',
            'refund' => 'finance_refund_requests',
            default => throw new LogicException('Unsupported financial confirmation.'),
        };
        $pdo->beginTransaction();
        try {
            self::lock($pdo,false);
            $state = self::state($pdo);
            if ($state['mode'] !== self::SINGLE) throw new RuntimeException('تأیید درخواست خود به سیاست تک‌مدیر نیاز دارد.');
            $identity = self::verifyPassword($pdo,$actor,$password);
            $q = $pdo->prepare("SELECT id FROM $table WHERE id=? AND requested_by=? AND state='pending'");
            $q->execute([$request,$actor]);
            if (!$q->fetchColumn()) throw new RuntimeException('درخواست برای تأیید مجدد در دسترس نیست.');
            $pdo->commit();
            $_SESSION[self::SESSION_KEY] = $identity + [
                'actor'=>$actor,'kind'=>$kind,'request'=>$request,'decision'=>'approve',
                'token'=>bin2hex(random_bytes(32)),'revision'=>$state['revision'],'expires'=>time()+180,
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    public static function pendingToken(int $actor, string $kind, int $request): ?string
    {
        $record = $_SESSION[self::SESSION_KEY] ?? [];
        if (($record['actor'] ?? null) !== $actor || ($record['kind'] ?? null) !== $kind
            || ($record['request'] ?? null) !== $request || ($record['expires'] ?? 0) <= time()
            || ($record['session'] ?? null) !== session_id()) return null;
        return $record['token'];
    }

    /** The caller already holds the policy lock, student lock and authoritative request row. */
    public static function approve(PDO $pdo, array $state, int $actor, string $kind, int $request, int $requester, ?string $token): string
    {
        $self = $actor === $requester;
        if ($self && $state['mode'] === self::DUAL) {
            throw new RuntimeException('در حالت دومدیر، تأیید درخواست به مدیر دیگری نیاز دارد.');
        }
        if ($self) {
            $record = $_SESSION[self::SESSION_KEY] ?? [];
            if ($token === null || !isset($record['token']) || !hash_equals($record['token'],$token)) {
                throw new RuntimeException('تأیید مجدد معتبر برای این درخواست لازم است.');
            }
            // Burn the proof while PHP still holds this session's write lock, even if the DB rolls back.
            unset($_SESSION[self::SESSION_KEY]);
            $user = self::requireAdmin($pdo,$actor,true);
            $identity = self::sessionIdentity($pdo,$actor,$user['password_hash']);
            if ($record['actor'] !== $actor || $record['kind'] !== $kind || $record['request'] !== $request
                || $record['decision'] !== 'approve' || $record['revision'] !== $state['revision'] || $record['expires'] <= time()
                || array_intersect_key($record,$identity) !== $identity) {
                throw new RuntimeException('اعتبار تأیید مجدد پایان یافته است. دوباره رمز را تأیید کنید.');
            }
        } else {
            self::requireAdmin($pdo,$actor,true);
            $q = $pdo->prepare("SELECT id FROM users WHERE id=? AND role='admin' LOCK IN SHARE MODE");
            $q->execute([$requester]);
            if (!$q->fetchColumn()) throw new RuntimeException('هویت مدیر درخواست‌کننده نیازمند بررسی است.');
        }
        return $state['mode'].'.'.($self ? 'self' : 'distinct');
    }

    private static function verifyPassword(PDO $pdo, int $actor, string $password): array
    {
        $user = self::requireAdmin($pdo,$actor,true);
        $identity = self::sessionIdentity($pdo,$actor,$user['password_hash']);
        if ($password === '' || strlen($password)>4096 || !password_verify($password,$user['password_hash'])) {
            throw new RuntimeException('تأیید رمز عبور انجام نشد.');
        }
        return $identity;
    }

    private static function sessionIdentity(PDO $pdo, int $actor, string $passwordHash): array
    {
        $generation = $pdo->query('SELECT auth_generation FROM system_security_state WHERE id=1 LOCK IN SHARE MODE')->fetchColumn();
        $start = (int)($_SESSION['_auth_since'] ?? 0);
        $seen = (int)($_SESSION['_last_seen'] ?? 0);
        if (session_status() !== PHP_SESSION_ACTIVE || $actor !== (int)($_SESSION['user_id'] ?? 0)
            || !is_string($generation) || !hash_equals($generation,(string)($_SESSION['_security_generation'] ?? ''))
            || $start < time()-43200 || $seen < time()-1800) {
            throw new RuntimeException('نشست مدیر اعتبار ندارد. دوباره وارد شوید.');
        }
        return ['session'=>session_id(),'generation'=>$generation,'auth_since'=>$start,'password_fingerprint'=>hash('sha256',$passwordHash)];
    }
}
