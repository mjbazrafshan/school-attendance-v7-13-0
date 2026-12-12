<?php
/** DATA-001: disposable synthetic DB/HTTP tests; never loads local application config. */
declare(strict_types=1);
define('SEC001_HELPERS_ONLY',true);
require __DIR__.'/sec001_personnel.php';
$dataChecks=0;
function data_check(bool $ok,string $label): void {
    global $dataChecks;$dataChecks++;if(!$ok)throw new RuntimeException('FAIL DATA-001: '.$label);echo 'PASS: '.$label."\n";
}
function data_tx(PDO $pdo,callable $fn): mixed {
    $pdo->beginTransaction();try{$result=$fn();$pdo->commit();return $result;}catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
}
function data_snapshot(PDO $pdo,array $ids): array {
    $result=[];$marks=implode(',',array_fill(0,count($ids),'?'));
    foreach(['users'=>'id','personnel_profiles'=>'user_id','personnel_workdays'=>'user_id','personnel_password_state'=>'user_id','personnel_password_events'=>'user_id','personnel_attendance'=>'user_id'] as $table=>$key) {
        $order=in_array($table,['personnel_password_events','personnel_attendance'],true)?$key.',id':($table==='personnel_workdays'?$key.',weekday':$key);
        $q=$pdo->prepare('SELECT * FROM '.$table.' WHERE '.$key.' IN ('.$marks.') ORDER BY '.$order);$q->execute($ids);$result[$table]=$q->fetchAll();
    }return $result;
}
function data_reject(callable $fn,string $label): void {
    $rejected=false;try{$fn();}catch(RuntimeException $error){if($error instanceof PDOException)throw $error;$rejected=true;}data_check($rejected,$label);
}
function data_filled(PDO $pdo,string $name,int $active=1): int {
    $id=sec_user($pdo,$name,'teacher',$active);
    $position=(int)$pdo->query("SELECT id FROM personnel_positions WHERE title='دبیر'")->fetchColumn();
    $manager=(int)$pdo->query("SELECT id FROM users WHERE username='fixture_manager'")->fetchColumn();
    if(!$manager){$manager=sec_user($pdo,'fixture_manager');data_tx($pdo,fn()=>personnel_profile_save($pdo,$manager,['position_id'=>$position]));}
    data_tx($pdo,fn()=>personnel_profile_save($pdo,$id,['position_id'=>$position,'custom_position_title'=>'Synthetic custom','manager_user_id'=>$manager,'personnel_code'=>'CODE_'.$id,'notes'=>'Original note','attendance_shift'=>'both','national_code'=>sprintf('%010d',$id),'emergency_mobile'=>'09000000002','mobile_verified_at'=>'2026-01-01 10:00:00','registration_source'=>'self_registration']));
    $pdo->prepare('UPDATE users SET phone=? WHERE id=?')->execute(['09000000001',$id]);
    $pdo->prepare('INSERT INTO personnel_workdays(user_id,weekday) VALUES(?,2)')->execute([$id]);return $id;
}
function data_profile_tests(PDO $pdo,int $admin): void {
    $owner=data_filled($pdo,'owner');$target=sec_user($pdo,'target_missing');$original=data_snapshot($pdo,[$owner]);
    $code=$pdo->query('SELECT personnel_code FROM personnel_profiles WHERE user_id='.$owner)->fetchColumn();
    data_reject(fn()=>data_tx($pdo,fn()=>personnel_profile_save($pdo,$target,['personnel_code'=>$code,'notes'=>'Wrong owner'])),'duplicate code cannot modify another profile');
    data_check(data_snapshot($pdo,[$owner])===$original && (int)$pdo->query('SELECT COUNT(*) FROM personnel_profiles WHERE user_id='.$target)->fetchColumn()===0,'duplicate missing-profile insert preserves owner and missing target');
    data_tx($pdo,fn()=>personnel_profile_save($pdo,$target,['personnel_code'=>'UNIQUE_TARGET','notes'=>'Own note']));
    $before=data_snapshot($pdo,[$owner,$target]);
    data_reject(fn()=>data_tx($pdo,fn()=>personnel_profile_save($pdo,$target,['personnel_code'=>$code,'notes'=>'Rejected change'])),'duplicate existing-profile modification rejected');
    data_check(data_snapshot($pdo,[$owner,$target])===$before,'duplicate modification restores both exact records');
    $national=$pdo->query('SELECT national_code FROM personnel_profiles WHERE user_id='.$owner)->fetchColumn();
    data_reject(fn()=>data_tx($pdo,fn()=>personnel_profile_save($pdo,$target,['national_code'=>$national])),'existing national-code uniqueness is preserved');
    data_check(data_snapshot($pdo,[$owner,$target])===$before,'national-code collision leaves both records unchanged');
    data_tx($pdo,fn()=>personnel_profile_save($pdo,$owner,['personnel_code'=>strtolower($code)]));
    data_check((int)$pdo->query('SELECT COUNT(*) FROM personnel_profiles WHERE user_id='.$owner)->fetchColumn()===1,'own code retained under case-insensitive collation');
    foreach([strtoupper($code),strtolower($code).' ',str_replace('CODE','CODÉ',$code)] as $duplicate) {
        $before=data_snapshot($pdo,[$owner,$target]);data_reject(fn()=>data_tx($pdo,fn()=>personnel_profile_save($pdo,$target,['personnel_code'=>$duplicate])),'database case/padding collision rejected');data_check(data_snapshot($pdo,[$owner,$target])===$before,'collation conflict leaves both records unchanged');
    }
    foreach(['',null] as $empty) {
        data_tx($pdo,fn()=>personnel_profile_save($pdo,$target,['personnel_code'=>$empty]));
        data_check($pdo->query('SELECT personnel_code FROM personnel_profiles WHERE user_id='.$target)->fetchColumn()===null,'empty optional code stored as NULL');
    }
    $second=sec_user($pdo,'second_null');data_tx($pdo,fn()=>personnel_profile_save($pdo,$second,['personnel_code'=>null]));data_check((int)$pdo->query('SELECT COUNT(*) FROM personnel_profiles WHERE user_id='.$second.' AND personnel_code IS NULL')->fetchColumn()===1,'multiple NULL codes remain supported for the intended new profile');
    foreach(['admin','student'] as $role) {
        $id=sec_user($pdo,'role_'.$role,$role);$before=data_snapshot($pdo,[$id]);data_reject(fn()=>data_tx($pdo,fn()=>personnel_profile_save($pdo,$id,['notes'=>'Forbidden'])),'non-personnel role rejected: '.$role);data_check(data_snapshot($pdo,[$id])===$before,'non-personnel account unchanged');
    }
    $pdo->prepare("INSERT INTO personnel_attendance(user_id,attendance_date,status,recorded_by) VALUES(?,'2026-01-01','present',?)")->execute([$owner,$admin]);
    $history=$pdo->query('SELECT * FROM personnel_attendance WHERE user_id='.$owner)->fetchAll();
    $before=data_snapshot($pdo,[$owner]);$pdo->beginTransaction();personnel_profile_save($pdo,$owner,['notes'=>'Rolled back']);data_check($pdo->inTransaction(),'profile service leaves transaction owned by caller');$pdo->rollBack();data_check(data_snapshot($pdo,[$owner])===$before,'caller rollback preserves complete profile/account/history');
    data_tx($pdo,fn()=>personnel_profile_save($pdo,$owner,['notes'=>'Updated own note']));
    data_check($pdo->query('SELECT * FROM personnel_attendance WHERE user_id='.$owner)->fetchAll()===$history,'historical attendance reference and user identity unchanged');
}
function data_web_files(): array {
    return array_merge(sec_webroot_files(),['admin/staff_registrations.php','includes/staff_registration_service.php','admin/teacher_profile.php','admin/workload_helpers.php']);
}
function data_copy(string $source,string $destination): void {
    sec_copy_webroot($source,$destination);
    try {foreach(array_diff(data_web_files(),sec_webroot_files()) as $relative){$from=stab_authorized_source(realpath($source),$relative);$to=$destination.'/'.$relative;if(!is_dir(dirname($to)))mkdir(dirname($to),0700,true);if(!copy($from,$to)||!chmod($to,0600))throw new RuntimeException('DATA allowlist copy failed');}}
    catch(Throwable $error){stab_remove_tree($destination);throw $error;}
}
function data_isolation(): void {
    $tmp=sys_get_temp_dir().'/data001_isolation_'.bin2hex(random_bytes(8));mkdir($tmp,0700);
    try {
        mkdir($tmp.'/source',0700);foreach(data_web_files() as $relative){$path=$tmp.'/source/'.$relative;if(!is_dir(dirname($path)))mkdir(dirname($path),0700,true);file_put_contents($path,'Synthetic authorized source');}
        foreach(['config/config.php','.env','logs/private.log','uploads/private.csv','database/dump.sql','backups/private.sql','private/key.pem','tmp/local.php'] as $relative){$path=$tmp.'/source/'.$relative;if(!is_dir(dirname($path)))mkdir(dirname($path),0700,true);file_put_contents($path,'Harmless sentinel');}
        data_copy($tmp.'/source',$tmp.'/app');foreach(['config/config.php','.env','logs/private.log','uploads/private.csv','database/dump.sql','backups/private.sql','private/key.pem','tmp/local.php'] as $relative)data_check(!file_exists($tmp.'/app/'.$relative),'DATA webroot excludes '.$relative);
        file_put_contents($tmp.'/external','External sentinel');unlink($tmp.'/source/includes/personnel_profile_service.php');symlink($tmp.'/external',$tmp.'/source/includes/personnel_profile_service.php');
        data_reject(fn()=>data_copy($tmp.'/source',$tmp.'/unsafe'),'DATA source symlink rejected');data_check(!file_exists($tmp.'/unsafe')&&file_get_contents($tmp.'/external')==='External sentinel','DATA failed copy cleaned without following external link');
    }finally{stab_remove_tree($tmp);}data_check(!file_exists($tmp),'DATA isolation fixture removed');
}
function data_save_form(PDO $pdo,SecHttp $client,int $id,string $username,array $extra=[]): array {
    $position=(int)$pdo->query("SELECT id FROM personnel_positions WHERE title='دبیر'")->fetchColumn();
    return $client->request('/admin/teachers.php',array_merge(['_csrf'=>$client->csrf('/admin/teachers.php'),'action'=>'save','id'=>$id,'username'=>$username,'first_name'=>'آزمایشی','last_name'=>'ساختگی','position_id'=>$position],$extra));
}
function data_identity_http(PDO $pdo,SecHttp $admin): void {
    $owner=data_filled($pdo,'http_owner');$code=$pdo->query('SELECT personnel_code FROM personnel_profiles WHERE user_id='.$owner)->fetchColumn();$before=data_snapshot($pdo,[$owner]);
    data_save_form($pdo,$admin,0,'rejected_new',['password'=>'CreationValid42!','personnel_code'=>$code,'notes'=>'Wrong profile']);
    data_check(data_snapshot($pdo,[$owner])===$before,'original DATA-01 regression: unrelated owner is unchanged after duplicate creation');
    data_check((int)$pdo->query("SELECT COUNT(*) FROM users WHERE username='rejected_new'")->fetchColumn()===0,'duplicate account creation rolls back user/profile together');
    $id=sec_user($pdo,'http_missing');$before=data_snapshot($pdo,[$owner,$id]);
    data_save_form($pdo,$admin,$id,'http_missing',['personnel_code'=>$code]);data_check(data_snapshot($pdo,[$owner,$id])===$before,'existing account without profile cannot steal duplicate code');
    data_save_form($pdo,$admin,$id,'http_missing',['personnel_code'=>'MISSING_UNIQUE']);data_check((int)$pdo->query('SELECT COUNT(*) FROM personnel_profiles WHERE user_id='.$id)->fetchColumn()===1,'administrator creates missing profile for intended account');
    $before=data_snapshot($pdo,[$owner,$id]);data_save_form($pdo,$admin,$id,'http_missing',['personnel_code'=>$code]);data_check(data_snapshot($pdo,[$owner,$id])===$before,'administrator duplicate modification rolls back completely');
    $before=data_snapshot($pdo,[$owner]);data_save_form($pdo,$admin,$owner,'http_owner',['notes'=>'Explicit note']);$after=data_snapshot($pdo,[$owner]);$expected=$before;$expected['personnel_profiles'][0]['notes']='Explicit note';$expected['personnel_profiles'][0]['updated_at']=$after['personnel_profiles'][0]['updated_at'];
    data_check($after===$expected,'administrator omitted optional fields preserve complete profile/workdays/account state');
    $noDays=sec_user($pdo,'missing_workdays');$teaching=(int)$pdo->query("SELECT id FROM personnel_positions WHERE title='دبیر'")->fetchColumn();data_tx($pdo,fn()=>personnel_profile_save($pdo,$noDays,['position_id'=>$teaching]));
    $pdo->exec("INSERT INTO personnel_positions(title) VALUES('Synthetic nonteaching')");$nonteaching=(int)$pdo->lastInsertId();$noDaysBefore=data_snapshot($pdo,[$noDays]);
    data_save_form($pdo,$admin,$noDays,'missing_workdays',['position_id'=>$nonteaching]);data_check(data_snapshot($pdo,[$noDays])===$noDaysBefore,'administrator cannot change to nonteaching without provided or retained workdays');
    $admin->import('personnel',[['username','first_name','last_name','position_title'],['missing_workdays','آزمایشی','ساختگی','Synthetic nonteaching']]);data_check(data_snapshot($pdo,[$noDays])===$noDaysBefore,'import cannot change to nonteaching without provided or retained workdays');
    $student=sec_user($pdo,'http_student','student');$before=data_snapshot($pdo,[$student]);data_save_form($pdo,$admin,$student,'http_student',['personnel_code'=>'FORBIDDEN']);data_check(data_snapshot($pdo,[$student])===$before,'HTTP administrator form rejects non-personnel target');
    data_save_form($pdo,$admin,0,'visible_teacher',['password'=>'CreationValid42!','personnel_code'=>'VISIBLE']);$id=(int)$pdo->query("SELECT id FROM users WHERE username='visible_teacher'")->fetchColumn();
    data_check($id>0&&(int)$pdo->query("SELECT COUNT(*) FROM users u JOIN personnel_profiles p ON p.user_id=u.id JOIN personnel_positions pos ON pos.id=p.position_id WHERE u.id=$id AND pos.title='دبیر'")->fetchColumn()===1,'new teaching account has the profile used for assignment visibility');
    data_check($admin->request('/admin/teacher_profile.php?id='.$id)[0]===200,'real teacher assignment/profile page remains accessible');
}
function data_imports(PDO $pdo,SecHttp $admin): void {
    foreach(['teachers','personnel'] as $kind)foreach(['csv','xlsx'] as $format) {
        $name='preserve_'.$kind.'_'.$format;$id=data_filled($pdo,$name,0);$before=data_snapshot($pdo,[$id]);
        $r=$admin->import($kind,[['username','first_name','last_name'],[$name,'آزمایشی','ساختگی']],$format);data_check($r[0]===200&&data_snapshot($pdo,[$id])===$before,$kind.' '.$format.': omitted optional fields, workdays, phone and active preserved');
        $r=$admin->import($kind,[['username','first_name','last_name','phone'],[$name,'آزمایشی','ساختگی','09000000003']],$format);$after=data_snapshot($pdo,[$id]);
        data_check($after['users'][0]['phone']==='09000000003'&&$after['personnel_profiles'][0]['mobile_verified_at']===null,$kind.' '.$format.': phone change invalidates verification');
        $pdo->prepare('UPDATE personnel_profiles SET mobile_verified_at=? WHERE user_id=?')->execute(['2026-01-02 10:00:00',$id]);$before=data_snapshot($pdo,[$id]);
        $admin->import($kind,[['username','first_name','last_name','phone'],[$name,'آزمایشی','ساختگی','09000000003']],$format);data_check(data_snapshot($pdo,[$id])===$before,$kind.' '.$format.': unchanged phone keeps verification');
        $admin->import($kind,[['username','first_name','last_name','phone'],[$name,'آزمایشی','ساختگی','']],$format);$after=data_snapshot($pdo,[$id]);data_check($after['users'][0]['phone']===null && $after['personnel_profiles'][0]['mobile_verified_at']===null,$kind.' '.$format.': explicit blank phone clears number and verification');
        $admin->import($kind,[['username','first_name','last_name','active'],[$name,'آزمایشی','ساختگی',1]],$format);$state=sec_state($pdo,$id);data_check((int)$state['active']===1&&(int)$state['version']===2&&sec_events($pdo,$id)===[],$kind.' '.$format.': explicit active transition preserves SEC revocation');
    }
    foreach(['csv','xlsx'] as $format) {
        $owner=data_filled($pdo,'duplicate_owner_'.$format);$code=$pdo->query('SELECT personnel_code FROM personnel_profiles WHERE user_id='.$owner)->fetchColumn();$before=data_snapshot($pdo,[$owner]);
        $header=['username','password','first_name','last_name','position_title','personnel_code','notes'];
        $admin->import('personnel',[$header,['rejected_'.$format,'CreationValid42!','آزمایشی','ساختگی','دبیر',$code,'Rejected'],['first_'.$format,'CreationValid42!','آزمایشی','ساختگی','دبیر','FILE_CODE_'.$format,'First'],['second_'.$format,'CreationValid42!','آزمایشی','ساختگی','دبیر','FILE_CODE_'.$format,'Second']],$format);
        data_check(data_snapshot($pdo,[$owner])===$before,'comprehensive '.$format.': duplicate code preserves unrelated profile');
        data_check((int)$pdo->query("SELECT COUNT(*) FROM users WHERE username IN ('rejected_$format','second_$format')")->fetchColumn()===0&&(int)$pdo->query("SELECT COUNT(*) FROM users WHERE username='first_$format'")->fetchColumn()===1,'comprehensive '.$format.': duplicate rows roll back and valid neighbor commits');
        $target=data_filled($pdo,'failure_'.$format);$before=data_snapshot($pdo,[$target]);
        $pdo->exec("CREATE TRIGGER data_fail_profile BEFORE UPDATE ON personnel_profiles FOR EACH ROW BEGIN IF NEW.user_id=$target THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='DATA_SYNTHETIC_FAILURE'; END IF; END");
        try {$response=$admin->import('personnel',[$header,['failure_'.$format,'PasswordReset42!','تغییر','ساختگی','دبیر','CHANGED_'.$format,'Changed']],$format);data_check(data_snapshot($pdo,[$target])===$before,'profile failure after password reset rolls back hash generation flag audit and profile');data_check(!str_contains($response[1],'DATA_SYNTHETIC_FAILURE')&&!str_contains($response[1],'SQLSTATE'),'profile database failure uses sanitized SEC error message');}finally{$pdo->exec('DROP TRIGGER data_fail_profile');}
        $pdo->exec("CREATE TRIGGER data_fail_days BEFORE INSERT ON personnel_workdays FOR EACH ROW BEGIN IF NEW.weekday=4 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='DATA_SYNTHETIC_FAILURE'; END IF; END");
        try {$admin->import('personnel',[['username','password','first_name','last_name','position_title','workdays'],['failed_creation_'.$format,'CreationValid42!','آزمایشی','ساختگی','کارمند ساختگی','2,4'],['failure_'.$format,'PasswordReset42!','تغییر','ساختگی','کارمند ساختگی','2,4']],$format);data_check((int)$pdo->query("SELECT COUNT(*) FROM users WHERE username='failed_creation_$format'")->fetchColumn()===0&&data_snapshot($pdo,[$target])===$before,'workday failure rolls back new user and existing password/profile row');}finally{$pdo->exec('DROP TRIGGER data_fail_days');}
    }
    $delegate=sec_user($pdo,'data_delegate');$pdo->prepare("INSERT INTO admin_user_permissions(user_id,permission_key) VALUES(?,'teachers'),(?,'import')")->execute([$delegate,$delegate]);
}
/** Real HTTP imports: blank status is independently tested on both existing states. */
function data_active_contract(PDO $pdo,SecHttp $admin,string $address,?string $only=null): void {
    foreach(['teachers','personnel'] as $kind) {
        if($only!==null && $only!==$kind)continue;
        foreach(['csv','xlsx'] as $format) {
            $prefix='active_'.$kind.'_'.$format;
            foreach([0,1] as $initial) {
                $name=$prefix.'_'.$initial;$id=data_filled($pdo,$name,$initial);
                $pdo->prepare('INSERT INTO personnel_password_state VALUES(?,7,0,NOW())')->execute([$id]);
                foreach(['missing'=>null,'empty'=>'','whitespace'=>" \t\r\n ",'unicode_whitespace'=>"\u{00A0}\u{2003}",'unchanged'=>(string)$initial] as $case=>$value) {
                    $before=data_snapshot($pdo,[$id]);$header=['username','first_name','last_name'];$first='ورود '.$case;$row=[$name,$first,'ساختگی'];
                    if($value!==null){$header[]='active';$row[]=$value;}
                    $response=$admin->import($kind,[$header,$row],$format);
                    $after=data_snapshot($pdo,[$id]);$expected=$before;$expected['users'][0]['first_name']=$first;$expected['users'][0]['updated_at']=$after['users'][0]['updated_at'];
                    data_check($response[0]===200 && $after===$expected,$prefix.' initial='.$initial.' '.$case.': row accepted with status generation password audit and unrelated records preserved');
                }
                $neighbor=$prefix.'_neighbor_'.$initial;$neighborId=data_filled($pdo,$neighbor);
                $before=data_snapshot($pdo,[$id]);
                $header=['username','password','first_name','last_name','active'];
                $response=$admin->import($kind,[$header,[$name,'PasswordReset42!','ردشده','ساختگی','2'],[$neighbor,'','همسایه','ساختگی','1']],$format);
                data_check(str_contains($response[1],'وضعیت فعال معتبر نیست.') && data_snapshot($pdo,[$id])===$before,$prefix.' initial='.$initial.': invalid status alone rejects and preserves exact account profile password session days history and audit');
                data_check(sec_state($pdo,$neighborId)['first_name']==='همسایه',$prefix.' initial='.$initial.': successful neighboring row commits');
                $response=$admin->import($kind,[$header,[$name,'PasswordReset42!','آزمایشی','ساختگی',(string)$initial]],$format);$state=sec_state($pdo,$id);
                data_check($response[0]===200 && (int)$state['version']===8 && (int)$state['forced']===1 && (int)$state['active']===$initial && password_verify('PasswordReset42!',$state['password_hash']) && sec_events($pdo,$id)===[['actor_user_id'=>(int)$pdo->query("SELECT id FROM users WHERE username='sec_admin'")->fetchColumn(),'action'=>'admin_reset']],$prefix.' initial='.$initial.': explicit unchanged status adds no generation beyond authorized reset and preserves forced-change audit');
                $before=data_snapshot($pdo,[$id]);$admin->import($kind,[$header,[$name,'','پس از بازنشانی','ساختگی','']],$format);$after=data_snapshot($pdo,[$id]);$expected=$before;$expected['users'][0]['first_name']='پس از بازنشانی';$expected['users'][0]['updated_at']=$after['users'][0]['updated_at'];
                data_check($after===$expected,$prefix.' initial='.$initial.': empty status accepts row and preserves existing forced-password lifecycle');
                foreach([1-$initial,$initial] as $desired) {
                    $before=sec_state($pdo,$id);$events=sec_events($pdo,$id);$admin->import($kind,[$header,[$name,'','آزمایشی','ساختگی',(string)$desired]],$format);$after=sec_state($pdo,$id);
                    data_check((int)$after['active']===$desired && (int)$after['version']===(int)$before['version']+1 && $after['password_hash']===$before['password_hash'] && $after['forced']===$before['forced'] && sec_events($pdo,$id)===$events,$prefix.' initial='.$initial.' change='.$desired.': exactly one session generation with password flag hash and audit preserved');
                }
            }
            foreach(['missing'=>null,'empty'=>'','whitespace'=>" \t\r\n ",'unicode_whitespace'=>"\u{00A0}\u{2003}",'inactive'=>'0','active'=>'1'] as $case=>$value) {
                $name=$prefix.'_new_'.$case;$header=['username','password','first_name','last_name','position_title'];$row=[$name,'CreationValid42!','آزمایشی','ساختگی','دبیر'];
                if($value!==null){$header[]='active';$row[]=$value;}
                $response=$admin->import($kind,[$header,$row],$format);$q=$pdo->prepare('SELECT id FROM users WHERE username=?');$q->execute([$name]);$id=(int)$q->fetchColumn();
                data_check($response[0]===200 && $id>0,$prefix.' new '.$case.': valid creation succeeds');$state=sec_state($pdo,$id);
                data_check((int)$state['active']===($value==='0'?0:1) && (int)$state['version']===1 && (int)$state['forced']===0 && password_verify('CreationValid42!',$state['password_hash']) && sec_events($pdo,$id)===[],$prefix.' new '.$case.': documented default explicit state and creation password lifecycle');
            }
            $name=$prefix.'_new_invalid';$neighbor=$prefix.'_new_neighbor';
            $header=['username','password','first_name','last_name','position_title','active'];
            $response=$admin->import($kind,[$header,[$name,'CreationValid42!','آزمایشی','ساختگی','دبیر','2'],[$neighbor,'CreationValid42!','آزمایشی','ساختگی','دبیر','0']],$format);
            $q=$pdo->prepare('SELECT COUNT(*) FROM users WHERE username=?');$q->execute([$name]);data_check(str_contains($response[1],'وضعیت فعال معتبر نیست.') && (int)$q->fetchColumn()===0,$prefix.': invalid new status rejects otherwise-valid account without partial creation');
            $q=$pdo->prepare('SELECT id FROM users WHERE username=?');$q->execute([$neighbor]);$neighborId=(int)$q->fetchColumn();data_check($neighborId>0 && (int)sec_state($pdo,$neighborId)['active']===0,$prefix.': valid new neighboring row commits with explicit inactive status');
            $name=$prefix.'_session';$id=data_filled($pdo,$name);$pdo->prepare('INSERT INTO personnel_password_state VALUES(?,7,0,NOW())')->execute([$id]);$client=new SecHttp($address);
            data_check($client->login($name,'OldSynthetic42!') && $client->request('/teacher/index.php')[0]===200,$prefix.': real pre-change session authenticated');
            foreach(['','1'] as $value){$admin->import($kind,[['username','first_name','last_name','active'],[$name,'آزمایشی','ساختگی',$value]],$format);data_check((int)sec_state($pdo,$id)['version']===7 && $client->request('/teacher/index.php')[0]===200,$prefix.': unchanged/empty status preserves real authenticated session');}
            $admin->import($kind,[['username','first_name','last_name','active'],[$name,'آزمایشی','ساختگی','0']],$format);data_check((int)sec_state($pdo,$id)['version']===8 && $client->request('/teacher/index.php')[0]===302,$prefix.': actual deactivation revokes pre-change HTTP session');
            $admin->import($kind,[['username','first_name','last_name','active'],[$name,'آزمایشی','ساختگی','1']],$format);data_check((int)sec_state($pdo,$id)['version']===9 && $client->request('/teacher/index.php')[0]===302,$prefix.': reactivation does not resurrect revoked session');
        }
    }
    foreach(['1','۱','بله','فعال','yes','true','0','۰','خیر','غیرفعال','no','false'] as $value)data_check(import_personnel_active($value)===(in_array($value,['1','۱','بله','فعال','yes','true'],true)?1:0),'existing explicit active vocabulary retained: '.$value);
    foreach(['2','on','off','enabled','disabled'] as $value)data_reject(fn()=>import_personnel_active($value),'active vocabulary not expanded: '.$value);
}
function data_registration(PDO $pdo,int $admin): void {
    $id=data_filled($pdo,'registration_existing',0);$profile=$pdo->query('SELECT * FROM personnel_profiles WHERE user_id='.$id)->fetch();$before=data_snapshot($pdo,[$id]);
    $pdo->prepare("INSERT INTO staff_registration_requests(first_name,last_name,national_code,personnel_code,position_id,mobile,emergency_mobile,session_digest,status,mobile_verified_at,password_hash,expires_at) VALUES('آزمایشی','ساختگی',?,?,?,'09000000004','09000000005',?,'pending',NOW(),?,DATE_ADD(NOW(),INTERVAL 1 HOUR))")->execute([$profile['national_code'],$profile['personnel_code'],$profile['position_id'],str_repeat('a',64),password_hash('RegistrationValid42!',PASSWORD_DEFAULT)]);$request=(int)$pdo->lastInsertId();
    $result=staff_registration_review($pdo,$request,$admin,true,'Synthetic approval');$after=data_snapshot($pdo,[$id]);
    data_check($result['approved']&&$after['users'][0]['id']===$id&&$after['users'][0]['active']===1&&$after['personnel_profiles'][0]['mobile_verified_at']!==null,'registration association targets the matched user and verifies approved phone');
    foreach(['personnel_code','custom_position_title','position_id','manager_user_id','attendance_shift','notes','registration_source'] as $field)data_check($after['personnel_profiles'][0][$field]===$before['personnel_profiles'][0][$field],'registration preserves unrelated profile field '.$field);
    data_check($after['personnel_workdays']===$before['personnel_workdays']&&(int)sec_state($pdo,$id)['version']===2,'registration preserves workdays and revokes existing sessions');
}
function data_authorization(PDO $pdo,SecHttp $admin,string $address): void {
    $delegate=(int)$pdo->query("SELECT id FROM users WHERE username='data_delegate'")->fetchColumn();
    $client=new SecHttp($address);data_check($client->login('data_delegate','OldSynthetic42!'),'delegated actor authenticates');
    $id=data_filled($pdo,'delegated_target');$before=data_snapshot($pdo,[$id]);
    $response=data_save_form($pdo,$client,$id,'delegated_target',['notes'=>'Denied']);data_check($response[0]===403&&data_snapshot($pdo,[$id])===$before,'page permission alone cannot modify profiles');
    $pdo->prepare("INSERT INTO admin_user_permissions(user_id,permission_key) VALUES(?,'teachers.edit')")->execute([$delegate]);
    $response=data_save_form($pdo,$client,$id,'delegated_target',['notes'=>'Allowed ordinary edit']);data_check($response[0]===302&&$pdo->query('SELECT notes FROM personnel_profiles WHERE user_id='.$id)->fetchColumn()==='Allowed ordinary edit','delegated authorized ordinary-profile edit remains functional');
    $before=data_snapshot($pdo,[$id]);$response=data_save_form($pdo,$client,$id,'delegated_target',['manager_user_id'=>$delegate]);data_check(data_snapshot($pdo,[$id])===$before,'delegated actor cannot change hierarchy');
    $response=$client->import('personnel',[['username','first_name','last_name','position_title'],['delegated_target','آزمایشی','ساختگی','دبیر']]);data_check($response[0]===403&&data_snapshot($pdo,[$id])===$before,'delegated actor cannot import personnel');
    $response=$admin->request('/admin/teachers.php',['_csrf'=>'invalid','action'=>'save','id'=>$id,'username'=>'delegated_target','first_name'=>'آزمایشی','last_name'=>'ساختگی','notes'=>'Rejected']);data_check($response[0]===419&&data_snapshot($pdo,[$id])===$before,'profile POST requires valid CSRF');
}
function data_http_child(string $php,array $payload): array {
    $process=proc_open([$php,__FILE__,'--http-worker'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);if(!is_resource($process))throw new RuntimeException('HTTP worker unavailable');fwrite($pipes[0],json_encode($payload,JSON_THROW_ON_ERROR));fclose($pipes[0]);stream_set_timeout($pipes[1],20);return [$process,$pipes];
}
function data_http_concurrency(PDO $pdo,array $settings,string $database,SecHttp $admin,string $address,string $php,string $temporary): void {
    $id=data_filled($pdo,'http_concurrent',0);$before=data_snapshot($pdo,[$id]);$second=null;$workers=[];$observer=data_pdo($settings);
    try {
        foreach(['admin/teachers.php','admin/import.php'] as $relative) {
            $path=$temporary.'/app/'.$relative;$source=file_get_contents($path);
            $source=str_replace('$pdo->beginTransaction();','$pdo->beginTransaction(); if(isset($_POST["_data_worker"]))$pdo->prepare("UPDATE data_barrier SET value=value+1 WHERE id=?")->execute([(int)$_POST["_data_worker"]]);',$source,$count);data_check($count>0,'test copy adds only transaction-observation barrier');file_put_contents($path,$source);
        }
        $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);$secondAddress=stream_socket_get_name($socket,false);fclose($socket);
        $second=proc_open([$php,'-d','session.save_path='.$temporary.'/sessions','-d','display_errors=1','-S',$secondAddress,'-t',$temporary.'/app',$temporary.'/router.php'],[0=>['file','/dev/null','r'],1=>['file',$temporary.'/second.log','a'],2=>['file',$temporary.'/second.log','a']],$pipes);
        if(!is_resource($second))throw new RuntimeException('Second server unavailable');for($i=0;$i<60;$i++){$probe=@stream_socket_client('tcp://'.$secondAddress,$errno,$error,.1);if($probe){fclose($probe);break;}usleep(50000);}
        $client=new SecHttp($secondAddress);data_check($client->login('sec_admin','OldSynthetic42!'),'concurrent HTTP requests use separate administrator sessions');
        $position=(int)$pdo->query("SELECT id FROM personnel_positions WHERE title='دبیر'")->fetchColumn();
        $forms=[['_csrf'=>$admin->csrf('/admin/teachers.php'),'action'=>'save','id'=>$id,'username'=>'http_concurrent','first_name'=>'آزمایشی','last_name'=>'ساختگی','position_id'=>$position,'notes'=>'ADMIN_CONCURRENT','_data_worker'=>0],['_csrf'=>$client->csrf('/admin/import.php'),'kind'=>'personnel','_data_worker'=>1]];
        $pdo->beginTransaction();personnel_profile_target($pdo,$id);
        foreach([0,1] as $i) {
            $workers[]=data_http_child($php,['address'=>$i===0?$address:$secondAddress,'cookie'=>$i===0?$admin->cookie:$client->cookie,'path'=>$i===0?'/admin/teachers.php':'/admin/import.php','form'=>$forms[$i],'rows'=>$i===0?null:[['username','first_name','last_name','personnel_code'],['http_concurrent','آزمایشی','ساختگی','HTTP_CONCURRENT']]]);
            $waiting=0;
            for($try=0;$try<50;$try++){$q=$observer->prepare('SELECT COUNT(DISTINCT w.requesting_trx_id) FROM information_schema.INNODB_LOCK_WAITS w JOIN information_schema.INNODB_LOCKS l ON l.lock_id=w.requested_lock_id WHERE l.lock_table=? AND (l.lock_data=? OR l.lock_data LIKE ?)');$q->execute(['`'.$database.'`.`users`',(string)$id,'%http_concurrent%']);$waiting=(int)$q->fetchColumn();if($waiting===$i+1)break;usleep(200000);}
            data_check($waiting===$i+1,'administrator/import HTTP transactions actually overlap on intended account');
        }
        $pdo->commit();foreach($workers as $i=>[$process,$pipes]){$out=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);$reply=json_decode($out,true,512,JSON_THROW_ON_ERROR);data_check($exit===0&&$errors===''&&$reply['status']===($i===0?302:200),'concurrent HTTP operation commits');}
        $after=data_snapshot($pdo,[$id]);$expected=$before;$expected['personnel_profiles'][0]['notes']='ADMIN_CONCURRENT';$expected['personnel_profiles'][0]['personnel_code']='HTTP_CONCURRENT';$expected['personnel_profiles'][0]['updated_at']=$after['personnel_profiles'][0]['updated_at'];data_check($after===$expected,'administrator and comprehensive import preserve both disjoint changes and all omitted data');
    }finally{if($pdo->inTransaction())$pdo->rollBack();foreach($workers as [$process,$pipes])if(is_resource($process)){proc_terminate($process);foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe);proc_close($process);}if(is_resource($second)){proc_terminate($second);proc_close($second);}}
}
function data_pdo(array $settings): PDO {return new PDO('mysql:host='.$settings['host'].';port='.($settings['port']??3306).';charset=utf8mb4',$settings['user'],$settings['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);}
function data_child(string $php,array $payload): array {
    $process=proc_open([$php,__FILE__,'--worker'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);if(!is_resource($process))throw new RuntimeException('Worker unavailable');stream_set_timeout($pipes[1],20);fwrite($pipes[0],json_encode($payload,JSON_THROW_ON_ERROR)."\n");
    $ready=json_decode((string)fgets($pipes[1]),true,512,JSON_THROW_ON_ERROR);return [$process,$pipes,$ready];
}
function data_workday_concurrency(PDO $pdo,array $settings,string $database,int $admin,string $php): void {
    $observer=data_pdo($settings);$other=data_filled($pdo,'workday_unrelated');$otherBefore=data_snapshot($pdo,[$other]);
    $pdo->exec("INSERT INTO personnel_positions(title) VALUES('Synthetic office R2')");$office=(int)$pdo->lastInsertId();$teaching=(int)$pdo->query("SELECT id FROM personnel_positions WHERE title='دبیر'")->fetchColumn();
    foreach([false,true] as $valid) {
        $name='workday_race_'.(int)$valid;$id=data_filled($pdo,$name);data_tx($pdo,fn()=>personnel_profile_save($pdo,$id,['position_id'=>$office]));$pdo->prepare('INSERT INTO personnel_password_state VALUES(?,7,0,NOW())')->execute([$id]);$before=data_snapshot($pdo,[$id]);$child=null;$pipes=[];
        try {
            $pdo->beginTransaction();import_personnel_row($pdo,[$name,'آزمایشی','ساختگی',$valid?'Synthetic office R2':'دبیر',$valid?'3':''],['username'=>0,'first_name'=>1,'last_name'=>2,'position_title'=>3,'workdays'=>4],$admin);
            $row=[$name,'تغییر','ساختگی','Synthetic office R2','ConcurrentPassword42!','0'];$map=['username'=>0,'first_name'=>1,'last_name'=>2,'position_title'=>3,'password'=>4,'active'=>5];
            $child=proc_open([$php,__FILE__,'--workday-worker'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);if(!is_resource($child))throw new RuntimeException('workday worker unavailable');stream_set_timeout($pipes[1],20);fwrite($pipes[0],json_encode(['database'=>$database,'admin'=>$admin,'row'=>$row,'map'=>$map],JSON_THROW_ON_ERROR)."\n");fclose($pipes[0]);$ready=json_decode((string)fgets($pipes[1]),true,512,JSON_THROW_ON_ERROR);
            $waiting=0;for($i=0;$i<50;$i++){$q=$observer->prepare('SELECT COUNT(*) FROM information_schema.INNODB_LOCK_WAITS w JOIN information_schema.INNODB_TRX t ON t.trx_id=w.requesting_trx_id JOIN information_schema.INNODB_LOCKS l ON l.lock_id=w.requested_lock_id WHERE t.trx_mysql_thread_id=? AND l.lock_table=? AND l.lock_index=\'PRIMARY\'');$q->execute([$ready['connection'],'`'.$database.'`.`users`']);$waiting=(int)$q->fetchColumn();if($waiting)break;usleep(200000);}
            data_check($waiting>0,'workday race '.(int)$valid.': real second transaction waits on account PRIMARY after taking its snapshot');$pdo->commit();$reply=json_decode((string)fgets($pipes[1]),true,512,JSON_THROW_ON_ERROR);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);data_check(proc_close($child)===0&&$error==='','workday race worker clean exit');$after=data_snapshot($pdo,[$id]);
            if(!$valid){
                data_check(!$reply['accepted']&&$reply['error']==='روزهای کاری پرسنل غیرتدریسی را وارد کنید.','workday stale-snapshot regression: invalid second import rejected by current-state workdays');
                $expected=$before;$expected['personnel_profiles'][0]['position_id']=$teaching;$expected['personnel_profiles'][0]['updated_at']=$after['personnel_profiles'][0]['updated_at'];$expected['personnel_workdays']=[];
                data_check($after===$expected,'rejected workday row preserves committed first operation and exact password session audit history and unrelated fields');
            }else{
                data_check($reply['accepted'],'valid concurrent workday request accepted');$expected=$before['personnel_profiles'][0];$expected['updated_at']=$after['personnel_profiles'][0]['updated_at'];data_check($after['personnel_profiles']===$before['personnel_profiles']||$after['personnel_profiles']===[$expected],'valid race preserves all unrelated profile fields');
                data_check($after['personnel_workdays']===[['user_id'=>$id,'weekday'=>3]],'valid race preserves current committed workday without supplying the column');$state=sec_state($pdo,$id);
                data_check((int)$state['version']===9&&(int)$state['forced']===1&&(int)$state['active']===0&&password_verify('ConcurrentPassword42!',$state['password_hash'])&&sec_events($pdo,$id)===[['actor_user_id'=>$admin,'action'=>'admin_reset']],'valid race retains reset hash forced state exact audit and independent activation revocation');
            }
            data_check(data_snapshot($pdo,[$other])===$otherBefore,'workday race preserves unrelated account');
        }finally{if($pdo->inTransaction())$pdo->rollBack();if(is_resource($child)){proc_terminate($child);foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe);proc_close($child);}}
    }
}

function data_concurrency(PDO $pdo,array $settings,string $database,int $admin,string $php): void {
    $observer=data_pdo($settings);$unrelated=data_filled($pdo,'reset_unrelated');$unrelatedBefore=data_snapshot($pdo,[$unrelated]);
    foreach(['new_code','existing_code','same_profile','missing_profile','profile_reset','reset_profile'] as $case) {
        $a=$case==='new_code'?0:(in_array($case,['profile_reset','reset_profile'],true)?data_filled($pdo,'concurrent_a_'.$case):sec_user($pdo,'concurrent_a_'.$case));$b=$case==='new_code'?0:($case==='existing_code'?sec_user($pdo,'concurrent_b_'.$case):$a);
        if(!in_array($case,['new_code','missing_profile'],true))data_tx($pdo,fn()=>personnel_profile_save($pdo,$a,['notes'=>'Original']));
        if($case==='existing_code')data_tx($pdo,fn()=>personnel_profile_save($pdo,$b,['notes'=>'Other original']));
        $beforeLoser=$case==='existing_code'?data_snapshot($pdo,[$b]):null;
        $profileBefore=$a?data_snapshot($pdo,[$a]):null;$children=[];
        try {
            foreach([0,1] as $i) {
                $operation=($case==='profile_reset'&&$i===1)||($case==='reset_profile'&&$i===0)?'reset':'profile';
                $patch=in_array($case,['new_code','existing_code'],true)?['personnel_code'=>'CONCURRENT_'.$case]:($i===0?['notes'=>'First committed']:['personnel_code'=>'SECOND_'.$case]);
                $children[]=data_child($php,['database'=>$database,'worker'=>$i,'admin'=>$admin,'id'=>$i===0?$a:$b,'name'=>'created_'.$case.'_'.$i,'operation'=>$operation,'patch'=>$patch]);
            }
            fwrite($children[0][1][0],"go\n");$first=json_decode((string)fgets($children[0][1][1]),true,512,JSON_THROW_ON_ERROR);data_check($first['success'],'concurrent '.$case.': first operation writes before commit');
            fwrite($children[1][1][0],"go\n");$connection=$children[1][2]['connection'];$waiting=0;
            for($i=0;$i<50;$i++){$waiting=(int)$observer->query('SELECT COUNT(*) FROM information_schema.INNODB_LOCK_WAITS w JOIN information_schema.INNODB_TRX t ON t.trx_id=w.requesting_trx_id WHERE t.trx_mysql_thread_id='.(int)$connection)->fetchColumn();if($waiting)break;usleep(200000);}
            data_check($waiting>0,'concurrent '.$case.': second real transaction overlaps and waits');
            fwrite($children[0][1][0],"commit\n");fclose($children[0][1][0]);
            $second=json_decode((string)fgets($children[1][1][1]),true,512,JSON_THROW_ON_ERROR);fwrite($children[1][1][0],"commit\n");fclose($children[1][1][0]);
            foreach($children as [$child,$pipes]){stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);data_check(proc_close($child)===0&&$errors==='','concurrent '.$case.': worker closes cleanly');}
            $aid=$children[0][2]['id'];$bid=$children[1][2]['id'];
            if(in_array($case,['new_code','existing_code'],true)) {
                data_check(!$second['success'],'concurrent '.$case.': duplicate loser rejected');$q=$pdo->prepare('SELECT user_id FROM personnel_profiles WHERE personnel_code=?');$q->execute(['CONCURRENT_'.$case]);data_check($q->fetchAll(PDO::FETCH_COLUMN)===[$aid],'concurrent '.$case.': unique code belongs exclusively to first user');
                if($case==='existing_code')data_check(data_snapshot($pdo,[$b])===$beforeLoser,'concurrent existing-code loser is unchanged');
                if($case==='new_code')data_check((int)$pdo->query('SELECT COUNT(*) FROM users WHERE id='.(int)$bid)->fetchColumn()===0,'concurrent creation loser leaves no orphan user');
            } else {
                data_check($second['success'],'concurrent '.$case.': both valid operations commit');$profile=$pdo->query('SELECT * FROM personnel_profiles WHERE user_id='.(int)$aid)->fetch();
                data_check((int)$pdo->query('SELECT COUNT(*) FROM personnel_profiles WHERE user_id='.(int)$aid)->fetchColumn()===1,'concurrent '.$case.': one intended profile');
                if(in_array($case,['profile_reset','reset_profile'],true)) {
                    $expected=$profileBefore['personnel_profiles'][0];$expected[$case==='profile_reset'?'notes':'personnel_code']=$case==='profile_reset'?'First committed':'SECOND_'.$case;$expected['updated_at']=$profile['updated_at'];
                    data_check($profile===$expected,'profile/reset exact final notes code and unrelated profile fields: '.$case);$state=sec_state($pdo,$aid);
                    data_check(password_verify('ConcurrentPassword42!',$state['password_hash'])&&!password_verify('OldSynthetic42!',$state['password_hash'])&&(int)$state['version']===2&&(int)$state['forced']===1&&sec_events($pdo,$aid)===[['actor_user_id'=>$admin,'action'=>'admin_reset']],'profile/reset exact hash generation forced flag audit actor and action: '.$case);
                    data_check(data_snapshot($pdo,[$unrelated])===$unrelatedBefore,'profile/reset unrelated account unchanged: '.$case);
                }
                else data_check($profile['notes']==='First committed'&&$profile['personnel_code']==='SECOND_'.$case,'concurrent disjoint patches preserve both changes');
            }
        }finally{foreach($children as [$child,$pipes])if(is_resource($child)){proc_terminate($child);foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe);proc_close($child);}}
    }
}
if(defined('DATA001_HELPERS_ONLY')&&DATA001_HELPERS_ONLY===true)return;
if(($argv[1]??'')==='--http-worker'){$input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);$client=new SecHttp($input['address']);$client->cookie=$input['cookie'];$response=$client->request($input['path'],$input['form'],$input['rows']);echo json_encode(['status'=>$response[0]],JSON_THROW_ON_ERROR);exit;}
if(($argv[1]??'')==='--inventory'){echo json_encode(array_values(array_unique(array_merge(data_web_files(),['tests/data001_personnel.php','tests/sec001_personnel.php','tests/stab001_installation.php','database/schema.sql']))),JSON_THROW_ON_ERROR);exit;}
$path=getenv('DATA001_TEST_CONFIG');if(!$path||!is_file($path)){fwrite(STDERR,"NOT RUN: DATA001_TEST_CONFIG required\n");exit(2);}$settings=require $path;if(($settings['disposable']??false)!==true)exit(2);$pdo=data_pdo($settings);$php=getenv('DATA001_PHP_BIN')?:PHP_BINARY;
$databasePrefix=stab_database_prefix($settings,'data001');

