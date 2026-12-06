<?php
/**
 * مرکز خروجی و بازیابی ـ توابع سروری نسخه ۷.۱۰.۰.
 *
 * اتصال: admin/data_export.php و admin/data_backup.php این فایل را پس از app.php بارگذاری می‌کنند.
 * پایگاه داده: با INFORMATION_SCHEMA فهرست تمام جدول‌های واقعی سامانه را کشف می‌کند؛
 * بنابراین جدول‌های ساخته‌شده در ارتقاهای بعدی نیز در خروجی/بکاپ گنجانده می‌شوند.
 * دسترسی: صفحه‌های فراخوان باید require_real_admin() و برای POST، verify_csrf() اجرا کنند.
 * محدودیت امنیتی: خروجی CSV، فایل بازیابی نیست و هرگز رمز/OTP/توکن را خروجی نمی‌دهد.
 * در مقابل، بکاپ کامل رمزگذاری‌شده همه ستون‌ها را برای بازگردانی دقیق نگه می‌دارد.
 */

declare(strict_types=1);

require_once __DIR__ . '/csv_export.php';

const TRANSFER_FORMAT = 'forsat-school-database-v1';
const TRANSFER_MAGIC = "FORSATBK1"; // ۹ بایت شناسایی قالب؛ شامل هیچ کلید مخفی نیست.
const TRANSFER_MAX_PLAIN_BYTES = 20 * 1024 * 1024; // محدودیت مناسب هاست اشتراکی
const TRANSFER_MAX_UPLOAD_BYTES = 24 * 1024 * 1024;

/** شناسه معتبر جدول یا ستون: فقط نام‌های کشف‌شده از خود دیتابیس مجاز هستند. */
function transfer_identifier(string $value): string
{
    if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $value)) {
        throw new RuntimeException('شناسه ستون یا جدول معتبر نیست.');
    }
    return '`' . $value . '`';
}

/** فهرست همه جدول‌های واقعی ـ نه view یا جداول دیتابیس سیستمی. */
function transfer_tables(PDO $pdo): array
{
    $stmt=$pdo->prepare("SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' ORDER BY TABLE_NAME");
    $stmt->execute();
    $tables=array_map('strval',$stmt->fetchAll(PDO::FETCH_COLUMN));
    sort($tables,SORT_STRING); // مرتب‌سازی باینری برای برابری با نام‌های داخل JSON در هر Collation
    return $tables;
}

/** ستون‌های جدول با ترتیب ذخیره‌شده در MySQL؛ نام جدول فقط از whitelist می‌آید. */
function transfer_columns(PDO $pdo,string $table): array
{
    if (!in_array($table,transfer_tables($pdo),true)) throw new RuntimeException('جدول انتخابی وجود ندارد.');
    $stmt=$pdo->prepare('SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION');
    $stmt->execute([$table]);
    return array_map('strval',$stmt->fetchAll(PDO::FETCH_COLUMN));
}

