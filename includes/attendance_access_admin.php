<?php
declare(strict_types=1);

require_once __DIR__.'/attendance_history_access.php';

const HISTORY_ACTIONS=['add'=>'افزودن مجوز','extend'=>'تمدید','revoke'=>'لغو انتخابی','close'=>'بستن کامل'];
const HISTORY_FILTERS=['classes'=>'کلاس‌ها','subjects'=>'درس‌ها','teachers'=>'دبیران'];

function history_choices(PDO $db,int $year): array
{
    $q=$db->prepare('SELECT c.id,c.name class_name,g.name grade_name,m.title major_title
        FROM school_classes c JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id
        WHERE c.academic_year_id=? ORDER BY g.sort_order,m.title,c.name,c.id');
    $q->execute([$year]);
    $choices=['classes'=>[],'subjects'=>[],'teachers'=>[]];
    foreach ($q as $row) $choices['classes'][$row['id']]=school_class_label($row);
    $q=$db->prepare("SELECT z.id,r.class_id,z.subject_id,z.subject_label,u.id teacher,
            CONCAT(u.first_name,' ',u.last_name) teacher_name,r.valid_from,r.valid_until,z.weekday,z.shift,z.period_no
        FROM attendance_timetable_ranges r JOIN attendance_timetable_slots z ON z.range_id=r.id
        JOIN users u ON u.id IN (z.teacher_id,z.co_teacher_id)
        WHERE r.academic_year_id=? ORDER BY z.id,u.id");
    $q->execute([$year]);
    $pairs=[];
    foreach ($q as $row) {
        $choices['subjects'][$row['subject_id']]=$row['subject_label'];
        $choices['teachers'][$row['teacher']]=$row['teacher_name'];
        $pairs[$row['id'].':'.$row['teacher']]=$row;
    }
    foreach (['subjects','teachers'] as $field) asort($choices[$field]);
    return [$choices,$pairs];
}

function history_selection(array $values,array $choices): array
{
    $selection=[];
    foreach (HISTORY_FILTERS as $field=>$label) {
        $ids=$values[$field]??null;
        if (!is_array($ids) || !$ids || !array_is_list($ids)) throw new AttendanceHistoryError("از بخش $label حداقل یک مورد انتخاب کنید.");
        foreach ($ids as $id) {
            if (!is_string($id) || !isset($choices[$field][$id])) throw new AttendanceHistoryError('انتخاب‌ها تغییر کرده‌اند. صفحه را تازه کنید.');
            $selection[$field][(int)$id]=$choices[$field][$id];
        }
    }
    return $selection;
}

function history_pair_label(array $row,array $classes): string
{
    return $classes[$row['class_id']].' · '.$row['subject_label'].' · '.$row['teacher_name'].' · '.
        school_slot_label((int)$row['weekday'],$row['shift'],(int)$row['period_no']);
}

function history_decision_reason(string $action): string
{
    return HISTORY_ACTIONS[$action].' برای ثبت و اصلاح حضور گذشته';
}

function history_preview_admin(PDO $db,int $actor,array $year,array $choices,array $pairs,array $values): array
{
    $action=$values['operation']??'';
    $start=attendance_history_date($values['from']??null);
    $last=attendance_history_date($values['last']??null);
    $end=attendance_history_year_end($year['starts_on']);
    if (!is_string($action) || !isset(HISTORY_ACTIONS[$action]) || ($values['year']??null)!==(string)$year['id']) {
        throw new AttendanceHistoryError('سال یا نوع عملیات تغییر کرده است. صفحه را تازه کنید.');
    }
    if (!$start || !$last || $start<$year['starts_on'] || $last>=$end || $last>=date('Y-m-d') || $last<$start) {
        throw new AttendanceHistoryError('تاریخ‌ها را از آغاز سال تحصیلی تا دیروز و به ترتیب انتخاب کنید.');
    }
    $until=(new DateTimeImmutable($last))->modify('+1 day')->format('Y-m-d');
    $selected=history_selection($values,$choices);
    $input=['action'=>$action,'from'=>$start,'until'=>$until,'reason'=>history_decision_reason($action),
        'evidence_ref'=>'برنامه و فهرست تأییدشدهٔ مدرسه · '.jalali_date_display($start).' تا '.jalali_date_display($last)];
    foreach ($selected as $field=>$items) {
        $input[$field]=count($items)===count($choices[$field])?'*':array_keys($items);
    }
    if ($action==='close' && ($input['teachers']!=='*' || $input['subjects']!=='*')) {
        throw new AttendanceHistoryError('برای بستن دسترسی کلاس، همهٔ درس‌ها و دبیران را انتخاب کنید.');
    }
    $deadline='';
    if (in_array($action,['add','extend'],true)) {
        $limit=match($values['duration']??'') {
            'open'=>null,
            'year'=>(new DateTimeImmutable($end))->modify('-1 day')->format('Y-m-d'),
            'date'=>attendance_history_date($values['deadline']??null) ?: throw new AttendanceHistoryError('تاریخ مهلت را انتخاب کنید.'),
            default=>throw new AttendanceHistoryError('مهلت ثبت را انتخاب کنید.')
        };
        if ($limit!==null && ($limit<date('Y-m-d') || $limit>=$end)) {
            throw new AttendanceHistoryError('مهلت را از امروز تا پایان سال تحصیلی انتخاب کنید.');
        }
        $input['expires_at_utc']=$limit===null?null:(new DateTimeImmutable($limit,new DateTimeZone('Asia/Tehran')))
            ->modify('+1 day')->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
        $deadline=$limit===null?'تا زمان لغو':'تا پایان '.jalali_date_display($limit);
    }
    if ($action==='add') $input['regrant']=($values['regrant']??'')==='yes';

    $plan=AttendanceHistoryAccess::preview($db,$actor,$input);
    $preview=$plan->preview;
    if ($preview['year']!==(int)$year['id']) throw new AttendanceHistoryError('سال جاری تغییر کرد. دوباره بررسی کنید.');
    $counts=['جدید'=>0,'محفوظ'=>$preview['preserved'],'غیرقابل اجرا'=>0,'تمدید'=>0,'لغو'=>0,'اعطای مجدد'=>0];
    $warnings=$changes=[];
    // A real occurrence covers its three selected identities. Never expand a Cartesian product.
    // Cancellations and integrity holds have their own reasons in the service preview.
    $missing=$selected;
    foreach ($pairs as $row) {
        if (!isset($selected['classes'][$row['class_id']],$selected['subjects'][$row['subject_id']],$selected['teachers'][$row['teacher']])) continue;
        $first=max($start,$row['valid_from']);
        $offset=((int)$row['weekday']-attendance_history_day($first)+7)%7;
        if ((new DateTimeImmutable($first))->modify("+$offset days")->format('Y-m-d')<min($until,$row['valid_until'])) {
            unset($missing['classes'][$row['class_id']],$missing['subjects'][$row['subject_id']],$missing['teachers'][$row['teacher']]);
        }
    }
    // Full close has no subject or teacher selectors. Their lists are transport defaults only.
    if ($action==='close') unset($missing['subjects'],$missing['teachers']);
    $labels=['classes'=>'کلاس','subjects'=>'درس','teachers'=>'دبیر'];
    foreach ($missing as $field=>$items) {
        foreach ($items as $name) {
            $warnings[]=$labels[$field].' «'.$name.'» — در این بازه با انتخاب‌های فعلی زنگ تأییدشده‌ای ندارد.';
        }
    }
    $errors=['roster_unavailable'=>'فهرست کلاس ناقص یا خالی است','roster_mismatch'=>'فهرست با جلسهٔ ثبت‌شده نمی‌خواند',
        'inactive'=>'حساب دبیر فعال نیست یا نقش دبیر ندارد','cancelled'=>'این زنگ لغو شده است','day_restricted'=>'روز برگزاری مجاز نیست',
        'assignment_conflict'=>'تخصیص درس نیاز به بررسی دارد','session_conflict'=>'جلسهٔ متعارض دارد','ambiguous_slot'=>'برنامهٔ تکراری دارد',
        'expired'=>'مجوز منقضی شده است','previously_removed'=>'مجوز معتبر ندارد؛ برای صدور دوباره، گزینهٔ اعطای مجدد را بررسی کنید','epoch_changed'=>'مجوز قبلی حساب معتبر نیست',
        'not_granted'=>'مجوزی برای این انتخاب وجود ندارد'];
    foreach ($preview['issues'] as $issue) foreach ($issue['blocked'] as $key=>$code) {
        ++$counts['غیرقابل اجرا'];
        $warnings[]=jalali_date_display($issue['day']).' · '.history_pair_label($pairs[$key],$choices['classes']).' — '.($errors[$code]??'نیاز به بررسی دارد');
    }
    foreach ($preview['segments'] as $segment) {
        foreach (['added'=>'جدید','removed'=>'لغو','extended'=>'تمدید'] as $kind=>$label) {
            foreach ($segment[$kind] as [$slot,$teacher]) {
                $key="$slot:$teacher";
                $type=in_array($key,$segment['reissued'],true)?'اعطای مجدد':$label;
                ++$counts[$type];
                $changes[]=$type.' · '.jalali_date_display($segment['from']).' · '.history_pair_label($pairs[$key],$choices['classes']);
            }
        }
    }
    return compact('plan','action','start','last','deadline','selected','counts','warnings','changes');
}

/** Display only. Never use an older grant to authorize entry.
 * Compare the last grant with the FIRST covering replacement that omitted it.
 * A later expiry cannot erase an earlier withdrawal, nor can a later close
 * turn an already elapsed deadline into a revocation.
 */
function history_omission_status(PDO $db,array $decision): array
{
    $q=$db->prepare('SELECT g.expires_at_utc,g.access_epoch,u.history_access_epoch,
            replacement.created_at_utc,replacement.mode,replacement.origin,replacement.reason
        FROM attendance_history_access_grants g
        JOIN users u ON u.id=g.teacher_id
        JOIN attendance_history_access_policies prior ON prior.id=g.policy_id
        JOIN attendance_history_access_policies replacement
          ON replacement.class_id=prior.class_id AND replacement.academic_year_id=prior.academic_year_id
         AND replacement.id>prior.id AND replacement.id<=?
         AND replacement.valid_from<=? AND replacement.valid_until>?
        WHERE prior.academic_year_id=? AND prior.class_id=? AND prior.valid_from<=? AND prior.valid_until>?
          AND g.slot_id=? AND g.teacher_id=?
        ORDER BY prior.id DESC,replacement.id ASC LIMIT 1');
    $day=$decision['lesson_date'];
    $q->execute([$decision['history_policy_id'],$day,$day,$decision['academic_year_id'],$decision['class_id'],
        $day,$day,$decision['history_slot_id'],$decision['teacher_id']]);
    $row=$q->fetch(PDO::FETCH_ASSOC);
    if ($row && $row['expires_at_utc']!==null && $row['expires_at_utc']<=$row['created_at_utc']) {
        return ['منقضی',$row['expires_at_utc']];
    }
    // There is no separate per-grant revocation event. Do not infer one from absence alone.
    if ($row && $row['origin']==='operator' && $row['access_epoch']===$row['history_access_epoch']
        && ($row['mode']==='closed' || $row['reason']===history_decision_reason('revoke'))) {
        return ['لغوشده',null];
    }
    return ['فاقد مجوز معتبر',null];
}

function history_deadline_label(string $state,?string $expiry): ?string
{
    if ($state!=='فعال' && $state!=='منقضی') return null;
    if ($expiry===null) return $state==='فعال'?'تا زمان لغو':null;
    $local=(new DateTimeImmutable($expiry,new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Tehran'));
    // UI dates expire at exclusive local midnight. Other grants can expire during the day.
    if ($local->format('H:i:s.u')==='00:00:00.000000') {
        return 'آخرین روز مجاز '.jalali_date_display($local->modify('-1 day')->format('Y-m-d'));
    }
    $prefix=$state==='فعال'?'مهلت ثبت تا ':'پایان مهلت در ';
    return $prefix.jalali_date_display($local->format('Y-m-d')).' ساعت '.persian_digits($local->format('H:i:s'));
}

/** One row per historical right and lesson date. The decision service resolves its current state. */
function history_status_page(PDO $db,int $year,int $offset,?int $class,?string $from,?string $last): array
{
    $params=[$year];
    $where='';
    foreach (['p.class_id=?'=>$class,'p.valid_from>=?'=>$from,'p.valid_from<=?'=>$last] as $clause=>$value) {
        if ($value===null) continue;
        $where.=' AND '.$clause;
        $params[]=$value;
    }
    $q=$db->prepare('SELECT DISTINCT p.valid_from,g.slot_id,g.teacher_id FROM attendance_history_access_policies p
        JOIN attendance_history_access_grants g ON g.policy_id=p.id WHERE p.academic_year_id=?'.$where.'
        ORDER BY p.valid_from DESC,g.slot_id,g.teacher_id LIMIT 21 OFFSET '.$offset);
    $q->execute($params);
    $rows=$q->fetchAll();
    foreach ($rows as &$row) {
        $d=AttendanceHistoryAccess::decision($db,(int)$row['teacher_id'],(int)$row['slot_id'],$row['valid_from']);
        [$row['state'],$expiry]=match($d['code']) {
            'allowed'=>['فعال',$d['expires_at_utc']],
            'expired'=>['منقضی',$d['expires_at_utc']],
            'closed','not_granted'=>history_omission_status($db,$d),
            'epoch_changed','no_policy','ineligible'=>['فاقد مجوز معتبر',null],
            'cancelled'=>['زنگ لغوشده',null],
            default=>['غیرقابل ثبت',null]
        };
        $row['limit']=history_deadline_label($row['state'],$expiry);
    }
    return $rows;
}

function history_decisions_page(PDO $db,int $year,int $offset): array
{
    $q=$db->prepare("SELECT p.request_id,p.reason,p.evidence_ref,p.origin,MIN(p.created_at_utc) created,
        MIN(p.valid_from) first_day,MAX(p.valid_until) until_day,COUNT(DISTINCT p.class_id) classes,
        CONCAT(u.first_name,' ',u.last_name) actor
        FROM attendance_history_access_policies p LEFT JOIN users u ON u.id=p.actor_id
        WHERE p.academic_year_id=? GROUP BY p.request_id,p.reason,p.evidence_ref,p.origin,u.first_name,u.last_name
        ORDER BY created DESC,p.request_id LIMIT 21 OFFSET ".$offset);
    $q->execute([$year]);
    return $q->fetchAll();
}
