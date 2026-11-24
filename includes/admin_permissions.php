<?php
/**
 * راهنمای فایل: includes/admin_permissions.php
 * مسئولیت: تعریف مجوزهای صفحه و عملیات و تصمیم نهایی اجازه یا ممنوعیت بر اساس نقش، سمت و فرد.
 * مسیر اجرا: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود.
 * وابستگی‌های مستقیم: بدون require مستقیم در متن فایل.
 * جدول‌های اشاره‌شده در SQL این فایل: admin_position_permissions, admin_user_permissions, personnel_positions.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

declare(strict_types=1);
/**
 * لایهٔ واحد کنترل دسترسی اجرایی (ACL).
 *
 * جریان کار: ورود -> current_user() در app.php -> require_admin() ->
 * admin_can_access() برای مشاهده -> admin_can_operation() برای تغییر اطلاعات.
 * داده‌ها: admin_position_permissions + admin_user_permissions و personnel_positions.
 * تمامی کلیدهای ناشناخته، مسیرهای نامشخص و عملیات ثبت‌نشده «ممنوع» هستند.
 *
 * نکته: مجوزهای نسخه‌های قبلی، فقط اجازهٔ مشاهدهٔ صفحات هستند؛ برای POST
 * لازم است مدیر اصلی مجوز مستقل همان عملیات را صادر کند (امنیتِ پیش‌فرض).
 */

/** فهرست صفحات قابل واگذاری؛ صفحات بسیار حساس از این لیست حذف شده‌اند. */
/**
 * تابع admin_permission_catalog: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: بدون آرگومان (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/admin_permissions.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function admin_permission_catalog(): array
{
    return [
        'majors'=>['رشته‌ها',['majors.php']],
        'programs'=>['پایه و برنامه رشته‌ها',['programs.php','program_profile.php']],
        'classes'=>['کلاس‌ها',['classes.php']],
        'subjects'=>['درس‌ها',['subjects.php']],
        'locations'=>['مکان‌ها و کارگاه‌ها',['locations.php']],
        'weekly_program'=>['برنامه هفتگی',['weekly_program.php']],
        'assignments'=>['تخصیص درس و دبیر',['assignments.php','teacher_profile.php']],
        'students'=>['مدیریت دانش‌آموزان',['students.php']],
        'teachers'=>['مدیریت پرسنل (بدون تغییر سلسله‌مراتب)',['teachers.php']],
        'student_accounts'=>['حساب‌های دانش‌آموزان (عملیات محدود)',['student_accounts.php']],
        'student_registrations'=>['گزارش ثبت‌نام',['student_registrations.php']],
        'registration_participation'=>['گزارش مشارکت پنل دانش‌آموزان',['registration_participation.php']],
        'import'=>['ورود گروهی دانش‌آموزان',['import.php']],
        'reports'=>['گزارش‌های حضور',['reports.php','class_report.php','export_report.php','missing_attendance.php']],
        'personnel_attendance'=>['حضور زیرمجموعه‌های مجاز (فقط امروز)',['personnel_attendance.php']],
        'grades'=>['گزارش نمرات درسی',['course_grades.php']],
        'discipline'=>['مدیریت انضباط',['discipline.php']],
        'discipline_categories'=>['تعریف موارد انضباطی',['discipline_categories.php']],
        'audit_log'=>['مشاهده تاریخچه تغییرات',['audit_log.php']],
        'readiness'=>['گزارش آمادگی سامانه',['readiness.php']],
    ];
}

/**
 * عملیات قابل واگذاری: کلید => [بخش اصلی/صفحهٔ والد، عنوان روشن برای مدیر].
 * صرف داشتن مجوز صفحه، اجازهٔ هیچ POST را نمی‌دهد.
 * کلیدهای کوتاه‌تر از VARCHAR(60) جدول‌های مجوز نگه داشته شده‌اند.
 */
