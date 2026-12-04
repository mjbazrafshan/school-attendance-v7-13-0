<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$tests=[
 ['reset action exists',str_contains(file_get_contents($root.'/admin/teachers.php'),"$".'action===\'reset_password\'')],
 ['reset restricted to admin',str_contains(file_get_contents($root.'/admin/teachers.php'),'if(!$realAdmin) { http_response_code(403);')],
 ['password hashed',str_contains(file_get_contents($root.'/includes/personnel_password_service.php'),'password_hash($password, PASSWORD_DEFAULT)') && str_contains(file_get_contents($root.'/admin/teachers.php'),'personnel_password_admin_reset(')],
 ['revokes sessions',str_contains(file_get_contents($root.'/includes/app.php'),"_staff_auth_version")],
 ['login binds session version',str_contains(file_get_contents($root.'/login.php'),"_staff_auth_version")],
 ['forces change',str_contains(file_get_contents($root.'/includes/app.php'),"staff_must_change_password")],
 ['old password required',str_contains(file_get_contents($root.'/includes/personnel_password_service.php'),'password_verify($old, $hash)') && str_contains(file_get_contents($root.'/teacher/password.php'),'personnel_password_self_change(')],
 ['no direct reset from edit save',str_contains(file_get_contents($root.'/admin/teachers.php'),'از دکمه بازنشانی رمز استفاده کنید')],
 ['audit events',str_contains(file_get_contents($root.'/database/upgrade_personnel_password_reset_v7_11_4_1.sql'),'personnel_password_events')],
];
foreach($tests as [$title,$passed]){if(!$passed){fwrite(STDERR,"FAIL: $title\n");exit(1);}echo "OK: $title\n";}
