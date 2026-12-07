<?php
/** Called by the disposable REL rehearsal after provisioning the exact historical runtime. */
declare(strict_types=1);

require_once __DIR__ . '/../../includes/data_transfer.php';
require_once __DIR__ . '/../../includes/recovery_maintenance.php';

function ops_failed_update(PDO $pdo, string $installed, string $work, string $password): void
{
    $early = transfer_snapshot($pdo);
    $probe = "$installed/ops_write.php";
    file_put_contents($probe, <<<'ROUTE'
<?php
require __DIR__ . '/includes/app.php';
require_real_admin();
if (!is_post()) { echo csrf_field(); return; }
verify_csrf();
$pdo->exec("UPDATE finance_rules SET title='Last admitted update write' WHERE id=1");
echo 'write admitted';
ROUTE);
    try {
        rel_with_server($installed, $work, function (SecHttp $http) use ($password): void {
            stab_check($http->login('rel_admin', $password), 'historical administrator authenticated before cutover');
            [$status,$body] = $http->request('/ops_write.php',['_csrf'=>$http->csrf('/ops_write.php')]);
            stab_check($status === 200 && $body === 'write admitted', 'HTTP write admitted after early checkpoint');
        });
    } finally {
        unlink($probe);
    }

    // The historical server has fully stopped. No external writers are admitted in the fixture.
    $boundary = hrtime(true);
    $maintenance = new RecoveryMaintenance($installed, $work, $installed);
    $maintenance->admit();
    $maintenance->begin(static function (): void {});
    $checkpoint = transfer_snapshot($pdo);
    stab_check($early['tables']['finance_rules'] !== $checkpoint['tables']['finance_rules'],
        'early checkpoint is stale and cannot preserve post-backup writes');
    $backup = transfer_encrypt($checkpoint,$password);
    $originalFiles = rel_hashes($installed);
    $saved = "$work/pre-update";
    mkdir($saved,0700);
    foreach ($originalFiles as $path=>$hash) {
        $dest = "$saved/$path";
        if (!is_dir(dirname($dest))) mkdir(dirname($dest),0700,true);
        if (!copy("$installed/$path",$dest) || !chmod($dest,fileperms("$installed/$path") & 0777)) {
            throw new RuntimeException('Unable to stage private filesystem checkpoint');
        }
    }

    foreach (['includes/recovery_maintenance.php','includes/app.php'] as $path) {
        if (!copy("$work/update/$path","$installed/$path")) throw new RuntimeException('Unable to apply partial UPDATE');
    }
    stab_check(rel_hashes($installed) !== $originalFiles, 'interrupted UPDATE leaves mixed file tree before recovery');
    // Simulate database damage requiring both checkpoints, with the original schema still intact.
    $pdo->exec("UPDATE finance_rules SET title='Synthetic failed-cutover change' WHERE id=1");
    $pdo->exec('DELETE FROM attendance_records');
    $started = hrtime(true);
    if (!rename($installed,"$work/failed-installation") || !rename($saved,$installed)) {
        throw new RuntimeException('Unable to swap back private filesystem checkpoint');
    }
    transfer_restore($pdo,transfer_decrypt($backup,$password),'rel_admin',hash('sha256',$backup));
    $after = transfer_snapshot($pdo)['tables'];
    $intentional = array_flip(['system_security_state','data_transfer_events','student_login_otp_requests',
        'student_registration_requests','student_guardian_verifications','staff_registration_requests']);
    stab_check(array_diff_key($after,$intentional) === array_diff_key($checkpoint['tables'],$intentional),
        'failed UPDATE recovery preserves all checkpoint rows including the final admitted write');
    stab_check(rel_hashes($installed) === $originalFiles,
        'failed UPDATE recovery matches exact pre-upgrade file hashes, private config, uploads and virtual host rules');
    $maintenance->complete();
    unset($maintenance);
    rel_with_server($installed,$work,function (SecHttp $http) use ($password): void {
        stab_check($http->login('rel_admin',$password),'restored historical source and database allow fresh login');
        rel_expect_page($http,'/admin/finance_reports.php','0007');
    });
    rel_check_student_portal($installed,$work,$password);
    printf("PASS failed UPDATE recovery in %.2fs; full stopped-service interval %.2fs; final admitted write retained\n",
        (hrtime(true)-$started)/1e9,(hrtime(true)-$boundary)/1e9);
}