/**
 * تابع admin_operation_catalog: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: بدون آرگومان (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/admin_permissions.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function admin_operation_catalog(): array
{
    return [
        'majors.create'=>['majors','افزودن رشته'],
        'majors.edit'=>['majors','ویرایش رشته'],
        'majors.toggle'=>['majors','فعال/غیرفعال‌سازی رشته'],
        'programs.add'=>['programs','افزودن درس به برنامه'],
        'programs.remove'=>['programs','حذف درس از برنامه'],
        'classes.create'=>['classes','افزودن کلاس'],
        'classes.edit'=>['classes','ویرایش کلاس'],
        'classes.toggle'=>['classes','تغییر وضعیت کلاس'],
        'subjects.create'=>['subjects','افزودن درس'],
        'subjects.edit'=>['subjects','ویرایش درس'],
        'subjects.toggle'=>['subjects','تغییر وضعیت درس'],
        'locations.create'=>['locations','ثبت ساختمان یا فضا'],
        'locations.edit'=>['locations','ویرایش ساختمان یا فضا'],
        'locations.toggle'=>['locations','تغییر وضعیت ساختمان یا فضا'],
        'assignments.create'=>['assignments','تخصیص جدید و زمان‌بندی'],
        'assignments.edit'=>['assignments','تغییر دبیر دوم/نوع ساعت'],
        'assignments.toggle'=>['assignments','فعال/غیرفعال‌سازی تخصیص'],
        'assignments.delete'=>['assignments','حذف تخصیص یا زنگ'],
        'students.create'=>['students','افزودن دانش‌آموز'],
        'students.edit'=>['students','ویرایش دانش‌آموز'],
        'students.toggle'=>['students','فعال/غیرفعال‌سازی دانش‌آموز'],
        'teachers.create'=>['teachers','افزودن همکار عادی'],
        'teachers.edit'=>['teachers','ویرایش همکار عادی'],
        'teachers.toggle'=>['teachers','فعال/غیرفعال‌سازی همکار عادی'],
        'student_accounts.create'=>['student_accounts','ساخت حساب دانش‌آموز'],
        'student_accounts.toggle'=>['student_accounts','تغییر وضعیت حساب دانش‌آموز'],
        'import.students'=>['import','ورود گروهی دانش‌آموزان'],
        'personnel_attendance.record'=>['personnel_attendance','ثبت حضور امروز فقط برای زیرمجموعه‌ها'],
        'discipline.add'=>['discipline','ثبت مورد انضباطی در کلاس مجاز'],
        'discipline_categories.create'=>['discipline_categories','تعریف مورد انضباطی'],
        'discipline_categories.edit'=>['discipline_categories','ویرایش مورد انضباطی'],
        'discipline_categories.toggle'=>['discipline_categories','تغییر وضعیت مورد انضباطی'],
        'discipline_categories.delete'=>['discipline_categories','حذف مورد بدون سابقه'],
    ];
}

/** نام فایل admin را از مسیر واقعی وب استخراج می‌کند؛ هیچ اسم فایل ساختگی پذیرفته نیست. */
/**
 * تابع admin_route_filename: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $path (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: ?string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/admin_permissions.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function admin_route_filename(string $path): ?string
{
    if (!preg_match('~(?:^|/)admin/([a-z_]+\.php)$~D', str_replace('\\','/',$path), $m)) return null;
    return $m[1];
}

/** مسیر فایل PHP را به کلید مجوز «مشاهده» آن تبدیل می‌کند؛ null یعنی فقط مدیر اصلی. */
/**
 * تابع admin_permission_for_path: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $path (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: ?string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/admin_permissions.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function admin_permission_for_path(string $path): ?string
{
    $filename=admin_route_filename($path);
    if ($filename===null) return null;
    foreach (admin_permission_catalog() as $key=>$entry) {
        if (in_array($filename,$entry[1],true)) return $key;
    }
    return null;
}

/**
 * عملیات درخواست POST را مستقل از ظاهر دکمه‌ها تشخیص می‌دهد.
 * شناسهٔ مثبت در فرم ویرایش به معنای «edit» و شناسهٔ صفر «create» است.
 * هر دستور POST ناشناخته برای کاربر واگذارشده رد می‌شود؛ نه اینکه به edit تبدیل شود.
 */
