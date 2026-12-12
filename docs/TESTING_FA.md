# راهنمای آزمون سامانه

از ریشهٔ مخزن یا با مسیر مطلق ابزار اجرا کنید. PHP CLI نسخهٔ ۸٫۱ به بالا لازم است. ماتریس الزامی PHP 8.1 و PHP 8.4 با MariaDB 10.11 است. PHP 8.1 برای سازگاری قدیمی باقی می‌ماند. هدف عملیاتی PHP 8.4 وصله‌شدهٔ ۶۴بیتی است. برای نظارت بر فرایندها از Linux، افزونه‌های `pcntl` و `posix`، تابع `proc_open` و یک مسیر موقت خصوصی و قابل‌نوشتن بیرون checkout استفاده کنید. Git برای lint و بازیابی fixture لازم است. نسخهٔ عادی PHP را با `openssl`، `zlib`، `filter`، `ctype` و `pdo` اجرا کنید. اجرای یکپارچه به `pdo_mysql`، `session`، `mbstring`، `zip`، `simplexml`، stream و HTTP loopback نیاز دارد.

## آزمون‌های بدون دیتابیس

```bash
php tools/test_runner.php list
php tools/test_runner.php quick --json=/tmp/school-quick.json
php tools/test_runner.php v79_scope_unit
php tools/test_runner.php lint
php tools/test_runner.php runner-self-test
```

`quick` شامل ۳۲ آزمون مستقل از جمله `sec002_export_unit`، lint فایل‌های PHP، خودآزمایی runner و رگرسیون Python بسته‌ساز است. فایل جدید PHP ثبت‌شده یا ignore نشده نیز در lint بررسی می‌شود. `config/config.php` از ورودی lint خارج است. انتخاب پیش‌فرض `quick` است.

## آزمون یکپارچه با MariaDB دورریختنی

برای launcher به Bash، Docker محلی، Git، OpenSSL CLI و ابزارهای GNU `sha256sum` و `timeout` نیاز است. Docker باید امکان اجرای کانتینر و انتشار پورت روی loopback را داشته باشد. دستورها حساب، دیتابیس و تنظیمات موقت تولید می‌کنند. کانتینر تازه در `tmpfs` راه می‌افتد و تنها روی یک پورت تصادفی `127.0.0.1` منتشر می‌شود.

```bash
git fetch --no-tags origin 0c9ff35bd439757f2727d4d5fb6f5c745d9d6a01
QA_PHP_BIN=php8.1 ./tools/qa_disposable.sh full --json=/tmp/school-full-81.json
QA_PHP_BIN=php8.4 ./tools/qa_disposable.sh full --json=/tmp/school-full-84.json
./tools/qa_disposable.sh integration
./tools/qa_disposable.sh staging-smoke
./tools/qa_disposable.sh student_staging_smoke
```

`QA_PHP_BIN` نام یا مسیر یک فایل اجرایی است. پیش‌فرض `php` است. Runner و فرایندهای داخلی همان باینری را به‌کار می‌برند. با `--json=-` گزارش JSON به stdout و خلاصه به stderr می‌رود. مسیر والد فایل گزارش باید موجود و قابل‌نوشتن باشد. `--verbose` خروجی خام فرایندهای آزمون را فقط برای اشکال‌زدایی محلی نمایش می‌دهد.

`integration` پنج کار STAB-001، SEC-001، SEC-001-R1، DATA-001 و `sec002_export_http` را اجرا می‌کند. اجرای کامل STAB سه smoke را هم در webroot مصنوعی اجرا می‌کند. آزمون SEC-002 در یک webroot با فهرست مجاز، ZIP و CSV دانلودشده را تجزیه می‌کند و مجوزها، پاک‌سازی فایل‌ها، سقف خروجی و ممیزی را می‌سنجد. `staging-smoke` فقط سه smoke را با دیتابیس تازه برای هر آزمون اجرا می‌کند. `full` مجموعه‌های `quick` و `integration` را یک بار اجرا می‌کند. اجرای مستقیم فایل‌های قدیمی همچنان از رابط قبلی آن‌ها استفاده می‌کند. برای خودکارسازی از launcher استفاده کنید تا هیچ smoke به تنظیمات نصب محلی دسترسی پیدا نکند.

## خواندن نتیجه

| وضعیت | معنی |
| --- | --- |
| `PASS` | فرایند با کد صفر و علامت ساختاری پایان آزمون تمام شده است. |
| `FAIL` | شکست آزمون، خروج غیرصفر، خروج زودهنگام، سیگنال، timeout یا اشکال در راه‌اندازی فرایند. |
| `BLOCKED` | پیش‌نیاز یا fixture در دسترس نیست یا پیش‌بررسی دیتابیس ناموفق بوده است. |
| `NOT RUN` | فایل آزمون موجود یا معتبر نیست، یا اجرای انتخاب‌شده قبل از آن متوقف شده است. |
| `SKIP` | آزمون با کد رزروشدهٔ ۷۷ انصراف صریح داده است. برای کار اجباری دروازهٔ کیفیت شکست می‌خورد. |

