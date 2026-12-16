<?php
declare(strict_types=1);

/** Exercise the real administrator route against the R3.2 historical HTTP fixtures. */
function r33_admin(PDO $db, SecHttp $admin, SecHttp $teacher, string $day, callable $state): void
{
    $route='/admin/attendance_access.php';
    $before=$state();
    stab_check($teacher->request($route)[0]===403,'R3.3 only a real administrator may open access management');
    $token=$admin->csrf($route);
    $base=['_csrf'=>$token,'year'=>'1','step'=>'preview','complete'=>'yes','from'=>$day,'last'=>$day,'classes'=>[1],
        'subjects'=>[1],'teachers'=>[3],'duration'=>'open'];
    $fetch=static function(array $fields) use ($route,$admin,$base,$token): array {
        [$code,$body]=$admin->request($route,$fields+$base);
        if ($code!==200 || !preg_match('/name="ticket" value="([a-f0-9]{48})"/',$body,$matches)) {
            throw new RuntimeException('R3.3 expected valid preview for '.$fields['operation']);
        }
        return ['_csrf'=>$token,'step'=>'apply','ticket'=>$matches[1]];
    };
    $count=static fn()=>(int)$db->query('SELECT COUNT(*) FROM attendance_history_access_policies')->fetchColumn();
    $slot=(int)$db->query('SELECT id FROM attendance_timetable_slots WHERE assignment_id=1 AND period_no=1')->fetchColumn();
    $allowed=static fn(int $id)=>AttendanceHistoryAccess::decision($db,$id,$slot,$day)['allowed'];
    $prior=$count();
    stab_check($admin->request($route,['_csrf'=>'bad','operation'=>'revoke']+$base)[0]===419,'R3.3 invalid CSRF refused');
    $revoke=$fetch(['operation'=>'revoke']);
    $restored=$admin->request($route.'?edit=1')[1];
    stab_check(str_contains($restored,'name="operation" value="revoke" checked') &&
        str_contains($restored,'name="teachers[]" value="3" checked') && !str_contains($restored,'name="teachers[]" value="2" checked'),
        'R3.3 return to draft keeps only the selected teacher and action');
    $admin->request($route,$revoke);
    stab_check($count()===$prior && $allowed(3),'R3.3 missing reduction confirmation makes no change');
    $revoke['confirm_loss']='yes';
    stab_check($admin->request($route,$revoke+['teachers'=>[2]])[0]===302 && $allowed(2) && !$allowed(3),
        'R3.3 apply uses only the previewed co-teacher, ignoring posted selection changes');
    $admin->request($route,$revoke);
    stab_check($count()===$prior+1,'R3.3 duplicate submit adds no rows');
    $again=$fetch(['operation'=>'add','regrant'=>'yes','duration'=>'date','deadline'=>date('Y-m-d')]);
    $admin->request($route,$again);
    stab_check(!$allowed(3),'R3.3 reissue requires separate confirmation');
    $again['confirm_reissue']='yes';
    stab_check($admin->request($route,$again)[0]===302 && $allowed(3) && $allowed(2),'R3.3 one grant reissued with end of local day');
    $extend=$fetch(['operation'=>'extend']);
    $db->exec('UPDATE users SET history_access_epoch=history_access_epoch+1 WHERE id=3');
    stab_check(str_contains($admin->request($route,$extend)[1],'مبنای تصمیم تغییر کرده') && $count()===$prior+2,
        'R3.3 changed account rejects stale preview');
    $again=$fetch(['operation'=>'add','regrant'=>'yes','duration'=>'date','deadline'=>date('Y-m-d')]);
    $admin->request($route,$again+['confirm_reissue'=>'yes']);
    $extend=$fetch(['operation'=>'extend']);
    stab_check($admin->request($route,$extend)[0]===302 && AttendanceHistoryAccess::decision($db,3,$slot,$day)['expires_at_utc']===null,
        'R3.3 selective extension to open deadline');
    stab_check(str_contains($admin->request($route.'?view=history')[1],'تمدید برای ثبت')
        && str_contains($admin->request($route.'?view=status')[1],'فعال'),'R3.3 admin sees decisions and effective rights');
    $filtered=$admin->request($route."?view=status&class=1&from=$day&last=$day")[1];
    stab_check(str_contains($filtered,'Hist Group') && !str_contains($filtered,'Second Group ·'),
        'R3.3 status filter by selected class and inclusive lesson date');
    stab_check($before===$state(),'R3.3 no evidence, session, attendance, audit or charge changes');
}