/**
 * تابع admin_operation_for_request: نگاشت صریح نوع اقدام و شناسهٔ فرم به کلید create/edit/toggle/delete.
 * ورودی‌ها: $path, $post (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: ?string؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/admin_permissions.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function admin_operation_for_request(string $path, array $post): ?string
{
    $file=admin_route_filename($path);
    if ($file===null) return null;
    $action=is_string($post['action']??null)?$post['action']:'';
    $id=(int)($post['id']??0);
    $simple=['majors.php'=>'majors','classes.php'=>'classes','subjects.php'=>'subjects',
             'students.php'=>'students','teachers.php'=>'teachers','discipline_categories.php'=>'discipline_categories'];
    if (isset($simple[$file])) {
        $base=$simple[$file];
        if ($action==='save') return $base.'.'.($id>0?'edit':'create');
        if ($action==='toggle') return $base.'.toggle';
        if ($file==='discipline_categories.php' && $action==='delete') return 'discipline_categories.delete';
        return null;
    }
    if ($file==='locations.php') {
        if ($action==='building' || $action==='space') return 'locations.'.($id>0?'edit':'create');
        if (in_array($action,['toggle_building','toggle_space'],true)) return 'locations.toggle';
        return null;
    }
    if ($file==='program_profile.php') return ['add_subject'=>'programs.add','remove_subject'=>'programs.remove'][$action]??null;
    if ($file==='assignments.php') return [
        'save'=>'assignments.create','set_co_teacher'=>'assignments.edit',
        'change_category'=>'assignments.edit','toggle'=>'assignments.toggle',
        'delete_assignment'=>'assignments.delete','remove_slot'=>'assignments.delete'
    ][$action]??null;
    if ($file==='student_accounts.php') return ['create'=>'student_accounts.create','toggle'=>'student_accounts.toggle'][$action]??null;
    if ($file==='import.php') return ($post['kind']??'')==='students'?'import.students':null;
    if ($file==='personnel_attendance.php' && $action==='') return 'personnel_attendance.record';
    if ($file==='discipline.php' && $action==='add') return 'discipline.add';
    return null;
}

/**
 * مجوزهای مؤثر: ابتدا سمت فعال، بعد استثنای فردی (deny بر allow مقدم است).
 * cache فقط داخل همان درخواست PHP استفاده می‌شود؛ تغییر مدیر در درخواست بعدی اثر دارد.
 */
/**
 * تابع delegated_permission_grants: ترکیب مجوزهای سمت فعال و استثناهای فرد با اولویت ممنوعیت.
 * ورودی‌ها: $pdo, $actor (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/admin_permissions.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function delegated_permission_grants(PDO $pdo, array $actor): array
{
    if (($actor['role']??'')!=='teacher' || (int)($actor['active']??0)!==1) return [];
    static $cache=[];
    $userId=(int)($actor['id']??0);
    $position=(int)($actor['position_id']??0);
    if ($userId<1) return [];
    $cacheKey=$userId.':'.$position;
    if (isset($cache[$cacheKey])) return $cache[$cacheKey];
    $result=[];
    try {
        if ($position>0) {
            // سمت غیرفعال، برخلاف نسخه قبل، هیچ مجوزی به فرد نمی‌دهد.
            $q=$pdo->prepare('SELECT ap.permission_key FROM admin_position_permissions ap JOIN personnel_positions pos ON pos.id=ap.position_id AND pos.active=1 WHERE ap.position_id=?');
            $q->execute([$position]);
            foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $key) $result[(string)$key]=true;
        }
        $q=$pdo->prepare('SELECT permission_key,is_allowed FROM admin_user_permissions WHERE user_id=?');
        $q->execute([$userId]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) $result[(string)$row['permission_key']]=(int)$row['is_allowed']===1;
    } catch (PDOException $e) {
        // در نصب ناقص یا خطای SQL، نباید «اجازه پیش‌فرض» بدهیم.
        return [];
    }
    return $cache[$cacheKey]=$result;
}

/** نقش اصلی admin مجاز است؛ همکار فقط در صورت دریافت مجوز «مشاهده» آن صفحه. */
/**
 * تابع admin_can_access: تصمیم دسترسی به صفحهٔ مدیریت بر اساس کلید مجاز صفحه.
 * ورودی‌ها: $pdo, $actor, $path (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/admin_permissions.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function admin_can_access(PDO $pdo, array $actor, string $path): bool
{
    if (($actor['role']??'')==='admin' && (int)($actor['active']??0)===1) return true;
    $key=admin_permission_for_path($path);
    return $key!==null && (delegated_permission_grants($pdo,$actor)[$key]??false)===true;
}

/** برای نمایش یا کنترل امتیاز یک بخش از کاتالوگ استفاده می‌شود. */
/**
 * تابع admin_can_permission: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pdo, $actor, $permission (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/admin_permissions.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function admin_can_permission(PDO $pdo, array $actor, string $permission): bool
{
    if (($actor['role']??'')==='admin' && (int)($actor['active']??0)===1) return true;
    if (!array_key_exists($permission,admin_permission_catalog()) && !array_key_exists($permission,admin_operation_catalog())) return false;
    return (delegated_permission_grants($pdo,$actor)[$permission]??false)===true;
}

/**
 * مجوز انجام یک عمل علاوه بر خود عمل، به داشتن دسترسی صفحهٔ والد وابسته است.
 * برای جلوگیری از escalation، بعضی تغییرات سراسری اصلاً در فهرست عملیات نیستند.
 */
