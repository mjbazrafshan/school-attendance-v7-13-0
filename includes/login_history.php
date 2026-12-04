<?php
/**
 * Login history: records successful authentication only, on the Iran-local SQL clock.
 * A failed history write MUST NOT prevent a valid user from entering the school system.
 * No password, OTP, session token, cookie or X-Forwarded-For header is stored.
 */
declare(strict_types=1);

function login_history_record(PDO $pdo, int $userId, string $role, string $method): void
{
    if ($userId < 1 || !in_array($role, ['admin','teacher','student'], true)
        || !in_array($method, ['password','student_otp'], true)) return;
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    if (filter_var($ip, FILTER_VALIDATE_IP) === false) $ip = null;
    $agent = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    // Prevent invalid UTF-8 from causing a database failure or log injection.
    if (preg_match('//u', $agent) !== 1) $agent = '';
    $agent = function_exists('mb_substr') ? mb_substr($agent, 0, 255, 'UTF-8') : preg_replace('/^(.{0,255}).*/us', '$1', $agent);
    try {
        $st=$pdo->prepare('INSERT INTO user_login_history (user_id,role_snapshot,login_method,ip_address,user_agent) VALUES (?,?,?,?,?)');
        $st->execute([$userId,$role,$method,$ip,$agent]);
    } catch (Throwable $ex) {
        // Avoid an outage if a deployment has not run the migration yet.
        error_log('Login history write failed: '.get_class($ex));
    }
}

function login_history_datetime_fa(string $dateTime): string
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $dateTime)) return '—';
    return jalali_date_display(substr($dateTime,0,10)).' · '.persian_digits(substr($dateTime,11,8));
}

/** Return prepared predicate and parameters, with half-open date intervals. */
function login_history_filters(array $input): array
{
    $role = isset($input['role']) && is_string($input['role']) ? $input['role'] : 'all';
    if (!in_array($role,['all','student','staff','teacher','admin'],true)) $role='all';
    $method=isset($input['method']) && is_string($input['method']) ? $input['method'] : 'all';
    if (!in_array($method,['all','password','student_otp'],true)) $method='all';
    $fromRaw=is_string($input['from']??null)?trim($input['from']):'';
    $toRaw=is_string($input['to']??null)?trim($input['to']):'';
    $from=$fromRaw!==''?ui_date_to_gregorian($fromRaw):null;
    $to=$toRaw!==''?ui_date_to_gregorian($toRaw):null;
    if (($fromRaw!=='' && $from===null) || ($toRaw!=='' && $to===null)) throw new InvalidArgumentException('تاریخ واردشده معتبر نیست.');
    if ($from!==null && $to!==null && $from>$to) throw new InvalidArgumentException('تاریخ شروع نباید بعد از پایان باشد.');
    $search=is_string($input['q']??null)?trim($input['q']):'';
    if (preg_match('//u',$search)!==1 || strlen($search)>160) throw new InvalidArgumentException('عبارت جستجو نامعتبر یا بیش از حد طولانی است.');
    $where=[];$args=[];
    if ($role==='staff') $where[]="h.role_snapshot IN ('admin','teacher')";
    elseif ($role!=='all') {$where[]='h.role_snapshot=?';$args[]=$role;}
    if ($method!=='all') {$where[]='h.login_method=?';$args[]=$method;}
    if ($from!==null) {$where[]='h.logged_at>=?';$args[]=$from.' 00:00:00';}
    if ($to!==null) {$where[]='h.logged_at<?';$args[]=(new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d').' 00:00:00';}
    if ($search!=='') {
        // Use exact username, student code, or name substring; escape wildcard tokens.
        $needle=str_replace(['!','%','_'],['!!','!%','!_'],$search);
        $where[]="(u.username LIKE ? ESCAPE '!' OR CONCAT(u.first_name,' ',u.last_name) LIKE ? ESCAPE '!' OR s.student_code LIKE ? ESCAPE '!')";
        foreach(range(1,3) as $unused) $args[]='%'.$needle.'%';
    }
    return ['where'=>$where?' WHERE '.implode(' AND ',$where):'','args'=>$args,'role'=>$role,'method'=>$method,'from'=>$from,'to'=>$to,'q'=>$search];
}

function login_history_csv_safe(mixed $v): string
{
    $s=(string)$v;
    // Spreadsheet formula injection defense (including leading spaces or control characters).
    if (preg_match('/^[\s\x00-\x1f]*[=+@\-]/u',$s)) return "'".$s;
    return $s;
}