/** تشخیص عنوان و دسته از نام جدول؛ جداول ناشناخته در «سایر» نمایش داده می‌شوند. */
function transfer_section(string $table): array
{
    $named=[
        'users'=>['کاربران و پرسنل','حساب‌های کاربران'],
        'personnel_profiles'=>['کاربران و پرسنل','اطلاعات پرسنلی'],
        'personnel_positions'=>['کاربران و پرسنل','سمت‌ها'],
        'personnel_workdays'=>['کاربران و پرسنل','روزهای کاری'],
        'students'=>['دانش‌آموزان','دانش‌آموزان'],
        'student_accounts'=>['دانش‌آموزان','حساب‌های دانش‌آموزان'],
        'student_contact_profiles'=>['دانش‌آموزان','اطلاعات تماس'],
        'school_classes'=>['ساختار آموزشی','کلاس‌ها'],
        'grades'=>['ساختار آموزشی','پایه‌ها'],
        'majors'=>['ساختار آموزشی','رشته‌ها'],
        'academic_years'=>['ساختار آموزشی','سال‌های تحصیلی'],
        'subjects'=>['ساختار آموزشی','درس‌ها'],
        'teaching_assignments'=>['برنامه و تدریس','تخصیص‌های درسی'],
        'teaching_schedule'=>['برنامه و تدریس','برنامه هفتگی'],
        'attendance_sessions'=>['حضور و غیاب','جلسات حضور'],
        'attendance_records'=>['حضور و غیاب','حضور دانش‌آموزان'],
        'personnel_attendance'=>['حضور و غیاب','حضور پرسنل'],
        'course_assessments'=>['نمرات و انضباط','ارزشیابی‌ها'],
        'course_marks'=>['نمرات و انضباط','نمرات آزمون‌ها'],
        'course_grade_adjustments'=>['نمرات و انضباط','امتیازهای کلاسی'],
        'discipline_incidents'=>['نمرات و انضباط','موارد انضباطی'],
        'discipline_categories'=>['نمرات و انضباط','تعریف موارد انضباطی'],
        'school_settings'=>['تنظیمات','معرفی مدرسه'],
        'admin_user_permissions'=>['مجوزها و تاریخچه','مجوزهای فردی'],
        'admin_position_permissions'=>['مجوزها و تاریخچه','مجوزهای سمت'],
        'data_transfer_events'=>['مجوزها و تاریخچه','تاریخچه پشتیبان‌گیری'],
    ];
    if (isset($named[$table])) return $named[$table];
    if (str_starts_with($table,'finance_')) return ['امور مالی',str_replace('_',' ',$table)];
    if (str_contains($table,'registration') || str_contains($table,'guardian') || str_contains($table,'student_')) return ['دانش‌آموزان',str_replace('_',' ',$table)];
    if (str_contains($table,'attendance')) return ['حضور و غیاب',str_replace('_',' ',$table)];
    if (str_contains($table,'discipline') || str_contains($table,'course_')) return ['نمرات و انضباط',str_replace('_',' ',$table)];
    if (str_contains($table,'permission') || str_contains($table,'_log') || str_contains($table,'_audit') || str_contains($table,'_events')) return ['مجوزها و تاریخچه',str_replace('_',' ',$table)];
    return ['سایر بخش‌ها',str_replace('_',' ',$table)];
}

/** Exclude authentication material from selectable reports. */
function transfer_report_column_allowed(string $column): bool
{
    // Match these security digests by their exact schema names. Attendance session IDs and audit checksums are reportable.
    if (in_array(strtolower($column), ['session_digest', 'identity_digest', 'ip_digest', 'rate_key'], true)) {
        return false;
    }
    return preg_match('/(?:password|passwd|secret|pepper|api_key|otp|token|hash|session_key|auth_version|auth_generation|recovery_code|private_key)/i',$column)!==1;
}

/** Classify by SQL column type so numeric-looking user text stays text. */
function transfer_report_column_types(PDO $pdo, string $table): array
{
    $stmt = $pdo->prepare('SELECT COLUMN_NAME, DATA_TYPE FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION');
    $stmt->execute([$table]);
    return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
}

/** The selected export can contain arbitrary schema columns. Make its text representation reversible. */
function transfer_csv_cell(mixed $value, string $sqlType = ''): string
{
    return match ($sqlType) {
        'tinyint', 'smallint', 'mediumint', 'int', 'bigint', 'decimal' => csv_export_number($value),
        default => csv_export_identifier($value),
    };
}