/**
 * تابع admin_can_operation: تصمیم اجازهٔ تغییر با الزام هم‌زمان مجوز صفحه و کلید عملیات.
 * ورودی‌ها: $pdo, $actor, $operation (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/admin_permissions.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function admin_can_operation(PDO $pdo, array $actor, string $operation): bool
{
    if (($actor['role']??'')==='admin' && (int)($actor['active']??0)===1) return true;
    $operations=admin_operation_catalog();
    if (!isset($operations[$operation])) return false;
    [$parent,]=$operations[$operation];
    $grants=delegated_permission_grants($pdo,$actor);
    return ($grants[$parent]??false)===true && ($grants[$operation]??false)===true;
}

/** ورود قطعی همهٔ درخواست‌های POST صفحات مدیریتی؛ حتی ارسال مستقیم از ابزارهای API. */
/**
 * تابع admin_authorize_post: تطبیق درخواست POST واقعی با مجوز عملیات و رد موارد ناشناخته.
 * ورودی‌ها: $pdo, $actor, $path, $post (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/admin_permissions.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function admin_authorize_post(PDO $pdo, array $actor, string $path, array $post): bool
{
    if (($actor['role']??'')==='admin' && (int)($actor['active']??0)===1) return true;
    $operation=admin_operation_for_request($path,$post);
    return $operation!==null && admin_can_access($pdo,$actor,$path) && admin_can_operation($pdo,$actor,$operation);
}

/** عملیات سطح بالا که تحت هیچ شرایطی به نقش teacher واگذار نمی‌شوند. */
/**
 * تابع require_real_admin: رد همهٔ نقش‌های غیر از admin برای عملیات غیرقابل واگذاری.
 * ورودی‌ها: بدون آرگومان (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: array؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/admin_permissions.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function require_real_admin(): array
{
    $actor=require_login();
    if (($actor['role']??'')!=='admin') {
        http_response_code(403);
        exit('این عملیات فقط توسط مدیر اصلی سامانه مجاز است.');
    }
    return $actor;
}

/** تشخیص وجود مجوز فرد یا سمت؛ برای جلوگیری از ویرایش حساب‌های پرامتیاز توسط معاون. */
/**
 * تابع personnel_has_delegated_rights: اجرای بخشی از منطق آموزشی، حساب‌ها یا کنترل دسترسی مرتبط با نام تابع.
 * ورودی‌ها: $pdo, $userId, $positionId (مقادیر و اعتبارسنجی دقیق در ابتدای تابع بررسی می‌شود).
 * خروجی/قرارداد: bool؛ برای خطاهای دامنه ممکن است RuntimeException صادر شود.
 * فایل و ارتباطات: includes/admin_permissions.php؛ مصرف‌کنندگان را در docs/FUNCTION_REFERENCE_FA.md بیابید.
 */
function personnel_has_delegated_rights(PDO $pdo, int $userId, int $positionId): bool
{
    if ($userId>0) {
        $q=$pdo->prepare('SELECT 1 FROM admin_user_permissions WHERE user_id=? AND is_allowed=1 LIMIT 1');
        $q->execute([$userId]);
        if ($q->fetchColumn()) return true;
    }
    if ($positionId>0) {
        $q=$pdo->prepare('SELECT 1 FROM admin_position_permissions ap JOIN personnel_positions pos ON pos.id=ap.position_id AND pos.active=1 WHERE ap.position_id=? LIMIT 1');
        $q->execute([$positionId]);
        if ($q->fetchColumn()) return true;
    }
    return false;
}
