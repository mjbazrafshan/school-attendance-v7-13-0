# راهنمای پیش‌بررسی و تمرین ارتقای 7.12.0

**INTERNAL RELEASE CANDIDATE — NOT APPROVED FOR PRODUCTION**

این رویه برای ارزیابی داخلی و تمرین روی نصب دورریختنی با دادهٔ مصنوعی است. CLI موجود فقط میزبان `127.0.0.1;port=…` و پایگاه `qa_…` را می‌پذیرد. آمادگی عملیاتی به تأیید جداگانهٔ مالک، سازگاری میزبان و رویهٔ مهاجرت مصوب نیاز دارد. [چک‌لیست میزبان](HOST_PREFLIGHT_FA.md)

## پیش‌بررسی خواندنی در cPanel Terminal یا SSH

مسیرهای نمونه را به مسیر قطعی نصب و بستهٔ استخراج‌شدهٔ خارج از وب‌روت تغییر دهید. فرمان‌ها را محلی اجرا کنید. نتیجهٔ اشتراکی را به نسخه‌ها، وضعیت قبولی، تعداد و اثرانگشت محدود کنید.

```sh
APP=/absolute/path/to/site
MIG=/absolute/private/path/to/migration
STATE=/absolute/private/path/to/recovery-state
CHECKPOINT=/absolute/private/path/to/checkpoint
php -v
php -m
php -r 'printf("bits=%d uid=%s memory=%s\n",PHP_INT_SIZE*8,function_exists("posix_geteuid")?posix_geteuid():"unknown",ini_get("memory_limit"));'
stat -c '%u %a %n' "$APP" "$APP/config/config.php" "$STATE" "$CHECKPOINT"
df -h "$STATE" "$CHECKPOINT"
df -i "$STATE" "$CHECKPOINT"
```

PHP 8.4 وصله‌شدهٔ ۶۴بیتی، `pdo_mysql`، `session`، `mbstring`، `zip`، `posix`، `openssl`، `zlib`، `ctype` و برای XLSX `simplexml` را در SAPI مربوط بررسی کنید. PHP 8.1 در QA سازگاری قدیمی است. از پنل PHP-FPM یا پشتیبانی هاست، UID و تنظیمات SAPI وب را تأیید کنید. UID وب و CLI باید با مالک فضای خصوصی و فایل تنظیمات یکسان باشد. محیط آزمایش‌شده MariaDB 10.11.20 و SQL mode زیر را داشت.

```text
STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION
```

**هویت نصب.** منشأ بسته یا SHA استقرار را از سوابق نصب پیدا کنید. اگر نصب از Git است، `git -C "$APP" rev-parse HEAD` و `git -C "$APP" status --short` را بخوانید. برای نصب ZIP، بررسی زیر هش فایل‌های زمان اجرای مبدأ را با `source-runtime-sha256.json` مقایسه می‌کند. نام فایل‌های دارای اختلاف فقط محلی چاپ می‌شود. برابری نسخهٔ نمایشی به‌تنهایی کافی نیست.

```sh
php -r '
$root=realpath($argv[1]);
if (!$root) exit(1);
require "$root/includes/version.php";
printf("APP_VERSION=%s\n", APP_VERSION);
$files=json_decode(file_get_contents($argv[2]),true,512,JSON_THROW_ON_ERROR);
if (!$files) exit(1);
$bad=0;
foreach ($files as $name=>$hash) {
  $file="$root/$name";
  if (realpath($file)!==$file || !is_file($file) || !hash_equals($hash,hash_file("sha256",$file))) {
    echo "Mismatch: $name\n";
    $bad++;
  }
}
printf("Runtime reviewed=%d mismatches=%d\n",count($files),$bad);
exit($bad ? 1 : 0);
' -- "$APP" "$MIG/source-runtime-sha256.json"
```

**هویت ساختار.** تابع اثرانگشت خود بسته فقط تعریف ساختار را می‌خواند. فرمان زیر تنظیمات را محلی می‌خواند و فقط نسخهٔ موتور، SQL mode و اثرانگشت را نمایش می‌دهد. خطای اتصال یا خواندن به‌صورت عمومی گزارش می‌شود. اثرانگشت مبدأ `c26bed35ed079099f24d770ddcf6ddfcbf800b43754cf6760bfe89e39397a415` و مقصد `b45360f7bc36430f7186d5d9f5cb10ee97a540bc85a86bd773ab8c70f4c97dfa` است.

