<?php
/** Regression checks for V7.8.1: admin staff approval and centered login CTA. */
declare(strict_types=1);
$root=dirname(__DIR__);
require $root.'/includes/version.php';
$checks=0;
function assert781(bool $ok,string $label): void {
    global $checks;
    $checks++;
    if(!$ok){fwrite(STDERR,"FAIL V7.8.1: $label\n");exit(1);}
}
assert781(version_compare(APP_VERSION,'7.8.3','>='),'version and stylesheet cache busting');
$review=file_get_contents($root.'/admin/staff_registrations.php');
assert781(str_contains($review,'require_real_admin()'),'authenticated real admin guard');
assert781(str_contains($review,'verify_csrf()'),'CSRF on decision');
assert781(!str_contains($review, "name=\"admin_password\""),'no admin password field');
assert781(!str_contains($review,'password_verify('),'no duplicate password verification');
assert781(str_contains($review,'staff_registration_review('),'single existing review service');
assert781(str_contains($review,'confirm_privileged'),'explicit privileged role confirmation retained');
assert781(str_contains($review,'reviewed_note'),'rejection reason retained');
$service=file_get_contents($root.'/includes/staff_registration_service.php');
assert781(str_contains($service,'FOR UPDATE'),'review uses transaction locks');
assert781(str_contains($service,'staff_registration_event($pdo,$requestId,'),'admin approval event audit retained');
assert781(str_contains($service,'&& !$privilegedConfirmed'),'elevated-role approval not bypassed');
$css=file_get_contents($root.'/assets/css/app.css');
assert781(str_contains($css,'.login-modern .login-form > .login-submit'),'login-only CSS selector');
assert781(str_contains($css,'justify-self:center'),'centered grid item');
assert781(str_contains($css,'min-height:56px'),'larger touch target');
assert781(str_contains(file_get_contents($root.'/login.php'),'class="btn login-submit"'),'login action unchanged');
echo "PASS $checks V7.8.1 checks\n";