/** فیلتر کلاس/سال فقط روی روابط قطعی اعمال می‌شود؛ سایر جدول‌ها بدون فیلتر می‌مانند. */
function transfer_scope_sql(string $table,array $columns,int $yearId,int $classId): array
{
    if ($yearId<1 && $classId<1) return ['',[]];
    $joins='';
    $classExpr=null;
    $yearExpr=null;
    if ($table==='school_classes') {$classExpr='t.id';$yearExpr='t.academic_year_id';}
    elseif ($table==='students') {$classExpr='t.class_id';}
    elseif (in_array('class_id',$columns,true)) {$classExpr='t.class_id';}
    elseif (in_array('academic_year_id',$columns,true)) {$yearExpr='t.academic_year_id';}
    elseif (in_array($table,['teaching_schedule','attendance_sessions','course_assessments','course_grade_adjustments','course_grade_audit'],true)) {
        if ($table==='teaching_schedule') $assign='t.assignment_id';
        elseif ($table==='attendance_sessions') $assign='t.assignment_id';
        elseif ($table==='course_assessments') $assign='t.assignment_id';
        else $assign='t.assignment_id';
        $joins=' JOIN teaching_assignments ta_scope ON ta_scope.id='.$assign;
        $classExpr='ta_scope.class_id';
    } elseif ($table==='attendance_records') {
        $joins=' JOIN attendance_sessions ses_scope ON ses_scope.id=t.session_id JOIN teaching_assignments ta_scope ON ta_scope.id=ses_scope.assignment_id';
        $classExpr='ta_scope.class_id';
    } elseif ($table==='course_marks') {
        $joins=' JOIN course_assessments ass_scope ON ass_scope.id=t.assessment_id JOIN teaching_assignments ta_scope ON ta_scope.id=ass_scope.assignment_id';
        $classExpr='ta_scope.class_id';
    }
    if ($yearExpr===null && in_array('academic_year_id',$columns,true)) $yearExpr='t.academic_year_id';
    if ($classExpr===null && $yearExpr===null) return ['',[]];
    $where=[];$params=[];
    if ($classId>0 && $classExpr!==null) {$where[]=$classExpr.'=?';$params[]=$classId;}
    if ($yearId>0) {
        if ($yearExpr!==null) {$where[]=$yearExpr.'=?';$params[]=$yearId;}
        elseif ($classExpr!==null) {$joins.=' JOIN school_classes class_scope ON class_scope.id='.$classExpr; $where[]='class_scope.academic_year_id=?';$params[]=$yearId;}
    }
    return [$joins.($where?' WHERE '.implode(' AND ',$where):''),$params];
}