```sh
php -d display_errors=0 -d log_errors=0 -r '
try {
  require $argv[2]."/att001_schema.php";
  $c=require $argv[1]."/config/config.php";
  $dsn="mysql:host=".$c["db_host"].";dbname=".$c["db_name"].";charset=utf8mb4";
  $db=new PDO($dsn,$c["db_user"],$c["db_pass"],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
  [$version,$mode]=$db->query("SELECT VERSION(), @@sql_mode")->fetch(PDO::FETCH_NUM);
  printf("MariaDB=%s SQL_MODE=%s\nSchema SHA-256=%s\n",$version,$mode,att001_schema_digest($db));
} catch (Throwable) { fwrite(STDERR,"Read-only database preflight failed.\n"); exit(1); }
' -- "$APP" "$MIG"
```

**شروط توقف.** در صورت اختلاف در هویت مبدأ یا ساختار، نبود CLI، تفاوت UID، نبود فضای خصوصی پایدار، مجوز یا ظرفیت ناکافی checkpoint، نبود HTTPS یا قواعد حفاظت فایل، ناتوانی در فعال‌سازی `auto_prepend_file` در تمام PHPهای نصب، یا ناتوانی در بستن مستقل ورودی و توقف نویسندگان، تمرین ارتقا را متوقف کنید. قفل محلی بین چند میزبان یا اتصال مستقیم پایگاه مشترک نیست. امکان تازه‌سازی همهٔ کارگرهای PHP یا OPcache و زمان بازیابی را پیش از شروع تمرین بررسی کنید.

## ترتیب واحد ارتقا در staging مصنوعی

1. هویت فایل و ساختار مبدأ را طبق پیش‌بررسی احراز کنید. مبنای پین‌شده `524a0140025bd92a76c64ba34651e46f20bbbdb0` است. فایل‌های SQL تاریخی این مبنا را روی نصب موجود دوباره اجرا نکنید.
2. SHA-256 هر سه ZIP را از مرجع مورد اعتماد با `sha256sum -c SHA256SUMS` تطبیق دهید. `source_commit` هر سه بسته و SHA وابستگی MIGRATION در متادیتای UPDATE باید یک مجموعهٔ سازگار را نشان دهند. بسته‌ها را خارج وب‌روت استخراج کنید.
3. ورودی وب را مستقل از PHP برای همهٔ گره‌ها ببندید. cron، worker و نویسنده‌های مستقل پایگاه را متوقف کنید.
4. پایان درخواست‌های جاری و نبود نویسندهٔ فعال را احراز کنید. ارسال درخواست جدید اینترنتی باید همچنان مسدود بماند.
5. `auto_prepend_file` را برای تمام PHPهای همین نصب به `$MIG/att001_admission.php` تنظیم کنید. وب‌روت باید همان مسیر قطعی `APP` باشد. عبور درخواست آزمایشی محلی از پل را در مسیر کنترل‌شده احراز کنید. bridge در بستهٔ MIGRATION است و بیرون وب‌روت می‌ماند.
6. با UID سرویس، نگهداری مشترک را آغاز کنید. موفقیت `begin` تخلیهٔ درخواست‌های پذیرفته‌شده را تأیید می‌کند.
7. در پوشهٔ خالی `0700` خارج وب‌روت checkpoint بگیرید. موفقیت `checkpoint` مهرکردن و اعتبارسنجی آرشیو فایل و نسخهٔ رمزگذاری‌شدهٔ پایگاه را تأیید می‌کند. پوشه و فایل اثبات را خصوصی نگه دارید.
8. مهاجرت را از همان بسته و checkpoint اجرا کنید. SQL فقط در MIGRATION است. `apply` ساختار ناشناخته را رد می‌کند.
9. فایل‌های زمان اجرای UPDATE را از فهرست `PACKAGE-MANIFEST.json` به محل متناظر کپی کنید. هش فایل‌های زمان اجرا در `runtime-sha256.json` همراه MIGRATION است. تنظیم خصوصی، آپلودها و حفاظت اختصاصی میزبان را حفظ کنید. متادیتا را خارج وب‌روت نگه دارید.
10. اثرانگشت مقصد را با فرمان خواندنی و هش فایل‌ها را با manifest مقصد تطبیق دهید. فرمان مرحلهٔ بعد هر دو را دوباره بررسی می‌کند.
11. `activate` را اجرا کنید. این فرمان پس از موفقیت بررسی، نشانگر مشترک را برمی‌دارد. ورودی وب هنوز بسته بماند.
12. `auto_prepend_file` موقت را از همهٔ PHPهای نصب بردارید.
13. کارگرهای PHP یا OPcache را تازه‌سازی و اجرای کد مقصد را در مسیر کنترل‌شده احراز کنید.
14. پس از تأیید نتیجه، ورودی را عمداً باز کنید و وظایف متوقف‌شده را طبق برنامهٔ staging بازگردانید.
15. ورود تازهٔ مدیر، دبیر و هنرجو، حفظ بارگذاری، حضور جاری و تاریخی، گزارش جلسه به تفکیک کلاس و درس و زنگ، و برابری ماندهٔ مالی را بررسی کنید.

