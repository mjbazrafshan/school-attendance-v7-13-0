<?php
/** Administrative assessment calendar integrated with existing course grade ledger. */
declare(strict_types=1);
require_once __DIR__.'/course_grades.php';

function assessment_admin_guard(array $actor): void {
    if(($actor['role']??'')!=='admin' || (int)($actor['active']??0)!==1)throw new RuntimeException('عملیات فقط برای مدیر اصلی مجاز است.');
}
function assessment_admin_types(): array {return course_grade_types();}

function assessment_admin_assignment_options(PDO $pdo): array {
    return $pdo->query("SELECT ta.id,ta.class_id,sub.title subject_title,c.name class_name,
        g.name grade_name,m.title major_title,y.name year_name,
        CONCAT_WS(' ',u.first_name,u.last_name) teacher_name
        FROM teaching_assignments ta JOIN school_classes c ON c.id=ta.class_id
        JOIN academic_years y ON y.id=c.academic_year_id
        JOIN subjects sub ON sub.id=ta.subject_id
        JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id
        JOIN users u ON u.id=ta.teacher_user_id
        WHERE y.is_current=1 AND ta.active=1 AND c.active=1 AND sub.active=1
        ORDER BY g.sort_order,m.title,c.name,sub.title,ta.id")->fetchAll();
}

function assessment_admin_validate(array $post): array {
    $title=trim(is_string($post['title']??null)?$post['title']:'');
    $type=is_string($post['assessment_type']??null)?$post['assessment_type']:'';
    $dateInput=is_string($post['held_on']??null)?$post['held_on']:'';
    $date=ui_date_to_gregorian($dateInput);
    if($title==='' || preg_match('//u',$title)!==1 || preg_match_all('/./us',$title)>120 || !array_key_exists($type,assessment_admin_types()) || $date===null || !valid_date($date)) {
        throw new RuntimeException('عنوان، نوع و تاریخ شمسی آزمون معتبر نیست.');
    }
    if(!is_string($post['max_score']??null) || !is_string($post['weight']??null))throw new RuntimeException('نمره و ضریب باید به صورت عدد وارد شوند.');
    $max=course_grade_decimal($post['max_score'],1,100,'نمره کامل');
    $weight=course_grade_decimal($post['weight'],0.25,10,'ضریب');
    $time=trim(normalize_digits(is_string($post['starts_at']??null)?$post['starts_at']:''));
    if($time!=='' && !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$time))throw new RuntimeException('ساعت آزمون باید در قالب HH:MM باشد.');
    $durationRaw=trim(normalize_digits(is_string($post['duration_minutes']??null)?$post['duration_minutes']:''));
    if($durationRaw!=='' && (!ctype_digit($durationRaw) || (int)$durationRaw<1 || (int)$durationRaw>600))throw new RuntimeException('مدت آزمون باید ۱ تا ۶۰۰ دقیقه باشد.');
    $venue=trim(is_string($post['venue']??null)?$post['venue']:'');
    $instructions=trim(is_string($post['instructions']??null)?$post['instructions']:'');
    if(preg_match('//u',$venue)!==1 || preg_match('//u',$instructions)!==1 || preg_match_all('/./us',$venue)>160 || preg_match_all('/./us',$instructions)>500)
        throw new RuntimeException('طول متن مکان یا توضیحات نامعتبر است.');
    return ['title'=>$title,'type'=>$type,'date'=>$date,'max'=>$max,'weight'=>$weight,
        'time'=>$time===''?null:$time.':00','duration'=>$durationRaw===''?null:(int)$durationRaw,
        'venue'=>$venue,'instructions'=>$instructions];
}