کد خروج runner برای موفقیت ۰، برای رد دروازهٔ کیفیت ۱ و برای خطای فرمان یا زیرساخت runner برابر ۲ است. فایل JSON نسخهٔ قالب، نام مجموعه، نسخه‌های PHP و MariaDB، زمان، نتیجهٔ کلی، شمار وضعیت‌ها و ردیف هر کار را دارد. پوشش smoke در فیلد `covers` ردیف STAB مشخص شده است. گزارش فقط نتیجه‌های ساختاری دارد. launcher پس از پاک‌سازی، گزارش را منتشر می‌کند. در صورت شکست پاک‌سازی، گزارشی با `passed: false`، `launcher_error: cleanup_failed` و `original_exit_code` منتشر می‌شود. در CLI، شکست قبلی حفظ می‌شود و موفقیت قبلی به خروج ۲ تبدیل می‌شود.

## رفع اشکال و پاک‌سازی

- `php_extensions_missing` را با `php -m` برای همان باینری بررسی کنید. `runner_process_support_missing` به قابلیت‌های Linux، POSIX، PCNTL یا `proc_open` مربوط است.
- برای `historical_schema_unavailable` شیء Git تأییدشده را با دستور fetch بالا دریافت کنید. checkout تک‌شاخه یا shallow ممکن است شیء را نداشته باشد.
- `database_configuration_missing` در اجرای مستقیم runner برای آزمون DB یعنی باید launcher را اجرا کنید. `database_configuration_unsafe`، `database_unavailable` و `database_identity_unverified` به ترتیب تنظیمات نامعتبر، اتصال ناموفق و هویت تأییدنشده را مشخص می‌کنند. `database_preflight_timeout` یعنی پیش‌بررسی کامل اتصال و marker در مهلت سه‌ثانیه‌ای تمام نشده است.
- launcher حساب، marker و اسکیمای فضای نام همان اجرا را در خروج عادی یا سیگنال قابل‌رسیدگی پاک می‌کند. کانتینر متعلق به launcher هم حذف می‌شود. سرویس قرضی در اختیار مالک سرویس می‌ماند. پس از `SIGKILL` یا توقف Docker، با `docker ps -a --filter label=org.school.qa=qa001` شناسهٔ کانتینر متعلق به همان اجرا را پیدا و تأیید کنید. اگر کانتینر متعلق به launcher بوده، فقط همان را با `docker rm -fv <container-id>` بردارید. برای سرویس قرضی، مالک سرویس باید پیش از حذف هر حساب یا schema فضای نام همان اجرا را تأیید کند. فقط پوشهٔ موقت همان اجرا را پس از پایان فرایندها از `TMPDIR` بردارید.
- برای افزودن آزمون، فایل و پیش‌نیاز آن را در `tools/qa/inventory.php` ثبت کنید. آزمون موفق باید به انتهای فایل برسد و assertion شکست‌خورده باید خطای غیرصفر ایجاد کند. برای آزمون DB از دادهٔ مصنوعی، مسیرهای موقت و الگوی allowlist موجود استفاده کنید. اگر مجموعه‌ای آزمون را درون خود اجرا می‌کند، عضو تکراری به همان suite اضافه نکنید.

[گزارش QA-001، موجودی آزمون‌ها و ماتریس اجرای واقعی](codex/QA-001.md)


## رگرسیون زیرساخت و سیاست CI

```bash
python3 tests/qa/ci_trigger.py
QA_PHP_BIN=php8.4 ./tests/qa/r1.sh
```

آزمون هدفمند Bash به Docker محلی و `rg` نیاز دارد و سرویس مصنوعی خودش را ایجاد و جمع می‌کند. گزینه‌های `cleanup` و `timeout` زیرمجموعهٔ رگرسیون را اجرا می‌کنند.

push فقط روی شاخه‌های صریحاً مصوب در `on.push.branches` اجرا می‌شود. این فهرست شامل `fix/personnel-integrity-a3`، `chore/qa-infrastructure-a4`، `fix/security-export-a5`، `feat/release-builder-a6` و `fix/backup-recovery-a7` است. مقصدهای مصوب PR برابر `chore/qa-infrastructure-a4`، `fix/security-export-a5` و `feat/release-builder-a6` هستند. هنگام تصویب شاخهٔ توسعهٔ بعدی، سیاست PR و push را با مورد مناسب در `tests/qa/ci_trigger.py` بازبینی کنید. workflow هم push و هم PR به شاخهٔ پایه را برای بازبینی دو revision متفاوت نگه می‌دارد. [گزارش QA-001-R1](codex/QA-001-R1.md) · [گزارش SEC-002](codex/SEC-002.md)


