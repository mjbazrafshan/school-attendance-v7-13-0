<?php
/** Identity-safe profile persistence. Caller owns authorization and the complete workflow transaction. */
declare(strict_types=1);

function personnel_profile_target(PDO $pdo,int $userId): array
{
    if(!$pdo->inTransaction())throw new LogicException('Profile operation requires caller transaction');
    $q=$pdo->prepare("SELECT id,phone FROM users WHERE id=? AND role='teacher' FOR UPDATE");$q->execute([$userId]);
    $user=$q->fetch(PDO::FETCH_ASSOC);
    if(!$user)throw new RuntimeException('حساب پرسنل یافت نشد.');
    return $user;
}

/** Resolve a username, then lock by PRIMARY identity, preserving the column's collation. */
function personnel_profile_import_target(PDO $pdo,string $username): ?array
{
    if(!$pdo->inTransaction())throw new LogicException('Profile operation requires caller transaction');
    $q=$pdo->prepare('SELECT id FROM users WHERE username=?');$q->execute([$username]);$id=$q->fetchColumn();
    if($id===false)return null;
    $q=$pdo->prepare('SELECT id,role FROM users FORCE INDEX (PRIMARY) WHERE id=? AND username=? FOR UPDATE');$q->execute([$id,$username]);$user=$q->fetch(PDO::FETCH_ASSOC);
    if(!$user)throw new RuntimeException('شناسه حساب هم‌زمان تغییر کرده است؛ ردیف را دوباره بررسی کنید.');
    if($user['role']!=='teacher')throw new RuntimeException('نام کاربری متعلق به نقش دیگری است.');
    return $user;
}

/** Caller holds the profile lock before validating/writing days; use a current read, never an old RR snapshot. */
function personnel_profile_workdays(PDO $pdo,int $userId): array
{
    personnel_profile_target($pdo,$userId);
    $q=$pdo->prepare('SELECT weekday FROM personnel_workdays WHERE user_id=? ORDER BY weekday FOR UPDATE');$q->execute([$userId]);
    return $q->fetchAll(PDO::FETCH_COLUMN);
}

function personnel_profile_locked(PDO $pdo,int $userId): ?array
{
    personnel_profile_target($pdo,$userId);
    $q=$pdo->prepare('SELECT * FROM personnel_profiles WHERE user_id=? FOR UPDATE');$q->execute([$userId]);
    return $q->fetch(PDO::FETCH_ASSOC)?:null;
}

/** Missing keys preserve existing values; explicit blank optional text means NULL, as in the forms. */
function personnel_profile_save(PDO $pdo,int $userId,array $patch): void
{
    $existing=personnel_profile_locked($pdo,$userId);
    $textLimits=['custom_position_title'=>120,'personnel_code'=>60,'notes'=>500,'national_code'=>10,'emergency_mobile'=>11];
    $allowed=array_merge(array_keys($textLimits),['position_id','manager_user_id','attendance_shift','mobile_verified_at','registration_source']);
    foreach($patch as $field=>&$value) {
        if(!in_array($field,$allowed,true))throw new LogicException('Unsupported profile field');
        if(isset($textLimits[$field]) && $value!==null) {
            if(!is_string($value)||preg_match('//u',$value)!==1||preg_match_all('/./us',$value)>$textLimits[$field])throw new RuntimeException('مقدار یکی از فیلدهای پروفایل معتبر نیست.');
            if($value==='')$value=null;
        }
        if(in_array($field,['position_id','manager_user_id'],true) && $value!==null && (!is_int($value)||$value<1))throw new RuntimeException('شناسه سمت یا مسئول معتبر نیست.');
        if($field==='attendance_shift'&&!in_array($value,['morning','afternoon','both'],true))throw new RuntimeException('شیفت معتبر نیست.');
        if($field==='registration_source'&&!in_array($value,['admin','self_registration'],true))throw new LogicException('Invalid registration source');
        if($field==='mobile_verified_at'&&$value!==null&&!is_string($value))throw new LogicException('Invalid verification timestamp');
    }
    unset($value);
    if($existing && !$patch)return;
    $fields=array_keys($patch);$values=array_values($patch);
    try {
        if($existing) {
            $sql='UPDATE personnel_profiles SET '.implode(',',array_map(static fn(string $field):string=>$field.'=?',$fields)).' WHERE user_id=?';
            $values[]=$userId;
        } else {
            $sql='INSERT INTO personnel_profiles(user_id'.($fields?','.implode(',',$fields):'').') VALUES('.implode(',',array_fill(0,count($fields)+1,'?')).')';
            array_unshift($values,$userId);
        }
        $pdo->prepare($sql)->execute($values);
    }catch(PDOException $error) {
        // The UNIQUE constraints are authoritative, including concurrent conflicts and collation.
        if((string)$error->getCode()==='23000' && (int)($error->errorInfo[1]??0)===1062)throw new RuntimeException('کد پرسنلی یا کد ملی قبلاً به حساب دیگری اختصاص یافته است.');
        throw $error;
    }
}

/** The caller's transaction also owns phone/profile/password changes. Approval may reverify afterwards. */
function personnel_profile_phone(PDO $pdo,int $userId,?string $phone): void
{
    if($phone!==null && (preg_match('//u',$phone)!==1 || preg_match_all('/./us',$phone)>40))throw new RuntimeException('شماره تماس معتبر نیست.');
    $user=personnel_profile_target($pdo,$userId);
    $pdo->prepare("UPDATE users SET phone=? WHERE id=? AND role='teacher'")->execute([$phone,$userId]);
    if((string)$user['phone']!==(string)$phone)$pdo->prepare('UPDATE personnel_profiles SET mobile_verified_at=NULL WHERE user_id=?')->execute([$userId]);
}

/** Legacy simple-import behavior: only supply the default position when the profile lacks one. */
function personnel_profile_ensure_teaching(PDO $pdo,int $userId): void
{
    $profile=personnel_profile_locked($pdo,$userId);
    if($profile && $profile['position_id']!==null)return;
    $position=(int)$pdo->query("SELECT id FROM personnel_positions WHERE title='دبیر' LIMIT 1")->fetchColumn();
    if($position<1)throw new RuntimeException('سمت پیش‌فرض دبیر تعریف نشده است.');
    personnel_profile_save($pdo,$userId,['position_id'=>$position]);
}