if(($argv[1]??'')==='--workday-worker') {
    $input=json_decode((string)fgets(STDIN),true,512,JSON_THROW_ON_ERROR);if(!preg_match('/\A'.$databasePrefix.'[a-f0-9]{16}\z/',$input['database']))exit(2);$pdo->exec('USE `'.$input['database'].'`');$pdo->exec('SET SESSION innodb_lock_wait_timeout=30');$pdo->beginTransaction();echo json_encode(['connection'=>(int)$pdo->query('SELECT CONNECTION_ID()')->fetchColumn()])."\n";flush();
    try{import_personnel_row($pdo,$input['row'],$input['map'],$input['admin']);$pdo->commit();$reply=['accepted'=>true];}catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();$reply=['accepted'=>false,'error'=>$error->getMessage()];}echo json_encode($reply,JSON_THROW_ON_ERROR)."\n";exit;
}
if(($argv[1]??'')==='--worker') {
    $input=json_decode((string)fgets(STDIN),true,512,JSON_THROW_ON_ERROR);if(!preg_match('/\A'.$databasePrefix.'[a-f0-9]{16}\z/',$input['database']))exit(2);$pdo->exec('USE `'.$input['database'].'`');$pdo->exec('SET SESSION innodb_lock_wait_timeout=30');$pdo->beginTransaction();
    $id=$input['id']?:sec_user($pdo,$input['name']);$pdo->prepare('UPDATE data_barrier SET value=value+1 WHERE id=?')->execute([$input['worker']]);echo json_encode(['id'=>$id,'connection'=>(int)$pdo->query('SELECT CONNECTION_ID()')->fetchColumn()])."\n";flush();fgets(STDIN);
    try {if($input['operation']==='reset')personnel_password_admin_reset($pdo,$input['admin'],$id,'ConcurrentPassword42!');else personnel_profile_save($pdo,$id,$input['patch']);echo json_encode(['success'=>true])."\n";flush();fgets(STDIN);$pdo->commit();}
    catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();echo json_encode(['success'=>false,'type'=>get_class($error)])."\n";flush();fgets(STDIN);}exit;
}
$database=$databasePrefix.bin2hex(random_bytes(8));$temporary=sys_get_temp_dir().'/data001_http_'.bin2hex(random_bytes(8));$server=null;
$activeOnly=str_starts_with($argv[1]??'','--active-only=')?substr($argv[1],strlen('--active-only=')):null;
if($activeOnly!==null && !in_array($activeOnly,['teachers','personnel'],true))exit(2);
$created=false;$ownsTemporary=false;
try {
    echo 'Engine '.$pdo->query('SELECT VERSION()')->fetchColumn().'; PHP '.PHP_VERSION."\n";$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');$created=true;$pdo->exec('USE `'.$database.'`');stab_sql($pdo,file_get_contents(__DIR__.'/../database/schema.sql'));
    $admin=sec_user($pdo,'sec_admin','admin');$pdo->exec('CREATE TABLE data_barrier(id INT PRIMARY KEY,value INT NOT NULL) ENGINE=InnoDB');$pdo->exec('INSERT INTO data_barrier VALUES(0,0),(1,0)');
    if(($argv[1]??'')!=='--identity-only' && $activeOnly===null){data_profile_tests($pdo,$admin);data_isolation();}
    if(!mkdir($temporary,0700))throw new RuntimeException('Cannot create HTTP directory');$ownsTemporary=true;data_copy(dirname(__DIR__),$temporary.'/app');stab_expose_downstream_schema_faults($temporary.'/app');mkdir($temporary.'/sessions',0700);mkdir($temporary.'/app/config',0700);
    $cfg=['db_host'=>$settings['host'].';port='.($settings['port']??3306),'db_name'=>$database,'db_user'=>$settings['user'],'db_pass'=>$settings['password'],'base_url'=>'','registration_enabled'=>false,'registration_otp_pepper'=>'synthetic','limosms_api_key'=>''];file_put_contents($temporary.'/app/config/config.php','<?php return '.var_export($cfg,true).';');chmod($temporary.'/app/config/config.php',0600);file_put_contents($temporary.'/router.php','<?php $_SERVER["HTTPS"]="on";return false;');
    $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);$address=stream_socket_get_name($socket,false);fclose($socket);$server=proc_open([$php,'-d','session.save_path='.$temporary.'/sessions','-d','display_errors=1','-S',$address,'-t',$temporary.'/app',$temporary.'/router.php'],[0=>['file','/dev/null','r'],1=>['file',$temporary.'/server.log','a'],2=>['file',$temporary.'/server.log','a']],$pipes);if(!is_resource($server))throw new RuntimeException('DATA HTTP server unavailable');$ready=false;
    for($i=0;$i<60;$i++){$probe=@stream_socket_client('tcp://'.$address,$errno,$error,.1);if($probe){fclose($probe);$ready=true;break;}usleep(50000);}data_check($ready,'DATA HTTP server starts');$manager=new SecHttp($address);data_check($manager->login('sec_admin','OldSynthetic42!'),'real administrator login');
    if(($argv[1]??'')==='--workdays-only')data_workday_concurrency($pdo,$settings,$database,$admin,$php);
    elseif($activeOnly!==null)data_active_contract($pdo,$manager,$address,$activeOnly);
    else {
        data_identity_http($pdo,$manager);
        if(($argv[1]??'')!=='--identity-only'){data_imports($pdo,$manager);data_active_contract($pdo,$manager,$address);data_authorization($pdo,$manager,$address);data_registration($pdo,$admin);data_concurrency($pdo,$settings,$database,$admin,$php);data_workday_concurrency($pdo,$settings,$database,$admin,$php);data_http_concurrency($pdo,$settings,$database,$manager,$address,$php,$temporary);}
    }
    foreach(['personnel_profiles','personnel_password_state','personnel_password_events'] as $table)data_check((int)$pdo->query('SELECT COUNT(*) FROM '.$table.' t LEFT JOIN users u ON u.id=t.user_id WHERE u.id IS NULL')->fetchColumn()===0,'no orphan records in '.$table);
    echo 'PASS DATA-001: '.$dataChecks." checks\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();if(is_resource($server)){proc_terminate($server);proc_close($server);}if($ownsTemporary)stab_remove_tree($temporary);if($created)$pdo->exec('DROP DATABASE `'.$database.'`');}