## رگرسیون بسته‌سازی REL-001

آزمون `release-builder` در `quick` و `full` از Git و Python 3.10+ استفاده می‌کند و مخزن و ZIPهای مصنوعی را در مسیر موقت می‌سازد. `quick` اکنون ۳۵ کار و `full` چهل کار دارد. برای rehearsal جداگانه از ZIPهای نامزد تأییدشده استفاده کنید.

```bash
QA_PHP_BIN=php8.4 ./tests/qa/release_rehearsal.sh FULL.zip UPDATE.zip SOURCE_SHA CANDIDATE_TREE_SHA
```

این فرمان محیط MariaDB دورریختنی را از launcher موجود می‌گیرد و آزمایش را روی بایت‌های استخراج‌شدهٔ بسته اجرا می‌کند. [راهنمای ساخت](RELEASE_ENGINEERING_FA.md)

آزمون‌های `ops002_transfer` و `ops002_recovery_http` در مجموعهٔ کامل قرار دارند و با launcher دورریختنی اجرا می‌شوند. rehearsal بستهٔ REL در حضور کد OPS-002، شکست UPDATE و بازیابی از checkpoint پس از تخلیهٔ درخواست‌ها را هم می‌آزماید. [عملیات پشتیبان‌گیری](BACKUP_RESTORE_FA.md) · [رویهٔ بازیابی](DISASTER_RECOVERY_FA.md)

رگرسیون OPS-002-R1 زیر همان دو کار اجباری OPS اجرا می‌شود. فرایندهای مستقل سقف‌های حافظه را اعمال می‌کنند. آزمون بسته‌ساز نیز راهنماهای داخل ZIP و پیوندهای نسبی را بررسی می‌کند. شمار کارهای اجباری ۴۲ است.

پیش‌بررسی `sec002_export_http` در مسیر خصوصی fixture، حداقل ۲۸ MiB فضای آزاد و ایجاد، نوشتن، flush و پاک‌سازی فایل شاهد را بررسی می‌کند. این بودجه مختص هم‌زیستی CSV و ZIP و فایل‌های همان آزمون است. در صورت کمبود ظرفیت یا مسیر غیرقابل نوشتن، گزارش JSON نتیجهٔ `BLOCKED` و دلیل ثابت می‌دهد. خطای زیرساخت Docker پیش از شروع آزمون نیز خروج غیرصفر دارد. در شکست assertion انتخاب ستون، رکورد محدود `SEC002_REJECTION` حتی بدون `--verbose` روی stderr می‌آید و هیچ بدنه یا هدر خامی را ثبت نمی‌کند. [شواهد OPS-002-R2](codex/OPS-002-R2.md)

## رگرسیون FIN-001-R1

`./tools/qa_disposable.sh fin001_integrity --verbose` از همان کار الزامی FIN-001 استفاده می‌کند. کنترل‌های قبلی دفتر کل، قفل‌ها، سقف تخصیص و بازیابی در کنار سیاست دومدیر، تأیید مجدد تک‌مدیر، تغییر هم‌زمان سیاست، صدور موردی، سوابق انتقال و آزمون HTTP اجرا می‌شوند. کنترل‌های جدید زیرمجموعهٔ همان کار در هر ماتریس‌اند. از staging یک‌بارمصرف و دادهٔ مصنوعی استفاده کنید.

## رگرسیون FIN-001-R2

کار الزامی `fin001_integrity` شامل ۱۸۴ بررسی پذیرفته‌شده و رگرسیون‌های R2 است. این آزمون، صدور تاریخی و شاهد فعالیت، فساد زنجیرهٔ سیاست، مقادیر رسید پس از استرداد، جمع دقیق صفحه و دلیل Unicode را با دادهٔ مصنوعی و مسیرهای HTTP بررسی می‌کند. کنترل‌های مالی و سناریوهای هم‌زمانی در همان کار شمارش می‌شوند.

## ATT-001 و ATT-002

`attendance_report` گزارش و محرمانگی CSV را از روی پاسخ واقعی HTTP می‌سنجد. `attendance_history` شواهد برنامه و عضویت، مسیر دبیر، تاریخ واقعی ورود، وقفهٔ مهاجرت و اعتبارسنجی بکاپ را در DB مصنوعی می‌سنجد. rehearsal بستهٔ دارای ATT-001 به آرشیو جداگانهٔ مهاجرت در کنار FULL و UPDATE نیاز دارد.
