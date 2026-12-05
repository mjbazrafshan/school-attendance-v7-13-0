<?php
/**
 * راهنمای فایل: includes/personnel_import.php
 * مسئولیت: ارائهٔ تابع‌های کمکی منطق کسب‌وکار برای بخش‌های دیگر سامانه.
 * مسیر اجرا: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود.
 * وابستگی‌های مستقیم: بدون require مستقیم در متن فایل.
 * جدول‌های اشاره‌شده در SQL این فایل: personnel_positions, personnel_profiles, personnel_workdays, position_id, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

declare(strict_types=1);
require_once __DIR__.'/personnel_password_service.php';
require_once __DIR__.'/personnel_profile_service.php';
/** All personnel fields are mapped to existing users, profiles, positions, and workdays. */
/**
 * تابع import_personnel_shift: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $value (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/personnel_import.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function import_personnel_shift(string $value): string {
    $v=trim($value);
    return match($v){'','morning','صبح'=>'morning','afternoon','عصر'=>'afternoon','both','هر دو','هردو','صبح و عصر'=>'both',default=>throw new RuntimeException('شیفت باید صبح، عصر یا هردو باشد.')};
}
/**
 * تابع import_personnel_workdays: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $value (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/personnel_import.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function import_personnel_workdays(string $value): array {
    $v=trim(normalize_digits($value));if($v==='')return [];
    $days=[];$names=['شنبه'=>0,'یکشنبه'=>1,'دوشنبه'=>2,'سه‌شنبه'=>3,'چهارشنبه'=>4,'پنجشنبه'=>5];
    foreach(preg_split('/[,،;|]+/u',$v) as $part){
        $x=trim($part);
        if($x==='')continue;
        $day=array_key_exists($x,$names)?$names[$x]:(ctype_digit($x)?(int)$x:-1);
        if($day<0||$day>5)throw new RuntimeException('روز کاری نامعتبر: '.$x);
        $days[$day]=$day;
    }
    sort($days);return array_values($days);
}
/**
 * تابع import_personnel_active: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $raw (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: int؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/personnel_import.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function import_personnel_active(string $raw): int {
    $v=strtolower(trim(normalize_digits($raw)));
    return match($v){'','1','بله','فعال','yes','true'=>1,'0','خیر','غیرفعال','no','false'=>0,default=>throw new RuntimeException('وضعیت فعال معتبر نیست.')};
}
/** Must be executed in the caller's transaction. Managers must already exist in the DB. */
/**
 * تابع import_personnel_row: انجام وظیفهٔ تعیین‌شده با نام تابع؛ جزئیات شرایط در دستورات تابع قرار دارد.
 * ورودی‌ها: $pdo, $row, $map (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/personnel_import.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function import_personnel_row(PDO $pdo,array $row,array $map,int $actorId): bool {
    personnel_password_require_admin($pdo,$actorId);
    $cell=static fn(string $field):string=>import_cell($row,$map,$field);
    $username=$cell('username');$first=$cell('first_name');$last=$cell('last_name');$password=import_password_cell($row,$map);
    $phone=$cell('phone');$position=$cell('position_title');$manager=$cell('manager_username');
    $code=$cell('personnel_code');$notes=$cell('notes');$shift=import_personnel_shift($cell('attendance_shift'));
    $days=import_personnel_workdays($cell('workdays'));$activeRaw=$cell('active');
    // Missing/blank status means no request for existing accounts; new accounts default to active.
    $active=preg_match('/\A[\p{Z}\s]*\z/u',$activeRaw)===1?null:import_personnel_active($activeRaw);
    foreach(['username'=>$username,'first_name'=>$first,'last_name'=>$last] as $key=>$value){if($value==='')throw new RuntimeException('فیلد الزامی خالی است: '.$key);}
    foreach(['username'=>$username,'first_name'=>$first,'last_name'=>$last,'phone'=>$phone,'position_title'=>$position,'manager_username'=>$manager,'personnel_code'=>$code,'notes'=>$notes] as $key=>$value){
      $limit=['username'=>80,'first_name'=>100,'last_name'=>100,'phone'=>40,'position_title'=>120,'manager_username'=>80,'personnel_code'=>60,'notes'=>500][$key];
      if((function_exists('mb_strlen')?mb_strlen($value,'UTF-8'):preg_match_all('/./us',$value))>$limit)throw new RuntimeException('طول مقدار '.$key.' بیش از حد است.');
    }
    $existing=personnel_profile_import_target($pdo,$username);
    if($existing && $existing['role']!=='teacher')throw new RuntimeException('نام کاربری متعلق به نقش دیگری است.');
    $id=$existing?(int)$existing['id']:0;
    $profile=$id?personnel_profile_locked($pdo,$id):null;
    if($position==='' && (!$profile || isset($map['position_title'])))throw new RuntimeException('عنوان سمت الزامی است.');
    if($id===0)personnel_password_validate($password,false);
    $managerId=!isset($map['manager_username']) && $profile?$profile['manager_user_id']:null;
    if($manager!==''){
      $q=$pdo->prepare("SELECT id FROM users WHERE username=? AND role='teacher' AND active=1");$q->execute([$manager]);$managerId=(int)$q->fetchColumn();
      if($managerId<1)throw new RuntimeException('مسئول مستقیم هنوز ثبت نشده یا غیرفعال است؛ ابتدا ردیف مسئول را وارد کنید.');
      if($managerId===$id && $id>0)throw new RuntimeException('هر فرد نمی‌تواند مسئول خودش باشد.');
      $visited=[];$cursor=$managerId;
      while($cursor>0){if(isset($visited[$cursor])||$cursor===$id && $id>0)throw new RuntimeException('ساختار مسئول مستقیم چرخه دارد.');$visited[$cursor]=true;
        $q=$pdo->prepare('SELECT manager_user_id FROM personnel_profiles WHERE user_id=? FOR UPDATE');$q->execute([$cursor]);$cursor=(int)$q->fetchColumn();}
    }
    if(!isset($map['position_title']) && $profile) {
        $positionId=$profile['position_id'];
        $q=$pdo->prepare('SELECT title FROM personnel_positions WHERE id=? LOCK IN SHARE MODE');$q->execute([$positionId]);$position=(string)($q->fetchColumn()?:'');
    } else {
        $q=$pdo->prepare('SELECT id,active FROM personnel_positions WHERE title=? LOCK IN SHARE MODE');$q->execute([$position]);$positionRow=$q->fetch();
        if($positionRow && !(int)$positionRow['active'])throw new RuntimeException('سمت انتخابی غیرفعال است.');
        if($positionRow){$positionId=(int)$positionRow['id'];}
        else{$q=$pdo->prepare('INSERT INTO personnel_positions(title,is_system,active) VALUES(?,0,1)');$q->execute([$position]);$positionId=(int)$pdo->lastInsertId();}
    }
    if(!in_array($position,['دبیر','هنرآموز'],true) && (!$profile || isset($map['workdays']) || isset($map['position_title']))) {
        $effectiveDays=$days;
        if($profile && !isset($map['workdays']))$effectiveDays=personnel_profile_workdays($pdo,$id);
        if(!$effectiveDays)throw new RuntimeException('روزهای کاری پرسنل غیرتدریسی را وارد کنید.');
    }
    if($code!==''){$q=$pdo->prepare('SELECT user_id FROM personnel_profiles WHERE personnel_code=? AND user_id<>?');$q->execute([$code,$id]);if($q->fetchColumn())throw new RuntimeException('کد پرسنلی قبلاً استفاده شده است.');}
    if($id){
        if($password!=='')personnel_password_admin_reset($pdo,$actorId,$id,$password);
        if($active!==null)personnel_password_set_active($pdo,$id,$active);
        if(isset($map['phone']))personnel_profile_phone($pdo,$id,$phone!==''?$phone:null);
        $pdo->prepare("UPDATE users SET first_name=?,last_name=? WHERE id=? AND role='teacher'")
            ->execute([$first,$last,$id]);
    } else {
        $pdo->prepare("INSERT INTO users(username,password_hash,role,first_name,last_name,phone,active) VALUES(?,?,'teacher',?,?,?,?)")
            ->execute([$username,password_hash($password,PASSWORD_DEFAULT),$first,$last,$phone!==''?$phone:null,$active??1]);
        $id=(int)$pdo->lastInsertId();
    }
    $patch=[];
    foreach(['position_title'=>['position_id',$positionId],'manager_username'=>['manager_user_id',$managerId],'personnel_code'=>['personnel_code',$code!==''?$code:null],'notes'=>['notes',$notes!==''?$notes:null],'attendance_shift'=>['attendance_shift',$shift]] as $column=>[$field,$value]) {
        if(isset($map[$column]) || (!$profile && $field==='position_id'))$patch[$field]=$value;
    }
    personnel_profile_save($pdo,$id,$patch);
    if(isset($map['workdays']) || !$profile) {
        $pdo->prepare('DELETE FROM personnel_workdays WHERE user_id=?')->execute([$id]);
        if(!in_array($position,['دبیر','هنرآموز'],true))foreach($days as $d)$pdo->prepare('INSERT INTO personnel_workdays(user_id,weekday) VALUES(?,?)')->execute([$id,$d]);
    }
    return $existing===null;
}
