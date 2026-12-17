# راهنمای مهندسی و ساخت بسته

**INTERNAL RELEASE CANDIDATE — NOT APPROVED FOR PRODUCTION**

## ورودی و فرمان‌ها

سازندهٔ `tools/build_release.py` Git و Python 3.10+ با zlib می‌خواهد و فایل‌ها را از blob و tree دقیق Git می‌خواند. نامزد داخلی جاری `7.13.0` است. نمونه‌های تاریخی بخش بعد مربوط به خط مبنای پیش از ATT-001 و SEC-002 با شناسهٔ `51bf0ae2e8d4219a79e6efc21cabd43c79f4257c` هستند. منشأ UPDATE نامزد جاری `8720361b75131189f0542a9572d96a4072dd3ea8` است.

```bash
source=51bf0ae2e8d4219a79e6efc21cabd43c79f4257c
base=524a0140025bd92a76c64ba34651e46f20bbbdb0
python3 tools/build_release.py inventory --type full --source "$source" --expect-version 7.11.4.4
python3 tools/build_release.py build --type full --source "$source" --expect-version 7.11.4.4 --output-dir /tmp/school-full-build
python3 tools/build_release.py build --type update --source "$source" --base "$base" --expect-version 7.11.4.4 --output-dir /tmp/school-update-build
python3 tools/build_release.py validate --type update --source "$source" --base "$base" --expect-version 7.11.4.4 --archive /tmp/school-update-build/*.zip --extract-to /tmp/school-update-inspection
(cd /tmp/school-update-build && sha256sum -c -- *.sha256)
```

خروجی باید پوشه‌ای تازه، خارج checkout باشد که پوشهٔ والد آن از قبل موجود باشد. حفظ خروجی قبلی و کد خروج غیرصفر در خطا بخشی از قرارداد است. `validate` CRC و SHA-256 اعضا، مسیرها، metadata و برابری کل ZIP با نسخهٔ حاصل از Git را می‌سنجد. `--extract-to` فقط پس از اعتبارسنجی در مقصد تازه فایل می‌نویسد. برای یک بستهٔ منتشرشده و تأییدشده، هنگام فراخوانی `validate` مقدار `--expected-sha256 "$trusted_sha256"` را وارد کنید. مقدار ۶۴رقمی SHA-256 را از مرجع مستقل و مورد اعتماد بگیرید. hash به‌تنهایی اصالت ناشر را اثبات نمی‌کند.

## Snapshot نامزد محلی

یک index و مخزن اشیای جداگانه بیرون checkout بسازید. با `GIT_INDEX_FILE` و `GIT_OBJECT_DIRECTORY` آن‌ها را مشخص کنید و مسیر اشیای مخزن فعلی را در `GIT_ALTERNATE_OBJECT_DIRECTORIES` بگذارید. سپس `git read-tree "$source"`، `git add -- <مسیرهای صریحاً تأییدشده>` و `git write-tree` را در همان محیط اجرا کنید. فایل‌های انتخابی را با `git diff --cached --name-status "$source"` بازبینی کنید. هیچ index اصلی یا کامیتی تغییر نمی‌کند.

SHA tree را با `--candidate-tree` به هر دو فرمان `build` و `validate` بدهید و `--source` را روی مبنای نامزد نگه دارید. برای بازسازی، object store نامزد را حفظ کنید. metadata نوع `candidate-tree`، tree، SHA والد و SHA-256 موجودی کامل Git شامل مسیر، mode و شناسهٔ هر blob را ثبت می‌کند. `source_commit` برای فایل‌های نامزد مقدار ندارد. manifest هش SHA-256 بایت‌های واقعی هر عضو بسته را دارد.

## محتوا

| گروه | FULL | UPDATE |
| --- | --- | --- |
| مسیرهای اجرا، کد PHP، دارایی‌ها، فونت‌ها و قالب‌های دانلود | همهٔ مسیرهای مصوب در `tools/release/runtime-files.txt` | فقط فایل‌های تازه یا دارای اختلاف محتوایی با مبنای مشخص |
| فایل‌های محافظ `.htaccess` در ریشه، config، includes، database و docs | شامل می‌شود | اگر تغییر داشته باشد برای بررسی دستی گزارش می‌شود |
| `config/config.example.php`، `create_admin.php`، helper نصب، schema تازه و راهنمای نصب | شامل می‌شود | خارج بسته |
| راهنمای ارتقا | راهنمای نصب برای این نوع بسته مرجع است | در صورت حضور راهنمای REL در revision نامزد، همراه بسته |
| دو راهنمای پشتیبان و بازیابی بحران | همراه بستهٔ دارای OPS-002 | همراه بستهٔ دارای OPS-002 |
| SQL تاریخی و verify، manifestهای قدیمی، builderهای تاریخی، تست‌ها و GitHub Actions | خارج بسته | خارج بسته |
| تنظیمات واقعی، env، رمز، کلید، آپلود، log، ZIP تاریخی و dump | خارج بسته | خارج بسته |

قالب‌های دانلود CSV و XLSX با سرستون‌های مصوب همان برنامه و بدون ردیف نمونه ساخته می‌شوند. بازبینی checksum فایل‌های ورودی شناخته‌شده، تغییر بی‌سروصدای قرارداد قالب و config نمونه را متوقف می‌کند. برای UPDATE از مبنای تاریخی مشخص، تغییر سه قالب خام تاریخی به نسخهٔ بدون رکورد، جزو تغییرات مصوب بسته است. PHPها و دارایی‌های دیگر عین بایت‌های Git هستند. وابستگی‌های مستقیم PHP با مسیر ثابت و فایل‌های الزامی بررسی می‌شوند. وجود `config/config.php` خصوصیِ خود نصب، پیش‌نیاز اجرای برنامه است.

