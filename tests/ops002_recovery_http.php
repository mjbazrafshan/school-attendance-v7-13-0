<?php
/** Real web route and cross-process request-admission tests on synthetic staging. */
declare(strict_types=1);

define('OPS002_HELPERS_ONLY', true);
require __DIR__ . '/ops002_transfer.php';
require __DIR__ . '/../includes/recovery_maintenance.php';

const OPS_ROUTE = '/admin/data_backup.php';

function ops_server(string $app, string $work): array
{
    $listener = stream_socket_server('tcp://127.0.0.1:0');
    if ($listener === false) throw new RuntimeException('No test listener');
    $address = stream_socket_get_name($listener, false);
    fclose($listener);
    $process = proc_open([PHP_BINARY, '-d', "session.save_path=$work/sessions", '-d', 'display_errors=1',
        '-S', $address, '-t', $app, "$work/router.php"],
        [0=>['file','/dev/null','r'],1=>['file',"$work/http.log",'a'],2=>['file',"$work/http.log",'a']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start test server');
    try {
        ops_until(static function () use ($address): bool {
            $socket = @stream_socket_client("tcp://$address", $errno, $error, 0.1);
            if ($socket === false) return false;
            fclose($socket);
            return true;
        });
        return [$address, $process];
    } catch (Throwable $failure) {
        proc_terminate($process);
        proc_close($process);
        throw $failure;
    }
}

function ops_until(callable $condition): void
{
    $limit = hrtime(true) + 3_000_000_000;
    do {
        if ($condition()) return;
        usleep(10000);
    } while (hrtime(true) < $limit);
    throw new RuntimeException('Synthetic request did not reach synchronization point');
}

function ops_request_async(string $address, string $path, string $cookie = '', ?array $form = null)
{
    $socket = stream_socket_client("tcp://$address");
    if ($socket === false) throw new RuntimeException('Test request failed');
    stream_set_timeout($socket, 15);
    $method = $form === null ? 'GET' : 'POST';
    $body = $form === null ? '' : http_build_query($form);
    fwrite($socket, "$method $path HTTP/1.0\r\nHost: $address\r\nCookie: $cookie\r\n"
        . "Content-Type: application/x-www-form-urlencoded\r\nContent-Length: " . strlen($body) . "\r\n\r\n$body");
    return $socket;
}

function ops_receive($socket): string
{
    $response = stream_get_contents($socket);
    fclose($socket);
    return $response;
}

function ops_upload(string $address, SecHttp $admin, string $encrypted, string $password): string
{
    $boundary = 'ops' . bin2hex(random_bytes(8));
    $body = '';
    foreach (['action'=>'preview','_csrf'=>$admin->csrf(OPS_ROUTE),'backup_password'=>$password] as $key=>$value) {
        $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$key\"\r\n\r\n$value\r\n";
    }
    $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"backup\"; filename=\"synthetic.fbackup\"\r\n"
        . "Content-Type: application/octet-stream\r\n\r\n$encrypted\r\n--$boundary--\r\n";
    return (string)file_get_contents("http://$address" . OPS_ROUTE, false, stream_context_create(['http'=>[
        'method'=>'POST','header'=>"Cookie: $admin->cookie\r\nContent-Type: multipart/form-data; boundary=$boundary",
        'content'=>$body,'ignore_errors'=>true,'follow_location'=>0,'timeout'=>15,
    ]]));
}

function ops_preview_file(string $privateRoot): string
{
    $files = glob($privateRoot . '/preview-*');
    if (count($files) !== 1) throw new RuntimeException('Expected exactly one private preview file');
    return $files[0];
}

function ops_missing(string $path): bool
{
    clearstatcache(true, $path);
    return !is_file($path);
}

function ops_restore_form(SecHttp $admin, string $password): array
{
    return ['action'=>'restore','_csrf'=>$admin->csrf(OPS_ROUTE), 'admin_password'=>$password,
        'backup_password'=>$password,'typed_confirmation'=>'RESTORE ALL','acknowledge'=>'1'];
}

function ops_authorization_races(PDO $db, string $app, string $work, string $private, array $addresses,
    string $archive, string $password): void
{
    [$one,$two,$three] = $addresses;
    file_put_contents("$app/auth-race.php", <<<'ROUTE'
<?php
require __DIR__ . '/includes/app.php';
$work = dirname(__DIR__);
file_put_contents("$work/auth-admitted", 'yes');
$until = hrtime(true) + 10_000_000_000;
while (!is_file("$work/auth-finish") && hrtime(true) < $until) usleep(10000);
if (!is_file("$work/auth-finish")) { http_response_code(500); exit; }
if (file_get_contents("$work/auth-case") === 'password') {
    $change = $pdo->prepare("UPDATE users SET password_hash=? WHERE username='ops_admin'");
    $change->execute([password_hash('Replacement synthetic fixture password', PASSWORD_DEFAULT)]);
} else {
    $pdo->exec("UPDATE users SET active=0 WHERE username='ops_admin'");
}
echo 'changed';
ROUTE);
    $admin = new SecHttp($two);
    $teacher = new SecHttp($three);
    stab_check($admin->login('ops_admin',$password) && $teacher->login('ops_teacher',$password)
        && str_contains($teacher->request('/index.php')[2],'teacher/index.php'), 'fresh administrator and personnel sessions');
    $db->exec('UPDATE finance_rules SET amount_toman=5 WHERE id=1');
    $oldAudit = (int)$db->query("SELECT COUNT(*) FROM data_transfer_events WHERE event_type='restore'")->fetchColumn();
    $originalHash = $db->query("SELECT password_hash FROM users WHERE username='ops_admin'")->fetchColumn();
    foreach (['password','activation'] as $case) {
        @unlink("$work/auth-admitted");
        @unlink("$work/auth-finish");
        file_put_contents("$work/auth-case",$case);
        ops_upload($two,$admin,$archive,$password);
        $form = ops_restore_form($admin,$password);
        $writer = ops_request_async($one,'/auth-race.php');
        ops_until(fn() => !ops_missing("$work/auth-admitted"));
        $restore = ops_request_async($two,OPS_ROUTE,$admin->cookie,$form);
        ops_until(fn() => !ops_missing("$private/maintenance"));
        touch("$work/auth-finish");
        stab_check(str_contains(ops_receive($writer),'changed'), 'previously admitted administrator state write commits: ' . $case);
        stab_check(str_contains(ops_receive($restore),'409 Conflict'), 'authorization reevaluated after concurrent ' . $case);
        $state = $db->query("SELECT active,password_hash FROM users WHERE username='ops_admin'")->fetch();
        stab_check($case === 'password' ? password_verify('Replacement synthetic fixture password',$state['password_hash'])
            : (int)$state['active'] === 0, 'administrator state change preserved');
        stab_check((int)$db->query('SELECT amount_toman FROM finance_rules WHERE id=1')->fetchColumn() === 5 &&
            (int)$db->query("SELECT COUNT(*) FROM data_transfer_events WHERE event_type='restore'")->fetchColumn() === $oldAudit,
            'concurrent authorization failure leaves financial data and restore audit unchanged');
        stab_check(str_contains($teacher->request('/index.php')[2],'teacher/index.php'), 'rejected restore does not revoke unrelated personnel session');
        $db->prepare("UPDATE users SET password_hash=?,active=1 WHERE username='ops_admin'")->execute([$originalHash]);
    }
    $admin = new SecHttp($two);
    stab_check($admin->login('ops_admin',$password), 'active administrator reauthenticates after fixture reset');
    ops_upload($two,$admin,$archive,$password);
    stab_check($admin->request(OPS_ROUTE,ops_restore_form($admin,$password))[0] === 302,'authorized restore succeeds after race controls');
    [$status, , $headers] = $teacher->request('/index.php');
    stab_check($status === 302 && str_contains($headers,'login.php'), 'successful restore invalidates previously authenticated personnel');
}

function ops_http_checks(PDO $db, string $name, array $config, string $work, string $password): void
{
    $app = "$work/app";
    sec_copy_webroot(dirname(__DIR__), $app);
    stab_expose_downstream_schema_faults($app);
    foreach (['admin/data_backup.php','includes/data_transfer.php','includes/csv_export.php',
        'student/index.php','student/grades.php','includes/discipline.php','includes/course_grades.php'] as $file) {
        if (!is_dir(dirname("$app/$file"))) mkdir(dirname("$app/$file"), 0700, true);
        copy(stab_authorized_source(dirname(__DIR__), $file), "$app/$file");
    }
    mkdir("$app/config", 0700);
    mkdir("$work/sessions", 0700);
    $private = "$work/school-recovery-" . substr(hash('sha256', $app), 0, 32);
    $file = "$app/config/config.php";
    file_put_contents($file, '<?php return ' . var_export([
        'db_host'=>'127.0.0.1;port=' . $config['port'], 'db_name'=>$name, 'db_user'=>$config['user'],
        'db_pass'=>$config['password'], 'recovery_single_host'=>true, 'base_url'=>'',
    ], true) . ';');
    chmod($file, 0600);
    file_put_contents("$work/router.php", '<?php if (!isset($_GET["http_only"])) $_SERVER["HTTPS"]="on"; return false;');
    file_put_contents("$app/hold.php", <<<'ROUTE'
<?php
require __DIR__ . '/includes/app.php';
file_put_contents(dirname(__DIR__) . '/admitted', 'yes');
$until = hrtime(true) + 12_000_000_000;
while (!is_file(dirname(__DIR__) . '/finish') && hrtime(true) < $until) usleep(10000);
$pdo->exec("UPDATE academic_years SET name='Admitted write' WHERE id=1");
echo 'finished';
ROUTE);
    file_put_contents("$app/expire.php", '<?php require __DIR__."/includes/app.php"; $_SESSION["_transfer_restore"]["expires"]=time()-1;');
    file_put_contents("$app/interrupt.php", <<<'ROUTE'
<?php
require __DIR__ . '/includes/app.php';
$recovery->begin(static function () { session_write_close(); });
posix_kill(getmypid(), SIGKILL);
ROUTE);
    $servers = [];
    try {
        foreach (range(1, 3) as $unused) $servers[] = ops_server($app,$work);
        [[$one],[$two],[$three]] = $servers;
        $admin = new SecHttp($two);
        $delegate = new SecHttp($two);
        $student = new SecHttp($three);
        $anonymous = new SecHttp($three);
        $db->exec("INSERT INTO admin_user_permissions (user_id,permission_key)
            SELECT id,'teachers' FROM users WHERE username='ops_delegate'");
        stab_check($anonymous->request(OPS_ROUTE, ['action'=>'restore'])[0] === 302, 'anonymous restore rejected');
        stab_check($delegate->login('ops_delegate',$password) && $delegate->request('/admin/teachers.php')[0] === 200
            && $delegate->request(OPS_ROUTE,['action'=>'restore'])[0] === 403,
            'teacher with a delegated grant cannot restore');
        stab_check($admin->login('ops_admin',$password) && $student->login('ops_student',$password), 'synthetic admin and student login');
        stab_check($admin->request(OPS_ROUTE . '?http_only=1')[0] === 403, 'HTTPS enforced');
        stab_check($admin->request(OPS_ROUTE,['action'=>'restore','_csrf'=>'invalid'])[0] === 419, 'invalid CSRF rejected');

        $params = ['action'=>'create','_csrf'=>$admin->csrf(OPS_ROUTE),'admin_password'=>$password,
            'backup_password'=>$password,'backup_confirm'=>$password];
        [$status,$bytes,$headers] = $admin->request(OPS_ROUTE, $params);
        stab_check($status === 200 && str_starts_with($bytes,TRANSFER_MAGIC) && str_contains($headers,'no-store'),
            'real route produces encrypted no-store backup');
        $saved = transfer_decrypt($bytes, $password);
        $db->exec("UPDATE finance_rules SET amount_toman=5 WHERE id=1");

        stab_check(str_contains(ops_upload($two,$admin,$bytes,$password),'فایل معتبر است'), 'authentic backup preview');
        $preview = ops_preview_file($private);
        stab_check((fileperms($private)&0777) === 0700 && (fileperms($preview)&0777) === 0600, 'preview has private storage and file modes');
        $form = ops_restore_form($admin,$password);
        $wrong = array_replace($form, ['admin_password'=>'wrong']);
        stab_check(str_contains($admin->request(OPS_ROUTE,$wrong)[1],'رمز حساب مدیر صحیح نیست'), 'admin password reconfirmation');
        file_put_contents($preview,'changed',FILE_APPEND);
        stab_check(str_contains($admin->request(OPS_ROUTE,$form)[1],'تغییر کرده است') && ops_missing($preview),
            'changed preview rejected and removed');
        ops_upload($two,$admin,$bytes,$password);
        $preview = ops_preview_file($private);
        $admin->request('/expire.php');
        stab_check(str_contains($admin->request(OPS_ROUTE,$form)[1],'پایان یافته') && ops_missing($preview), 'expired preview rejected and removed');
        ops_upload($two,$admin,$bytes,$password);
        $preview = ops_preview_file($private);
        $admin->request(OPS_ROUTE,['action'=>'cancel','_csrf'=>$admin->csrf(OPS_ROUTE)]);
        stab_check(ops_missing($preview), 'cancel removes actual encrypted preview');

        $bad = transfer_encrypt(ops_edit_row($saved,'attendance_records','student_id',999999),$password);
        ops_upload($two,$admin,$bad,$password);
        $before = transfer_snapshot($db)['tables'];
        stab_check($admin->request(OPS_ROUTE,ops_restore_form($admin,$password))[0] === 409, 'HTTP restore reports known precommit failure');
        ops_assert_same($db,$before,'HTTP rollback preserves pre-restore rows');
        stab_check(ops_missing("$private/maintenance") && glob("$private/preview-*") === [], 'rollback clears maintenance and consumes preview');

        ops_upload($two,$admin,$bytes,$password);
        $form = ops_restore_form($admin,$password);
        $held = ops_request_async($one,'/hold.php');
        ops_until(fn() => is_file("$work/admitted"));
        $began = hrtime(true);
        $restore = ops_request_async($two,OPS_ROUTE,$admin->cookie,$form);
        ops_until(function () use ($private): bool {
            clearstatcache();
            return is_file("$private/maintenance");
        });
        touch("$private/maintenance", time()-901);
        stab_check($anonymous->request('/login.php')[0] === 503, 'new HTTP request blocked even beyond old marker lifetime');
        $second = ops_request_async($three,OPS_ROUTE,$admin->cookie,$form);
        stab_check(str_contains(ops_receive($second),'503 Service Unavailable'), 'overlapping restore is rejected while first drains');
        stab_check(str_contains(ops_receive($restore),'503 Service Unavailable') && (hrtime(true)-$began)/1e9 >= 4.9,
            'bounded wait fails instead of starting restore under an active request');
        stab_check((int)$db->query("SELECT amount_toman FROM finance_rules WHERE id=1")->fetchColumn() === 5,
            'no destructive change during time-out');
        touch("$work/finish");
        stab_check(str_contains(ops_receive($held),'finished'), 'already-admitted writer finishes');
        stab_check($db->query('SELECT name FROM academic_years WHERE id=1')->fetchColumn() === 'Admitted write',
            'system did not erase the admitted write on timeout');

        // With the tracked write drained, restore the requested recovery point.
        $form = ops_restore_form($admin,$password);
        stab_check($admin->request(OPS_ROUTE,$form)[0] === 302, 'successful restore redirects');
        stab_check($student->request('/index.php')[0] === 302, 'previous student session invalidated');
        [$status, , $headers] = $student->request('/index.php');
        stab_check($status === 302 && str_contains($headers,'login.php'), 'old session redirected to login');
        stab_check($student->login('ops_student',$password), 'student logs in after restore');
        [$status, $portal] = $student->request('/student/index.php');
        stab_check($status === 200 && str_contains($portal,'هنرجوی آزمایشی'), 'student portal opens after restore');
        $fresh = new SecHttp($three);
        stab_check($fresh->login('ops_admin',$password) && $fresh->request('/index.php')[0] === 200, 'fresh administrator can open dashboard');
        $current = transfer_snapshot($db)['tables'];
        foreach (['academic_years','students','student_accounts','users','attendance_records','finance_rules','finance_student_charges','ops_exact'] as $table) {
            stab_check($current[$table] === $saved['tables'][$table], 'actual HTTP restore preserves ' . $table);
        }
        stab_check((int)$db->query('SELECT COUNT(*) FROM student_login_otp_requests WHERE otp_expires_at<NOW()')->fetchColumn() === 1,
            'restored OTP expired on actual route');

        ops_authorization_races($db,$app,$work,$private,[$one,$two,$three],$bytes,$password);

        $other = "$work/other";
        mkdir($other, 0700);
        $unrelated = new RecoveryMaintenance($other, $work, $other);
        $unrelated->admit();
        ops_receive(ops_request_async($one,'/interrupt.php'));
        stab_check(is_file("$private/maintenance") && $anonymous->request('/login.php')[0] === 503,
            'worker SIGKILL leaves durable marker and HTTP remains closed');
        $operator = new RecoveryMaintenance($app,$work,$app);
        $operator->operatorReopen();
        unset($operator);
        stab_check($anonymous->request('/login.php')[0] === 200 && is_dir("$work/school-recovery-" . substr(hash('sha256',$other),0,32)),
            'authorized recovery releases only this installation');
    } finally {
        foreach ($servers as [, $process]) {
            proc_terminate($process);
            proc_close($process);
        }
    }
}

$started = hrtime(true);
$config = ops_settings();
$db = ops_connect($config);
$name = stab_database_prefix($config, 'ops_http') . bin2hex(random_bytes(8));
$work = sys_get_temp_dir() . '/ops-http-' . bin2hex(random_bytes(8));
mkdir($work,0700);
$db->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
try {
    $db->exec("USE `$name`");
    stab_sql($db,file_get_contents(__DIR__ . '/../database/schema.sql'));
    $password = bin2hex(random_bytes(18));
    ops_seed($db,$password);
    ops_http_checks($db,$name,$config,$work,$password);
    printf("OPS-002 HTTP recovery in %.2fs\n",(hrtime(true)-$started)/1e9);
} finally {
    $db->exec("DROP DATABASE `$name`");
    stab_remove_tree($work);
}