/** متادیتای ساختار برای تشخیص تغییر ستون، کلید، ایندکس یا رابطه از زمان بکاپ. */
function transfer_schema_fingerprint(PDO $pdo): string
{
    $data=[];
    foreach ([
        "SELECT TABLE_NAME,ENGINE FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' ORDER BY TABLE_NAME",
        "SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,ORDINAL_POSITION FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION",
        "SELECT TABLE_NAME,INDEX_NAME,COLUMN_NAME,NON_UNIQUE,SEQ_IN_INDEX,SUB_PART FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX",
        "SELECT TABLE_NAME,CONSTRAINT_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME,ORDINAL_POSITION FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION"
    ] as $query) $data[]=$pdo->query($query)->fetchAll(PDO::FETCH_ASSOC);
    return hash('sha256',json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
}

/** قبل از بازیابی کامل همه جدول‌ها باید InnoDB باشند تا ROLLBACK واقعی داشته باشیم. */
function transfer_assert_transactional_schema(PDO $pdo): void
{
    $tables=$pdo->query("SELECT TABLE_NAME,ENGINE FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'")->fetchAll(PDO::FETCH_ASSOC);
    if (!$tables || !in_array('users',array_column($tables,'TABLE_NAME'),true)) throw new RuntimeException('دیتابیس سامانه کامل نیست.');
    foreach ($tables as $row) if (strtoupper((string)$row['ENGINE'])!=='INNODB') throw new RuntimeException('بازیابی با وجود جدول غیرتراکنشی مجاز نیست: '.$row['TABLE_NAME']);
    $triggers=(int)$pdo->query('SELECT COUNT(*) FROM INFORMATION_SCHEMA.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()')->fetchColumn();
    if ($triggers>0) throw new RuntimeException('وجود Trigger نیازمند بررسی فنی جداگانه است؛ بازیابی متوقف شد.');
}

/** تولید snapshot یکپارچه در یک تراکنش REPEATABLE READ؛ تمام جداول و ستون‌ها را نگه می‌دارد. */
function transfer_snapshot(PDO $pdo): array
{
    transfer_assert_transactional_schema($pdo);
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $pdo->beginTransaction();
    try {
        $fingerprint=transfer_schema_fingerprint($pdo);
        $tables=transfer_tables($pdo);
        $snapshot=['format'=>TRANSFER_FORMAT,'created_at'=>gmdate('c'),'schema_hash'=>$fingerprint,'tables'=>[]];
        $sum=0;
        foreach($tables as $table) {
            $columns=transfer_columns($pdo,$table);
            $stmt=$pdo->query('SELECT * FROM '.transfer_identifier($table));
            $rows=[];
            while ($row=$stmt->fetch(PDO::FETCH_ASSOC)) {
                $rows[]=array_values($row);$sum++;
                if ($sum>250000) throw new RuntimeException('تعداد ردیف‌ها بیشتر از ظرفیت بکاپ مرورگری است. از پشتیبان‌گیری سرور استفاده کنید.');
            }
            $snapshot['tables'][$table]=['columns'=>$columns,'rows'=>$rows];
        }
        $snapshot['total_rows']=$sum;
        $pdo->commit();
        return $snapshot;
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}

/** رمزگذاری با AES-256-GCM؛ متن و کلید از روی فایل به‌تنهایی بازیابی نمی‌شوند. */
function transfer_encrypt(array $snapshot,string $password): string
{
    if (strlen($password)<12) throw new RuntimeException('گذرواژه بکاپ باید حداقل ۱۲ نویسه باشد.');
    if (!function_exists('openssl_encrypt') || !function_exists('gzencode')) throw new RuntimeException('افزونه OpenSSL و Zlib روی هاست لازم است.');
    $plaintext=json_encode($snapshot,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
    if (strlen($plaintext)>TRANSFER_MAX_PLAIN_BYTES) throw new RuntimeException('حجم اطلاعات برای بکاپ از داخل مرورگر بیشتر از حد مجاز است؛ از پشتیبان MySQL هاست استفاده کنید.');
    $compressed=gzencode($plaintext,6);
    if ($compressed===false) throw new RuntimeException('فشرده‌سازی بکاپ ناموفق بود.');
    $salt=random_bytes(16);$iv=random_bytes(12);
    $key=hash_pbkdf2('sha256',$password,$salt,300000,32,true);
    $tag='';
    $cipher=openssl_encrypt($compressed,'aes-256-gcm',$key,OPENSSL_RAW_DATA,$iv,$tag,TRANSFER_MAGIC,16);
    if($cipher===false || strlen($tag)!==16) throw new RuntimeException('رمزگذاری بکاپ ناموفق بود.');
    return TRANSFER_MAGIC.$salt.$iv.$tag.$cipher;
}

/** بازکردن فایل رمزگذاری‌شده؛ اشتباه در گذرواژه یا تغییر یک بایت با خطا متوقف می‌شود. */
function transfer_decrypt(string $bytes,string $password): array
{
    if(strlen($bytes)<54 || strlen($bytes)>TRANSFER_MAX_UPLOAD_BYTES)throw new RuntimeException('حجم یا قالب فایل بکاپ معتبر نیست.');
    if(substr($bytes,0,9)!==TRANSFER_MAGIC) throw new RuntimeException('فرمت فایل بکاپ با نسخه سامانه سازگار نیست.');
    if (!function_exists('openssl_decrypt') || !function_exists('gzdecode')) throw new RuntimeException('افزونه OpenSSL و Zlib روی هاست لازم است.');
    $salt=substr($bytes,9,16);$iv=substr($bytes,25,12);$tag=substr($bytes,37,16);$cipher=substr($bytes,53);
    $key=hash_pbkdf2('sha256',$password,$salt,300000,32,true);
    $compressed=openssl_decrypt($cipher,'aes-256-gcm',$key,OPENSSL_RAW_DATA,$iv,$tag,TRANSFER_MAGIC);
    if($compressed===false)throw new RuntimeException('گذرواژه اشتباه است یا فایل دست‌کاری/خراب شده است.');
    // gzdecode پیش از تخصیص آرایه، اندازه خروجی را محدود می‌کند.
    $json=gzdecode($compressed,TRANSFER_MAX_PLAIN_BYTES+1);
    if($json===false || strlen($json)>TRANSFER_MAX_PLAIN_BYTES)throw new RuntimeException('داده فشرده نامعتبر یا بیش از حد مجاز است.');
    $snapshot=json_decode($json,true,512,JSON_THROW_ON_ERROR);
    if(!is_array($snapshot) || ($snapshot['format']??null)!==TRANSFER_FORMAT || !is_array($snapshot['tables']??null)) throw new RuntimeException('ساختار داخلی بکاپ معتبر نیست.');
    return $snapshot;
}

/** بررسی جامع محتوا و ساختار پیش از کوچک‌ترین تغییر در دیتابیس. */
function transfer_validate_snapshot(PDO $pdo,array $snapshot): array
{
    transfer_assert_transactional_schema($pdo);
    if (!hash_equals(transfer_schema_fingerprint($pdo),(string)($snapshot['schema_hash']??''))) {
        throw new RuntimeException('ساختار دیتابیس با زمان تهیه بکاپ یکسان نیست. ابتدا نسخه نرم‌افزار و مهاجرت‌ها را یکسان کنید.');
    }
    $tables=transfer_tables($pdo);
    $incoming=array_keys($snapshot['tables']);sort($incoming);
    if($tables!==$incoming)throw new RuntimeException('بکاپ باید شامل همه جدول‌ها باشد؛ خروجی انتخابی برای بازیابی مناسب نیست.');
    $total=0;
    foreach($tables as $table) {
        $info=$snapshot['tables'][$table];
        if(!is_array($info) || !is_array($info['columns']??null) || !is_array($info['rows']??null)) throw new RuntimeException('محتوای جدول نامعتبر: '.$table);
        if($info['columns']!==transfer_columns($pdo,$table)) throw new RuntimeException('ساختار ستون‌ها برای '.$table.' یکسان نیست.');
        $count=count($info['columns']);
        foreach($info['rows'] as $row) {
            if(!is_array($row) || !array_is_list($row) || count($row)!==$count)throw new RuntimeException('ردیف نامعتبر در بکاپ: '.$table);
            foreach($row as $value) if(!is_null($value) && !is_scalar($value))throw new RuntimeException('مقدار نامعتبر در بکاپ: '.$table);
        }
        $total+=count($info['rows']);
        if($total>250000)throw new RuntimeException('حجم بکاپ برای بازیابی مرورگری بیش از حد مجاز است.');
    }
    if($total!==(int)($snapshot['total_rows']??-1))throw new RuntimeException('تعداد ردیف‌های بکاپ سازگار نیست.');
    return ['table_count'=>count($tables),'row_count'=>$total];
}

/** بررسی واقعی همه روابط خارجی پس از ورود داده‌ها، قبل از COMMIT تراکنش. */
function transfer_assert_foreign_keys(PDO $pdo): void
{
    $rows=$pdo->query("SELECT TABLE_NAME,CONSTRAINT_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME,ORDINAL_POSITION FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION")->fetchAll(PDO::FETCH_ASSOC);
    $groups=[];
    foreach($rows as $r)$groups[$r['TABLE_NAME'].'|'.$r['CONSTRAINT_NAME']][]=$r;
    foreach($groups as $group) {
        $table=transfer_identifier((string)$group[0]['TABLE_NAME']);
        $parent=transfer_identifier((string)$group[0]['REFERENCED_TABLE_NAME']);
        $joins=[];$nonnull=[];
        foreach($group as $c){
            $childCol=transfer_identifier((string)$c['COLUMN_NAME']);$parentCol=transfer_identifier((string)$c['REFERENCED_COLUMN_NAME']);
            $joins[]='c.'.$childCol.'=p.'.$parentCol;
            $nonnull[]='c.'.$childCol.' IS NOT NULL';
        }
        $parentFirst=transfer_identifier((string)$group[0]['REFERENCED_COLUMN_NAME']);
        $sql='SELECT 1 FROM '.$table.' c LEFT JOIN '.$parent.' p ON '.implode(' AND ',$joins).' WHERE '.implode(' AND ',$nonnull).' AND p.'.$parentFirst.' IS NULL LIMIT 1';
        if($pdo->query($sql)->fetchColumn()!==false) throw new RuntimeException('بکاپ دارای ارجاع نامعتبر است: '.$group[0]['TABLE_NAME'].' / '.$group[0]['CONSTRAINT_NAME']);
    }
}

/** جایگزینی کامل داده‌ها تحت تراکنش؛ DDL و DROP/TRUNCATE اجرا نمی‌شود. */
function transfer_restore(PDO $pdo,array $snapshot,string $actorUsername,string $fileHash): array
{
    $info=transfer_validate_snapshot($pdo,$snapshot);
    // قفل مشورتی فقط از اجرای دو بازیابی هم‌زمان جلوگیری می‌کند.
    $lockName='forsat_restore_'.substr(hash('sha256',(string)$pdo->query('SELECT DATABASE()')->fetchColumn()),0,20);
    $lk=$pdo->prepare('SELECT GET_LOCK(?, 0)');$lk->execute([$lockName]);
    if((int)$lk->fetchColumn()!==1)throw new RuntimeException('عملیات بازیابی دیگری در حال اجراست.');
    $fkChanged=false;
    try {
        $pdo->beginTransaction();
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');$fkChanged=true;
        // DELETE بر خلاف TRUNCATE در InnoDB قابل بازگشت است.
        foreach(array_keys($snapshot['tables']) as $table)$pdo->exec('DELETE FROM '.transfer_identifier($table));
        foreach($snapshot['tables'] as $table=>$entry) {
            $columns=$entry['columns'];$cols=implode(',',array_map('transfer_identifier',$columns));
            $marks=implode(',',array_fill(0,count($columns),'?'));
            $stmt=$pdo->prepare('INSERT INTO '.transfer_identifier($table).' ('.$cols.') VALUES ('.$marks.')');
            foreach($entry['rows'] as $row){
                foreach($row as $i=>$value){
                    $type=$value===null?PDO::PARAM_NULL:PDO::PARAM_STR;
                    $stmt->bindValue($i+1,$value,$type);
                }
                $stmt->execute();
            }
        }
        transfer_assert_foreign_keys($pdo);
        // کدهای پیامکی بازیابی‌شده از فایل گذشته نباید دوباره قابل استفاده شوند.
        // این تغییر فقط مهلت OTP در وضعیت باز را منقضی می‌کند، نه سوابق هویتی را.
        foreach (['student_registration_requests','student_login_otp_requests','student_guardian_verifications','staff_registration_requests'] as $otpTable) {
            if (!isset($snapshot['tables'][$otpTable])) continue;
            $otpColumns=$snapshot['tables'][$otpTable]['columns'];
            foreach (['otp_expires_at','guardian_otp_expires_at'] as $otpColumn) {
                if (in_array($otpColumn,$otpColumns,true)) {
                    $pdo->exec('UPDATE '.transfer_identifier($otpTable).' SET '.transfer_identifier($otpColumn)."=DATE_SUB(NOW(),INTERVAL 1 SECOND) WHERE ".transfer_identifier($otpColumn).'>NOW()');
                }
            }
        }
        $admins=(int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='admin' AND active=1")->fetchColumn();
        if($admins<1)throw new RuntimeException('بکاپ مدیر فعال ندارد؛ بازیابی متوقف شد.');
        // توکن نسل نشست بعد از بازیابی تصادفی می‌شود؛ همه نشست‌های قبلی باطل خواهند شد.
        $generation=bin2hex(random_bytes(32));
        $u=$pdo->prepare('UPDATE system_security_state SET auth_generation=? WHERE id=1');
        $u->execute([$generation]);
        if($u->rowCount()!==1)throw new RuntimeException('جدول ابطال نشست‌ها ناقص است.');
        $event=$pdo->prepare('INSERT INTO data_transfer_events (event_type,actor_username,file_sha256,table_count,row_count,notes) VALUES (?,?,?,?,?,?)');
        $event->execute(['restore',$actorUsername,$fileHash,$info['table_count'],$info['row_count'],'Full overwrite; all previous login sessions revoked']);
        $pdo->commit();
        return $info;
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    finally {
        if($fkChanged)$pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        $rel=$pdo->prepare('SELECT RELEASE_LOCK(?)');$rel->execute([$lockName]);
    }
}

/** ثبت تاریخچه عملیات، بدون ذخیره محتوای بکاپ یا گذرواژه‌ها. */
function transfer_log(PDO $pdo,string $event,string $actor,string $hash,int $tables,int $rows,string $notes=''): void
{
    $st=$pdo->prepare('INSERT INTO data_transfer_events(event_type,actor_username,file_sha256,table_count,row_count,notes) VALUES(?,?,?,?,?,?)');
    $st->execute([$event,$actor,$hash,$tables,$rows,$notes]);
}

/** نوشتن ZIP ساده مطابق استاندارد بدون وابستگی به افزونه ZipArchive هاست. */
function transfer_zip_store(array $files,string $destination): void
{
    $out = @fopen($destination, 'wb');
    if ($out === false) {
        throw new RuntimeException('Cannot open ZIP destination');
    }
    $directory = [];
    $offset = 0;
    try {
        foreach ($files as $name => $path) {
            if (!preg_match('~^[a-zA-Z0-9_./-]+$~D', $name) || str_contains($name, '..')) {
                throw new RuntimeException('Invalid ZIP entry name');
            }
            $length = @filesize($path);
            $checksum = @hash_file('crc32b', $path);
            if ($length === false || $length > 0xFFFFFFFF || $checksum === false) {
                throw new RuntimeException('Cannot inspect ZIP entry');
            }
            $crc = hexdec($checksum);
            $header = pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, 0, 0, $crc, $length, $length, strlen($name), 0) . $name;
            export_write_bytes($out, $header);
            $in = @fopen($path, 'rb');
            if ($in === false) {
                throw new RuntimeException('Cannot open ZIP entry');
            }
            try {
                if (@stream_copy_to_stream($in, $out) !== $length) {
                    throw new RuntimeException('Incomplete ZIP entry');
                }
            } finally {
                fclose($in);
            }
            $directory[] = [$name, $crc, $length, $offset];
            $offset += strlen($header) + $length;
        }

        $directoryOffset = $offset;
        foreach ($directory as [$name, $crc, $length, $fileOffset]) {
            $header = pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 0, 0, 0, $crc, $length, $length,
                strlen($name), 0, 0, 0, 0, 0, $fileOffset) . $name;
            export_write_bytes($out, $header);
            $offset += strlen($header);
        }
        export_write_bytes($out, pack('VvvvvVVv', 0x06054b50, 0, 0, count($directory), count($directory),
            $offset - $directoryOffset, $directoryOffset, 0));
        if (!@fflush($out)) {
            throw new RuntimeException('Cannot flush ZIP destination');
        }
    } finally {
        fclose($out);
    }
}