سازنده و اعتبارسنج کل درخت Git هدف و در UPDATE کل درخت مبنا را پیمایش می‌کنند. قواعد طبقه‌بندی در `tools/build_release.py` مسیرهای نصب، ارتقا، حفاظت وب، مستندات، توسعه و مسیرهای ممنوع را مشخص می‌کنند. هر مسیر باقی‌مانده، در هر عمق و با هر پسوند، باید در `tools/release/runtime-files.txt` صریحاً بازبینی و ثبت شود. مسیر طبقه‌بندی‌نشده ساخت و اعتبارسنجی را با ذکر نام فایل متوقف می‌کند. درج مسیر خصوصی یا توسعه در فهرست زمان اجرا خطاست. فایل‌های محافظ مخفیِ مصوب در FULL حفظ می‌شوند.

FULL فایل `database/schema.sql` را فقط برای نصب تازه همراه دارد. پس از نصب مدیر، کلید راه‌اندازی را خالی و `create_admin.php` را از وب‌روت حذف یا دسترسی آن را قطع کنید. روی هاست اشتراکی PHP 8.4 وصله‌شدهٔ ۶۴بیتی، `pdo_mysql`، HTTPS، نشست قابل‌نوشتن و اجرای واقعی قواعد محافظ وب را بررسی کنید. PHP 8.1 در QA برای سازگاری قدیمی باقی می‌ماند. برای XLSX، `zip` و `simplexml` لازم‌اند. پیاده‌سازی Apache در ZIP حاضر است، اما فعال‌بودن AllowOverride و قواعد Nginx یا PHP-FPM باید روی staging همان هاست بررسی شود. [راهنمای نصب](INSTALL_FA.md) · [راهنمای ارتقا](UPGRADE_FA.md)

## قابلیت بازتولید و بررسی پذیرش

ZIP تک‌دیسکی استاندارد به ترتیب واژه‌نامه‌ای، با زمان ثابت ۱۹۸۰-۰۱-۰۱، mode فایل `0644` و DEFLATE سطح ۹ نوشته می‌شود. اعتبارسنج پس از تطبیق manifest و محتوای فایل‌ها، ZIP را دوباره از محتوای مصوب می‌سازد و تمام بایت‌ها را از اولین سرآیند محلی تا رکورد پایانی مقایسه می‌کند. دادهٔ پیشوند و پسوند، ZIP64، آرشیو چنددیسکی، رمزگذاری، comment، extra field، data descriptor، ورودی مستقل پوشه و تغییر در سرآیند یا فشرده‌سازی خارج قراردادند. مسیر ناامن، عضو تکراری و تداخل بزرگ و کوچک پیش از استخراج رد می‌شوند. سقف هر عضو ۱۶ MiB و سقف ZIP و مجموع دادهٔ بازشده ۱۲۸ MiB است.

تطبیق بایت‌به‌بایت به همان سازنده، Python و zlib و ورودی‌های یکسان وابسته است. manifest همهٔ اعضا به‌جز خود manifest را پوشش می‌دهد. فایل `.sha256` هش ZIP کامل و `VALIDATION.json` اندازه، inventory، نسخه‌های محیط ساخت و هش ZIP را ثبت می‌کنند.

قبل از پذیرش، آزمون‌های سازنده، QA کامل روی ماتریس PHP/MariaDB و نصب و ارتقا با همان ZIPهای بازبینی‌شده اجرا شوند. دو سازندهٔ تاریخی `tools/build_integrated_release.py` و `tools/build_full_from_zip.py` برای بازسازی فرایند قدیمی 7.10.1/7.11.4 نگهداری می‌شوند. [گزارش REL-001](codex/REL-001.md) · [گزارش REL-001-R1](codex/REL-001-R1.md)

## ساخت نامزد داخلی 7.13.0 از کامیت

```sh
python3 tools/build_release.py build --type full --source "$COMMIT" --expect-version 7.13.0 --output-dir "$OUTPUT/full"
python3 tools/build_release.py build --type update --source "$COMMIT" --base 8720361b75131189f0542a9572d96a4072dd3ea8 --expect-version 7.13.0 --output-dir "$OUTPUT/update"
```

`COMMIT` باید SHA کامل نسخه باشد. ساخت UPDATE، ZIP جداگانهٔ MIGRATION را هم تولید و به هش آن متصل می‌کند. سه ZIP را در دو ساخت مستقل مقایسه کنید و هویت کامیت و ساختار را از متادیتا احراز کنید. برای ارزیابی داخلی از ترتیب واحد و شروط توقف استفاده کنید. [راهنمای نامزد](DEPLOYMENT_7.13.0_FA.md)

پیش از کامیت، در هر دو فرمان `--candidate-tree "$TREE"` را همراه با شناسهٔ کامیت والد در `--source` بدهید. متادیتا در این حالت فقط درخت را به‌عنوان نامزد ثبت می‌کند. بازسازی از کامیت جدید به تطبیق مجدد هش و آزمون نیاز دارد. در هر دو کار CI تمرین کامل نصب، بازگشت، ارتقا و فعال‌سازی روی سه آرشیو الزامی است. خروجی بسته‌ها در CI منتشر نمی‌شود.
