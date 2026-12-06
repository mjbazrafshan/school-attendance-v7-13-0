<?php
/**
 * صفحه خروجی انتخابی /admin/data_export.php
 * وابستگی: includes/data_transfer.php که از INFORMATION_SCHEMA نام جدول و ستون را می‌گیرد.
 * حفاظت: فقط مدیر اصلی؛ CSV بدون فیلدهای رمز و OTP؛ ورودی جدول/ستون whitelist است.
 * خروجی: ZIP متشکل از CSV های UTF-8 با BOM و راهنمای فارسی؛ برای Restore مناسب نیست.
 */
require_once __DIR__.'/../includes/csv_export.php';
export_request_begin();
require __DIR__.'/../includes/app.php';
$actor=require_real_admin();
// دانلود داده‌های حساس فقط از طریق HTTPS مجاز است.
if(PHP_SAPI!=='cli' && (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS']==='off')) {
    http_response_code(403);
    exit('خروجی و بازیابی اطلاعات فقط از طریق اتصال امن HTTPS مجاز است.');
}
require_once __DIR__.'/../includes/data_transfer.php';
require_once __DIR__.'/../includes/export_temp_files.php';

final class ExportSelectionException extends RuntimeException {}

$pageTitle='مرکز خروجی انتخابی اطلاعات';
$error='';
$post=is_post();
if ($post) verify_csrf();
try {
    $allTables=transfer_tables($pdo);
    $grouped=[];$tableColumns=[];$columnTypes=[];
    foreach($allTables as $table) {
        $columnTypes[$table]=transfer_report_column_types($pdo,$table);
        $tableColumns[$table]=array_values(array_filter(array_keys($columnTypes[$table]),'transfer_report_column_allowed'));
        [$section,$title]=transfer_section($table);
        $grouped[$section][]=[$table,$title];
    }
    $years=$pdo->query('SELECT id,name FROM academic_years ORDER BY id DESC')->fetchAll();
    $classes=$pdo->query('SELECT c.id,c.name,g.name AS grade_name,m.title AS major_title FROM school_classes c JOIN grades g ON g.id=c.grade_id JOIN majors m ON m.id=c.major_id ORDER BY c.id DESC')->fetchAll();
    if ($post) {
        $chosen=$_POST['tables']??[];
        if(!is_array($chosen) || !$chosen || count($chosen)>count($allTables))throw new ExportSelectionException('حداقل یک بخش برای خروجی انتخاب کن.');
        foreach($chosen as $table)if(!is_string($table) || !in_array($table,$allTables,true))throw new ExportSelectionException('بخش انتخابی مجاز نیست.');
        $chosen=array_values(array_unique($chosen));
        $selectedColumns=$_POST['columns']??[];
        $selectedIds=$_POST['record_ids']??[];
        if(!is_array($selectedColumns) || !is_array($selectedIds))throw new ExportSelectionException('فیلدها یا شناسه‌های انتخابی معتبر نیستند.');
        $yearId=(int)($_POST['academic_year_id']??0);
        $classId=(int)($_POST['class_id']??0);
        if($yearId>0 && !in_array($yearId,array_map('intval',array_column($years,'id')),true))throw new ExportSelectionException('سال انتخابی وجود ندارد.');
        if($classId>0 && !in_array($classId,array_map('intval',array_column($classes,'id')),true))throw new ExportSelectionException('کلاس انتخابی وجود ندارد.');
        // تاریخ میلادی مطابق input type=date است؛ سامانه تاریخ را تنها برای ستون‌های date واقعی فیلتر می‌کند.
        $dateFrom=post_string('date_from',10);$dateTo=post_string('date_to',10);
        if(($dateFrom!==''&&!valid_date($dateFrom)) || ($dateTo!==''&&!valid_date($dateTo)) || ($dateFrom!==''&&$dateTo!==''&&$dateFrom>$dateTo))throw new ExportSelectionException('بازه تاریخ معتبر نیست.');
        $files=[];$totalRows=0;
        $temporary=null;
        $previous=ignore_user_abort(true);
        try {
            $temporary=new ExportTempFiles(sys_get_temp_dir(),[dirname(__DIR__),$_SERVER['DOCUMENT_ROOT']??'']);
            foreach($chosen as $table) {
                $requested=$selectedColumns[$table]??null;
                if(!is_array($requested) || !$requested)throw new ExportSelectionException('حداقل یک ستون برای بخش '.$table.' انتخاب کن.');
                foreach($requested as $c)if(!is_string($c) || !in_array($c,$tableColumns[$table],true))throw new ExportSelectionException('ستون مجاز نیست: '.$table);
                $cols=array_values(array_unique($requested));
                $types=$columnTypes[$table];
                $actualColumns=array_keys($types);
                [$scope,$params]=transfer_scope_sql($table,$actualColumns,$yearId,$classId);
                $whereExtra=[];
                $dateColumns=array_values(array_intersect(['session_date','attendance_date','incident_date','event_date','record_date','date','created_at','occurred_at','happened_at'], $actualColumns));
                if($dateColumns && ($dateFrom!=='' || $dateTo!=='')) {
                    $field='t.'.transfer_identifier($dateColumns[0]);
                    if($dateFrom!==''){$whereExtra[]='DATE('.$field.') >= ?';$params[]=$dateFrom;}
                    if($dateTo!==''){$whereExtra[]='DATE('.$field.') <= ?';$params[]=$dateTo;}
                }
                // فیلتر انتخاب رکوردهای دقیق (برای هر جدول مستقل، حداکثر صد شناسه).
                $idEntry=$selectedIds[$table]??'';
                if(!is_string($idEntry) || strlen($idEntry)>800)throw new ExportSelectionException('فهرست شناسه‌ها نامعتبر است.');
                $idEntry=trim(str_replace('،',',',normalize_digits($idEntry)));
                if($idEntry!=='' && in_array('id',$actualColumns,true)) {
                    $ids=array_values(array_unique(array_filter(array_map('trim',explode(',',$idEntry)),static fn($x)=>$x!=='')));
                    if(!$ids || count($ids)>100)throw new ExportSelectionException('در هر بخش حداکثر ۱۰۰ شناسه مجاز است.');
                    foreach($ids as $recordId)if(!ctype_digit($recordId) || (int)$recordId<1)throw new ExportSelectionException('شناسه عددی نامعتبر است: '.$table);
                    $whereExtra[]='t.id IN ('.implode(',',array_fill(0,count($ids),'?')).')';
                    foreach($ids as $recordId)$params[]=(int)$recordId;
                }elseif($idEntry!=='' && !in_array('id',$actualColumns,true))throw new ExportSelectionException('این جدول شناسه id ندارد: '.$table);
                if($whereExtra)$scope.=(str_contains($scope,' WHERE ')?' AND ':' WHERE ').implode(' AND ',$whereExtra);
                $select=implode(',',array_map(static fn($c)=>'t.'.transfer_identifier($c),$cols));
                $q=$pdo->prepare('SELECT '.$select.' FROM '.transfer_identifier($table).' t '.$scope);
                $q->execute($params);
                $temp=$temporary->create();
                $files[$table.'.csv']=$temp;
                $out=@fopen($temp,'wb');
                if ($out===false) throw new RuntimeException('Cannot open export CSV');
                try {
                    $rows=(static function () use ($cols,$types,$q,$out,&$totalRows): Generator {
                        yield $cols;
                        while ($row=$q->fetch(PDO::FETCH_NUM)) {
                            foreach ($cols as $index=>$column) {
                                $row[$index]=transfer_csv_cell($row[$index],$types[$column]);
                            }
                            yield $row;
                            $totalRows++;
                            $size=ftell($out);
                            if ($size===false) throw new RuntimeException('Cannot measure export CSV');
                            if ($totalRows>150000 || $size>12*1024*1024) {
                                throw new ExportSelectionException('حجم خروجی مرورگری بیش از حد مجاز است؛ بخش‌ها را جداگانه خروجی بگیر.');
                            }
                        }
                    })();
                    csv_export_write($out,$rows);
                    if (!@fflush($out)) throw new RuntimeException('Cannot flush export CSV');
                } finally {
                    fclose($out);
                }
            }
            $readme="خروجی انتخابی سامانه ـ نسخه ".APP_VERSION."\n".
                "تاریخ: ".date('Y-m-d H:i:s')."\n".
                "این فایل‌ها صرفاً CSV قابل بازشدن در Excel هستند و برای بازیابی دیتابیس قابل استفاده نیستند.\n".
                "موارد محرمانه مانند رمز عبور، OTP و توکن از CSV حذف شده‌اند.\n".
                "در صورت انتخاب فیلتر کلاس/سال، فیلتر فقط بر جدول‌هایی که رابطه مشخص دارند اعمال شده است.\n".
                "فیلدهای جدول با نام اصلی دیتابیس آمده‌اند تا ارتباط بین فایل‌ها از طریق شناسه‌ها حفظ شود.\n".
                "برای حفظ صفرهای ابتدایی، فایل UTF-8 را با جداکنندهٔ کاما وارد کنید و نوع ستون‌های شناسه را Text (متن) بگذارید.\n".
                "برای بازیابی مقدار اصلی از CSV خام، از هر سلول متنی که با آپاستروف آغاز می‌شود دقیقاً یک آپاستروف نخست حذف کنید.\n";
            $rtemp=$temporary->create();
            if (@file_put_contents($rtemp,$readme)!==strlen($readme)) {
                throw new RuntimeException('Cannot write export readme');
            }
            $files['README_FA.txt']=$rtemp;
            $archive=$temporary->create();
            transfer_zip_store($files,$archive);
            $hash=@hash_file('sha256',$archive);
            $length=@filesize($archive);
            if ($hash===false || $length===false) throw new RuntimeException('Cannot inspect ZIP export');
            transfer_log($pdo,'export',(string)$actor['username'],$hash,count($chosen),$totalRows,'Selected CSV export');
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="school-export-'.date('Ymd-His').'.zip"');
            header('Content-Length: '.$length);
            header('Cache-Control: no-store, private');
            export_stream_zip($archive,$length);
        } finally {
            $temporary?->cleanup();
            ignore_user_abort((bool)$previous);
        }
        exit;
    }
} catch (ExportSelectionException $e) {
    $error=$e->getMessage();
} catch (Throwable $e) {
    export_failure_response();
    exit;
}
require __DIR__.'/../includes/header.php';
?>
<section class="card"><h2>خروجی انتخابی و قابل بازشدن در Excel</h2>
<p class="help-text">می‌توانی بخش‌ها و حتی ستون‌های دلخواه را انتخاب کنی. هر بخش در یک فایل CSV مجزا داخل ZIP قرار می‌گیرد. <strong>این خروجی برای گزارش است، نه بازیابی دیتابیس.</strong> برای بکاپ قابل بازیابی از «پشتیبان‌گیری و بازیابی» استفاده کن.</p>
<?php if($error):?><div class="alert alert-error" role="alert"><?=e($error)?></div><?php endif;?>
<form method="post"><?=csrf_field()?>
<div class="form-grid">
 <div class="field"><label>فیلتر اختیاری سال تحصیلی</label><select name="academic_year_id"><option value="0">همه سال‌ها</option><?php foreach($years as $y):?><option value="<?=(int)$y['id']?>"><?=e($y['name'])?></option><?php endforeach;?></select></div>
 <div class="field"><label>فیلتر اختیاری کلاس</label><select name="class_id"><option value="0">همه کلاس‌ها</option><?php foreach($classes as $c):?><option value="<?=(int)$c['id']?>"><?=e(school_class_label($c))?></option><?php endforeach;?></select></div>
 <div class="field"><label>از تاریخ میلادی (اختیاری)</label><input type="date" name="date_from"></div>
 <div class="field"><label>تا تاریخ میلادی (اختیاری)</label><input type="date" name="date_to"></div>
</div>
<p class="help-text">فیلترها فقط بر جدول‌هایی اعمال می‌شوند که ستون تاریخ یا ارتباط قطعی با کلاس/سال دارند. جدول‌های عمومی مثل کاربران در صورت انتخاب، کامل خروجی می‌شوند.</p>
<div style="display:flex;gap:10px;flex-wrap:wrap;margin:14px 0"><button type="button" class="btn secondary" onclick="document.querySelectorAll('.export-table-check').forEach(x=>x.checked=true)">انتخاب همه بخش‌ها</button><button type="button" class="btn secondary" onclick="document.querySelectorAll('.export-table-check').forEach(x=>x.checked=false)">لغو انتخاب همه</button></div>
<?php foreach($grouped as $group=>$entries):?>
<details class="card" style="padding:12px;margin:10px 0" <?=in_array($group,['دانش‌آموزان','کاربران و پرسنل'],true)?'open':''?>>
<summary style="font-weight:700;cursor:pointer"><?=e($group)?> · <?=e(persian_digits((string)count($entries)))?> بخش</summary>
<div class="export-table-grid">
<?php foreach($entries as [$table,$label]):?>
<div class="export-table-card"><label style="font-weight:600;display:flex;gap:7px;align-items:center"><input class="export-table-check" type="checkbox" name="tables[]" value="<?=e($table)?>"> <?=e($label)?> <small style="direction:ltr" dir="ltr">(<?=e($table)?>)</small></label>
<details style="margin:7px 0"><summary style="cursor:pointer;font-size:12px">انتخاب ستون‌ها</summary>
<div class="export-column-grid"><?php foreach($tableColumns[$table] as $col):?><label style="font-size:12px;display:flex;gap:5px;align-items:center"><input type="checkbox" name="columns[<?=e($table)?>][]" value="<?=e($col)?>" checked> <?=e($col)?></label><?php endforeach;?></div>
</details>
<label style="font-size:12px;display:block;margin-top:8px">شناسه رکوردهای همین بخش (اختیاری؛ با کاما جدا کن)</label>
<input name="record_ids[<?=e($table)?>]" maxlength="800" placeholder="مثال: 12,15,20" inputmode="numeric" style="font-size:12px" dir="ltr">
</div>
<?php endforeach;?></div></details>
<?php endforeach;?>
<div class="alert alert-warning">خروجی شامل اطلاعات شخصی دانش‌آموزان و کارکنان است. فایل دانلودشده را فقط در محل امن نگهداری کن. برای استفاده بهتر در Excel، CSV با کدگذاری UTF-8 تولید می‌شود.</div>
<button class="btn" type="submit">دریافت ZIP خروجی بخش‌های انتخاب‌شده</button>
</form></section>
<section class="card"><h2>نیاز به بازیابی داری؟</h2><p>برای پشتیبان کامل رمزگذاری‌شده و بازیابی به صفحه زیر برو.</p><a class="btn secondary" href="<?=e(url('admin/data_backup.php'))?>">پشتیبان‌گیری و بازیابی اطلاعات</a></section>
<?php require __DIR__.'/../includes/footer.php'; ?>