function assessment_admin_lock_assignment(PDO $pdo,int $assignmentId): void {
    if($assignmentId<1)throw new RuntimeException('تخصیص درس معتبر نیست.');
    $q=$pdo->prepare("SELECT ta.id FROM teaching_assignments ta
        JOIN school_classes c ON c.id=ta.class_id
        JOIN academic_years y ON y.id=c.academic_year_id
        JOIN subjects sub ON sub.id=ta.subject_id
        WHERE ta.id=? AND ta.active=1 AND c.active=1 AND sub.active=1 AND y.is_current=1 FOR UPDATE");
    $q->execute([$assignmentId]);
    if(!$q->fetchColumn())throw new RuntimeException('این درس یا کلاس برای سال جاری فعال نیست.');
}

function assessment_admin_create(PDO $pdo,array $actor,int $assignmentId,array $post): int {
    assessment_admin_guard($actor);
    $data=assessment_admin_validate($post);
    $pdo->beginTransaction();
    try{
        assessment_admin_lock_assignment($pdo,$assignmentId);
        $q=$pdo->prepare('INSERT INTO course_assessments(assignment_id,title,assessment_type,held_on,max_score,weight,created_by) VALUES(?,?,?,?,?,?,?)');
        $q->execute([$assignmentId,$data['title'],$data['type'],$data['date'],$data['max'],$data['weight'],(int)$actor['id']]);
        $assessmentId=(int)$pdo->lastInsertId();
        $q=$pdo->prepare('INSERT INTO course_assessment_plans(assessment_id,starts_at,duration_minutes,venue,instructions,status) VALUES(?,?,?,?,?,\'draft\')');
        $q->execute([$assessmentId,$data['time'],$data['duration'],$data['venue'],$data['instructions']]);
        course_grade_audit($pdo,$assignmentId,null,$assessmentId,'assessment_create',null,null,'ایجاد توسط مدیر', (int)$actor['id']);
        $pdo->commit();return $assessmentId;
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}

function assessment_admin_update(PDO $pdo,array $actor,int $assessmentId,int $expectedVersion,array $post): void {
    assessment_admin_guard($actor);
    if($assessmentId<1 || $expectedVersion<0)throw new RuntimeException('شناسه یا نسخه ویرایش نامعتبر است.');
    $data=assessment_admin_validate($post);
    $pdo->beginTransaction();
    try{
        $q=$pdo->prepare('SELECT * FROM course_assessments WHERE id=? FOR UPDATE');$q->execute([$assessmentId]);$assessment=$q->fetch();
        if(!$assessment)throw new RuntimeException('ارزشیابی پیدا نشد.');
        $assignmentId=(int)$assessment['assignment_id'];
        assessment_admin_lock_assignment($pdo,$assignmentId);
        $q=$pdo->prepare('SELECT version,status,published_at FROM course_assessment_plans WHERE assessment_id=? FOR UPDATE');$q->execute([$assessmentId]);$plan=$q->fetch();
        $current=$plan?(int)$plan['version']:0;
        if($current!==$expectedVersion)throw new RuntimeException('این فرم قبلاً توسط کاربر دیگری تغییر کرده است. صفحه را تازه‌سازی کنید.');
        $changed = $assessment['title']!==$data['title'] || $assessment['assessment_type']!==$data['type']
            || $assessment['held_on']!==$data['date'] || abs((float)$assessment['max_score']-$data['max'])>0.001
            || abs((float)$assessment['weight']-$data['weight'])>0.001;
        if($changed){
            $q=$pdo->prepare('SELECT COUNT(*) FROM course_marks WHERE assessment_id=?');$q->execute([$assessmentId]);
            $hasMarks=(int)$q->fetchColumn()>0;
            $q=$pdo->prepare("SELECT COUNT(*) FROM course_grade_audit WHERE assessment_id=? AND action IN ('mark_set','mark_clear')");$q->execute([$assessmentId]);
            if($hasMarks || (int)$q->fetchColumn()>0)throw new RuntimeException('عنوان، تاریخ، نمره کامل و ضریب آزمون دارای سابقه نمره قابل تغییر نیستند. می‌توانید فقط اطلاعات زمان، مکان و راهنما را تغییر دهید.');
            $q=$pdo->prepare('UPDATE course_assessments SET title=?,assessment_type=?,held_on=?,max_score=?,weight=? WHERE id=?');
            $q->execute([$data['title'],$data['type'],$data['date'],$data['max'],$data['weight'],$assessmentId]);
        }
        if($plan){
            $q=$pdo->prepare('UPDATE course_assessment_plans SET starts_at=?,duration_minutes=?,venue=?,instructions=?,version=version+1 WHERE assessment_id=?');
            $q->execute([$data['time'],$data['duration'],$data['venue'],$data['instructions'],$assessmentId]);
        }else{
            $q=$pdo->prepare("INSERT INTO course_assessment_plans(assessment_id,starts_at,duration_minutes,venue,instructions,status) VALUES(?,?,?,?,?,'draft')");
            $q->execute([$assessmentId,$data['time'],$data['duration'],$data['venue'],$data['instructions']]);
        }
        course_grade_audit($pdo,$assignmentId,null,$assessmentId,'assessment_update',null,null,'ویرایش اطلاعات آزمون توسط مدیر',(int)$actor['id']);
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}

function assessment_admin_publish(PDO $pdo,array $actor,int $assessmentId,int $expectedVersion,string $target): void {
    assessment_admin_guard($actor);
    if(!in_array($target,['draft','published','cancelled'],true) || $expectedVersion<1 || $assessmentId<1)throw new RuntimeException('درخواست انتشار معتبر نیست.');
    $pdo->beginTransaction();
    try {
        $q=$pdo->prepare('SELECT * FROM course_assessments WHERE id=? FOR UPDATE');$q->execute([$assessmentId]);$a=$q->fetch();
        if(!$a)throw new RuntimeException('آزمون یافت نشد.');
        assessment_admin_lock_assignment($pdo,(int)$a['assignment_id']);
        $q=$pdo->prepare('SELECT version,status FROM course_assessment_plans WHERE assessment_id=? FOR UPDATE');$q->execute([$assessmentId]);$p=$q->fetch();
        if(!$p || (int)$p['version']!==$expectedVersion)throw new RuntimeException('وضعیت آزمون تغییر کرده است؛ صفحه را تازه‌سازی کنید.');
        if($p['status']===$target)throw new RuntimeException('آزمون از قبل در همین وضعیت قرار دارد.');
        if($p['status']==='cancelled' && $target==='published')throw new RuntimeException('آزمون لغوشده را مستقیماً منتشر نکنید؛ ابتدا به پیش‌نویس بازگردانید.');
        if($target!=='published'){
            $q=$pdo->prepare('SELECT COUNT(*) FROM course_marks WHERE assessment_id=?');$q->execute([$assessmentId]);
            $marks=(int)$q->fetchColumn();
            $q=$pdo->prepare("SELECT COUNT(*) FROM course_grade_audit WHERE assessment_id=? AND action IN ('mark_set','mark_clear')");
            $q->execute([$assessmentId]);
            if($marks>0 || (int)$q->fetchColumn()>0)throw new RuntimeException('آزمون دارای سابقه ثبت نمره را نمی‌توان از انتشار خارج یا لغو کرد.');
        }
        $q=$pdo->prepare("UPDATE course_assessment_plans SET status=?,published_at=CASE WHEN ?='published' THEN COALESCE(published_at,NOW()) ELSE published_at END,version=version+1 WHERE assessment_id=?");
        $q->execute([$target,$target,$assessmentId]);
        course_grade_audit($pdo,(int)$a['assignment_id'],null,$assessmentId,'assessment_update',null,null,'تغییر وضعیت برنامه: '.$target,(int)$actor['id']);
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
