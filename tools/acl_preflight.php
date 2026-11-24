<?php
declare(strict_types=1);
/**
 * برنامهٔ تشخیصیِ فقط‌خواندنی ACL برای اجرای SSH/Terminal روی هاست آزمایشی.
 * استفاده: php tools/acl_preflight.php
 * مسیر وب عمداً مسدود است؛ برنامه نه نام کاربری/رمز را نمایش می‌دهد و نه داده‌ای را تغییر می‌دهد.
 * جدول‌ها: users, personnel_profiles, personnel_positions,
 * admin_position_permissions, admin_user_permissions.
 */
if (PHP_SAPI!=='cli') {http_response_code(403);exit('CLI only');}
$root=dirname(__DIR__);
$config=require $root.'/config/config.php';
require_once $root.'/includes/admin_permissions.php';
try {
    $dsn=sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4',$config['db_host'],$config['db_name']);
    $pdo=new PDO($dsn,(string)$config['db_user'],(string)$config['db_pass'],[
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES=>false,
    ]);
} catch (Throwable $e) {fwrite(STDERR,"ERROR: database unavailable; inspect local config and credentials (not printed).\n");exit(2);}
/** اجرای COUNT ثابت و فقط‌خواندنی؛ از آرگومان کاربر SQL نمی‌سازیم. */
function count_scalar(PDO $pdo,string $sql): int {return (int)$pdo->query($sql)->fetchColumn();}
echo "ACL staging preflight - READ ONLY\n";
foreach ([
    'active_admin_accounts'=>"SELECT COUNT(*) FROM users WHERE role='admin' AND active=1",
    'active_delegated_staff'=>"SELECT COUNT(DISTINCT u.id) FROM users u LEFT JOIN personnel_profiles p ON p.user_id=u.id LEFT JOIN admin_user_permissions au ON au.user_id=u.id LEFT JOIN admin_position_permissions ap ON ap.position_id=p.position_id WHERE u.role='teacher' AND u.active=1 AND (au.permission_key IS NOT NULL OR ap.permission_key IS NOT NULL)",
    'inactive_position_grants'=>"SELECT COUNT(*) FROM admin_position_permissions ap JOIN personnel_positions p ON p.id=ap.position_id WHERE p.active=0",
    'individual_denials'=>"SELECT COUNT(*) FROM admin_user_permissions WHERE is_allowed=0",
    'current_academic_years'=>"SELECT COUNT(*) FROM academic_years WHERE is_current=1",
] as $label=>$sql){
    try {echo $label.': '.count_scalar($pdo,$sql)."\n";}
    catch (Throwable $e) {echo $label.": ERROR - verify migrations/table existence\n";}
}
$known=array_fill_keys(array_merge(array_keys(admin_permission_catalog()),array_keys(admin_operation_catalog())),true);
foreach (['admin_position_permissions'=>'position_id','admin_user_permissions'=>'user_id'] as $table=>$col){
    try {
        $keys=$pdo->query('SELECT DISTINCT permission_key FROM '.$table)->fetchAll(PDO::FETCH_COLUMN);
        $stale=[];
        foreach($keys as $key) if(!isset($known[(string)$key]))$stale[]=$key;
        echo $table.'_stale_or_reserved_keys: '.count($stale)."\n";
        if($stale)echo '  Hint: Review permission screen; these keys no longer delegate any access. Do not delete blindly.' . "\n";
    } catch(Throwable $e){echo $table.": ERROR - verify migrations\n";}
}
echo "DONE. Run role-based positive/negative HTTP acceptance tests on staging; this is not a penetration test.\n";
