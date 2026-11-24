<?php
/** آزمون‌های رگرسیون مستقل از دیتابیس برای گزارش مشارکت فعال‌سازی کلاس‌ها */
declare(strict_types=1);
require __DIR__.'/../includes/registration_participation.php';
function check_participation(bool $ok,string $message): void {
    if(!$ok) throw new RuntimeException($message);
}
$checks=0;
function test_participation(bool $ok,string $message): void { global $checks;check_participation($ok,$message);$checks++; }
test_participation(participation_filter_id('12')===12,'valid filter');
test_participation(participation_filter_id('0')===0,'zero filter');
test_participation(participation_filter_id('1 OR 1=1')===0,'injection filter');
test_participation(participation_filter_id(['1'])===0,'array filter');
[$sql,$params]=participation_class_query(1,2,'گروه A');
test_participation($params===[1,2,'گروه A'],'bound filters');
test_participation(substr_count($sql,'?')===3,'placeholder count');
test_participation(str_contains($sql,'ay.is_current=1'),'current year enforced');
test_participation(str_contains($sql,'c.active=1'),'active class enforced');
test_participation(str_contains($sql,'s.active=1'),'active student enforced');
test_participation(str_contains($sql,"u.role='student' AND u.active=1"),'active student accounts only');
test_participation(str_contains($sql,"sa.provisioning_source='self_registration'"),'self registration separate');
test_participation(!str_contains($sql,'student_registration_requests'),'pending not counted');
test_participation(participation_percent(0,0)===null,'empty class is not 0 percent');
test_participation(participation_percent(2,3)===66.7,'rounded percentage');
test_participation(participation_percent(0,2)===0.0,'zero percent');
$rows=[
 ['class_id'=>1,'class_name'=>'A','grade_order'=>10,'major_title'=>'فنی','total_students'=>10,'active_panels'=>0,'self_activated'=>0],
 ['class_id'=>2,'class_name'=>'B','grade_order'=>10,'major_title'=>'فنی','total_students'=>3,'active_panels'=>3,'self_activated'=>2],
 ['class_id'=>3,'class_name'=>'C','grade_order'=>11,'major_title'=>'فنی','total_students'=>0,'active_panels'=>0,'self_activated'=>0],
 ['class_id'=>4,'class_name'=>'D','grade_order'=>11,'major_title'=>'فنی','total_students'=>3,'active_panels'=>2,'self_activated'=>1],
];
$out=participation_prepare_rows($rows);
test_participation(array_column($out,'class_id')===[2,4,1,3],'descending rank + empty last');
test_participation($out[1]['waiting_students']===1,'waiting count');
test_participation($out[2]['participation_percent']===0.0,'zero active');
$sum=participation_summary($out);
test_participation($sum['students']===16 && $sum['active']===5 && $sum['self_activated']===3,'summary numerator denominator');
test_participation($sum['percent']===31.3,'weighted mean (not average of class percents)');
test_participation($sum['empty_classes']===1 && $sum['full_classes']===1 && $sum['zero_classes']===1,'special classes');
test_participation(participation_csv_text('=1+1')==="'=1+1",'excel formula injection');
test_participation(participation_csv_text('  @foo')==="'  @foo",'whitespace formula injection');
test_participation(participation_csv_text('دهم شبکه A')==='دهم شبکه A','safe Farsi');
echo "SUCCESS: {$checks} participation unit assertions\n";