```sh
php "$MIG/att001_migrate.php" begin "$APP"
php "$MIG/att001_migrate.php" checkpoint "$APP" "$CHECKPOINT"
php "$MIG/att001_migrate.php" apply "$APP" "$CHECKPOINT"
# پس از مراحل نصب فایل و تطبیق مقصد
php "$MIG/att001_migrate.php" activate "$APP" "$CHECKPOINT"
```

## بازیابی پس از شکست

ورودی و نویسندگان را بسته نگه دارید. خروج فرایند، اتمام DDL و گذشت زمان مجوز بازگشایی ایجاد نمی‌کنند. checkpoint معتبر را حفظ کنید. ادامهٔ `apply` فقط از پیشوند شناخته‌شده و در همان محیط مصنوعی قابل بررسی است. اگر checkpoint کامل نیست یا ساختار یا هویت فایل‌ها نامعلوم است، تعمیر دستی در حالت بسته لازم است.

برای بازگشت، فایل‌های مبدأ را دقیقاً از `files.zip` به مسیر اصلی بازگردانید. وضعیت و مجوز تنظیمات خصوصی، آپلودها و حفاظت‌ها را کنترل کنید. ساختار دقیق مبدأ را در پایگاه بازیابی مصنوعی همان نصب بازسازی و با اثرانگشت مبدأ تطبیق دهید. سپس با همان UID و checkpoint اجرا کنید.

```sh
php "$MIG/att001_migrate.php" recover "$APP" "$CHECKPOINT"
```

این فرمان برابری فایل‌ها و ساختار مبدأ را پیش از بازیابی و برابری ردیف‌های پایدار را پس از آن کنترل می‌کند. نشست‌ها طبق OPS-002 باطل می‌شوند. بعد از موفقیت، پل را بردارید، کارگرهای PHP را تازه‌سازی کنید، در مسیر کنترل‌شده ورود تازه و دادهٔ مورد انتظار را بررسی کنید و سپس ورودی را صریح باز کنید. شکست هر بررسی، سرویس را در وضعیت بسته نگه می‌دارد.

## نخستین استفاده از حضور گذشته

مدیر تاریخ آغاز سال را از تقویم مدرسه احراز می‌کند، کلاس‌ها و بازه‌ها را برمی‌گزیند، پیش‌نمایش برنامه و فهرست را با شواهد تطبیق می‌دهد و فقط بازه‌های تأییدشده را گروهی ثبت می‌کند. تعطیلی یا لغو با مرجع مستند ثبت می‌شود. دبیر از برنامهٔ هفتگی و انتخاب تاریخ شمسی به هفتهٔ قبلی یا هفتهٔ آغاز سال می‌رود، زنگ تأییدشده را باز می‌کند، حضور را ثبت یا اصلاح می‌کند و وضعیت ذخیرهٔ همان جلسه را می‌بیند. موارد بدون مدرک برای بررسی مدیر باقی می‌مانند. [راهنمای مدیر](ATTENDANCE_HISTORY_ADMIN_FA.md) · [راهنمای دبیر](ATTENDANCE_TEACHER_FA.md)
