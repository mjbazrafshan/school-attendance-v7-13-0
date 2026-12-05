# DATA-001-R1 — تصحیح قرارداد active و بازبینی نهایی

## مبنا و دامنه

مخزن `mjbazrafshan/school-attendance-v7-10-1`، شاخه `fix/personnel-integrity-a3`، HEAD و مبنا `54cdd8006f8f78daadbea25f54dc43258f20aa88` و APP_VERSION برابر `7.11.4.4` است. تغییرات DATA-001 پیشین هنوز محلی و تأییدنشده برای commit هستند. این مرحله فقط قرارداد active را اصلاح می‌کند و سپس کل diff را فقط‌خواندنی بازبینی می‌کند. هیچ schema، migration، dependency برنامه، نسخه یا manifest تاریخی تغییر نمی‌کند.

## اختلاف و تصمیم مالک

در گزارش اولیه DATA-001، سلول active موجود ولی خالی، با تکیه بر parser قدیمی معادل فعال توصیف شده بود. این برداشت برای حساب موجود با تصمیم مالک منطبق نبود و می‌توانست حساب غیرفعال را فعال و نسل نشست را بی‌دلیل افزایش دهد. مالک در DATA-001-R1 صریحاً حفظ وضعیت برای سلول خالی را الزامی کرد.

| ورودی active | حساب موجود | حساب جدید |
|---|---|---|
| ستون غایب | حفظ وضعیت و نسل نشست | پیش‌فرض قبلی: فعال |
| سلول خالی یا فقط فاصله | حفظ وضعیت و نسل نشست | پیش‌فرض قبلی: فعال |
| مقدار معتبر صریح | اعمال وضعیت خواسته‌شده | اعمال وضعیت خواسته‌شده |
| مقدار معتبر برابر وضعیت فعلی | بدون افزایش نسل صرفاً بابت active | همان مقدار صریح |
| مقدار نامعتبر صریح | رد و rollback کل ردیف | رد ردیف بدون حساب ناقص |

مجموعه مقادیر صریح parser تغییر نکرده است: 1/بله/فعال/yes/true و 0/خیر/غیرفعال/no/false، با همان تبدیل ارقام، lowercase و trim موجود. مقادیری مثل on/off/enabled/disabled معتبر نشده‌اند. افزایش نسل مستقل ناشی از reset رمز همچنان انجام می‌شود؛ حفظ active نباید آن را حذف کند.

## پیاده‌سازی

`import_cell` پیشین، مقدار غایب را رشته خالی و whitespace را با همان trim قبلی خالی می‌کند. هر دو مسیر واردکننده اکنون مقدار خالی یا فقط whitespace را به درخواست nullable تبدیل می‌کنند؛ تشخیص blank در همین فیلد شامل separatorهای Unicode مانند NBSP/EM SPACE نیز هست. trim و normalization سایر فیلدها و parser مقادیر صریح تغییر نکرده‌اند. برای حساب موجود فقط مقدار غیرNULL به `personnel_password_set_active` ارسال می‌شود. حساب تازه از `active ?? 1` استفاده می‌کند. سرویس SEC مقدار برابر را زیر قفل بدون افزایش نسل می‌پذیرد و تغییر واقعی را با ابطال نشست اعمال می‌کند؛ خود سرویس SEC و parser مقادیر صریح تغییر نکرده‌اند.

فایل‌های اصلاح‌شده نسبت به پایان DATA-001:

- `admin/import.php`: مسیر ساده و متن راهنمای قرارداد.
- `includes/personnel_import.php`: مسیر جامع.
- `tests/data001_personnel.php`: تست‌های دائمی active و اجرای متمرکز `--active-only=teachers` یا `--active-only=personnel`.
- `docs/codex/DATA-001.md`: تصحیح تصمیم مالک؛ نتایج قبلی به‌وضوح تاریخی علامت‌گذاری شدند.
- `docs/codex/DATA-001-R1.md`: همین گزارش.

سایر تغییرات DATA-001 بدون تغییر اضافی حفظ می‌شوند؛ مجموعه کامل نسبت به HEAD شامل ۹ فایل است.

## تست دائمی و کیفیت شواهد

تست جدید از HTTP واقعی import، CSV/XLSX و snapshot رکوردهای users، personnel_profiles، personnel_workdays، personnel_password_state، personnel_password_events و personnel_attendance استفاده می‌کند. هر دو وضعیت اولیه ۰ و ۱ با نسل غیرپیش‌فرض ۷ پوشش داده می‌شوند. missing، empty، whitespace معمول و Unicode و explicit unchanged مستقل‌اند و هیچ رمز جدیدی در تست حفظ وضعیت ارسال نمی‌شود. هر ردیف پذیرفته‌شده، first_name را به مقدار مشخص تازه تغییر می‌دهد تا رد شدن اشتباه ردیف نتواند صرفاً با ثابت ماندن snapshot تست را موفق کند؛ سایر رکوردها باید دقیقاً ثابت بمانند و فقط timestamp خودکار users برای این ویرایش مجاز مستثناست. تست invalid، تمام ورودی‌های دیگر را معتبر نگه می‌دارد و پیام دقیق اعتبارسنجی active و ثابت‌ماندن snapshot را می‌سنجد؛ ردیف معتبر مجاور نیز باید commit شود.

reset معتبر همراه وضعیت صریح بدون تغییر، فقط یک افزایش نسل و یک audit دارد و forced-change را فعال می‌کند. سپس سلول خالی این وضعیت رمز را حفظ می‌کند. تغییر واقعی active فقط یک نسل دیگر اضافه می‌کند و hash، flag و audit رمز را تغییر نمی‌دهد. نشست واقعی HTTP پس از empty/unchanged معتبر می‌ماند؛ deactivation آن را رد می‌کند و reactivation نشست لغوشده را زنده نمی‌کند. حساب‌های جدید پیش‌فرض/صریح و invalid با همسایه معتبر نیز پوشش داده می‌شوند.

۱۸۱ بررسی جدید به ۱۴۵ بررسی DATA-001 افزوده شده است؛ اجرای کامل ۳۲۶ بررسی دارد. هر اجرای متمرکز یک نوع import، ۱۰۴ بررسی دارد. allowlist صریح، بررسی symlink/path، fixture ساختگی و finally پاک‌سازی قبلی حفظ شده‌اند. assertion شکست‌خورده exception و exit غیرصفر می‌دهد.

دستورهای بازاجرا، با کانفیگ خصوصی disposable خارج مخزن:

```sh
DATA001_TEST_CONFIG=/private/disposable.php php tests/data001_personnel.php
DATA001_TEST_CONFIG=/private/disposable.php php tests/data001_personnel.php --active-only=teachers
DATA001_TEST_CONFIG=/private/disposable.php php tests/data001_personnel.php --active-only=personnel
SEC001_R1_TEST_CONFIG=/private/disposable.php php tests/sec001_r1.php
SEC001_TEST_CONFIG=/private/disposable.php php tests/sec001_personnel.php
STAB001_TEST_CONFIG=/private/disposable.php php tests/stab001_installation.php
git diff --check
```

برای PHP wrapper از متغیرهای متناظر `*_PHP_BIN` استفاده شد. اجرای ۳۱ فایل مستقل و lint تمام PHPها نیز در هر runtime جداگانه انجام می‌شود. سه staging smoke داخل STAB اجرا می‌شوند؛ دوباره به تعداد assertionها اضافه نمی‌شوند.

## نتایج اجرای جدید و اثربخشی

تمام موارد جدول زیر **در همین R1 و پس از آخرین تغییر کد/تست دوباره اجرا شدند**؛ محیط واقعی PHP 8.1.34 و 8.4.28 شصت‌وچهاربیتی و MariaDB 10.11.20 بود.

| آزمون | PHP 8.1.34 | PHP 8.4.28 |
|---|---|---|
| DATA-001 کامل | PASS؛ ۳۲۶ بررسی، exit 0 | PASS؛ ۳۲۶ بررسی، exit 0 |
| active متمرکز هر مسیر import | PASS؛ هر مسیر ۱۰۴ بررسی | PASS؛ هر مسیر ۱۰۴ بررسی |
| SEC-001-R1 | PASS؛ ۳۹۴ بررسی | PASS؛ ۳۹۴ بررسی |
| SEC-001 | PASS؛ ۲۳۱ assertion | PASS؛ ۲۳۱ assertion |
| STAB-001 | PASS؛ ۸۵ بررسی | PASS؛ ۸۵ بررسی |
| ۳۱ فایل مستقل | PASS؛ هر ۳۱ فایل | PASS؛ هر ۳۱ فایل |
| سه staging smoke داخل STAB | PASS؛ student، v74، v75 | PASS؛ همان سه |
| syntax کل پروژه | PASS؛ ۱۶۰ PHP | PASS؛ ۱۶۰ PHP، صفر هشدار |
| شش رقابت DB و رقابت HTTP مدیر/import داخل DATA | PASS برای scheduleهای موجود | PASS برای scheduleهای موجود |
| fixture تکمیلی بازبینی: رقابت سمت/روزهای کاری | **FAIL؛ invariant نقض شد؛ exit 1** | **FAIL؛ همان نقض؛ exit 1** |

در هر دو runtime و برای هر دو مسیر ساده و جامع، در یک کپی مبتنی بر allowlist فقط guard active موجود به رفتار خالیِ قبلی تبدیل شد: baseline=0، نسخه نادرست=255 و restored=0. شکست دقیق در case حساب غیرفعال با سلول خالی CSV بود؛ اجرای صحیح متمرکز، هر دو CSV/XLSX را پوشش داد. بایت‌های فایل restore برابر اصل و کپی‌ها پس از اجرا حذف شدند. منبع دائمی هیچ‌گاه در این آزمایش تغییر نکرد. پس از تکمیل بازبینی، صفر DB و webroot موقت باقی بود؛ دو کانتینر مختص این مرحله و فایل‌های اتصال خصوصی نیز حذف شدند.

تست Unicode پیش از اصلاح طبقه‌بندی blank، با exit 255 و case unicode_whitespace شکست خورد؛ پس از اصلاح، ماتریس نهایی بالا PASS شد. بازگردانی upsert معیوب DATA-01 از مرحله اولیه قبلاً ثبت شده و در R1 دوباره اجرا نشده است؛ آن مدرک را نتیجه تازه نمی‌نامیم. PASS بودن مجموعه‌های دائمی به معنی رد یافته تازه رقابت workdays نیست.


گزارش DATA-001 شامل نتایج پیش از R1 است؛ این جدول فقط نتایج تازه این مرحله را ثبت می‌کند. تلاش‌های ابتدایی setup/test به کمبود فضای دیسک خوردند و نتیجه PASS محسوب نمی‌شوند؛ پس از پاک‌سازی فایل‌های build موقت همان کانتینر آزمایش، ماتریس از نو اجرا شد. هیچ فایل پروژه برای رفع مشکل محیط تغییر نکرد.

## بازبینی جداگانه فقط‌خواندنی

پس از پایان Phase A، کل diff tracked/untracked، سرویس جدید، تمام controllerهای تغییرکرده، تست‌ها و قراردادهای schema بررسی شدند. hash منبع برنامه و تست‌ها پیش و پس از این بازبینی یکسان بود. فقط اسناد این مرحله به‌روزرسانی شدند؛ fixture تشخیصی در work/ و DB کاملاً disposable قرار داشت.

| موضوع | نتیجه و شواهد |
|---|---|
| هویت/uniqueness | INSERT و UPDATE جدا و محدود به user_id؛ whitelist ستون‌ها؛ UNIQUE/FK و پیام امن 1062 حفظ؛ snapshot و رقابت کد تکراری PASS |
| optional/phone | patch فیلدهای غایب، حفظ position/manager/custom/source/history و phone verification در تست‌ها PASS؛ blank صریح طبق قرارداد همان فیلد |
| transaction | سرویس profile نیازمند transaction و فاقد commit؛ خطاهای پس از password/profile/workdays rollback و همسایه معتبر commit می‌شوند |
| مجوز و سازگاری | نقش teacher مقصد، مدیر اصلی برای import، محدودیت delegated و CSRF حفظ؛ ثبت‌نام و assignment visibility و SEC/STAB PASS |
| هم‌زمانی | scheduleهای موجود PASS؛ **schedule جدید روزهای کاری FAIL و مانع پذیرش کامل است** |
| کیفیت تست | allowlist و cleanup و خروجی غیرصفر PASS؛ شکاف assertion در دو رقابت profile/reset باقی است |

### RDATA-R1-01 — P2، اصلاح‌شده: قرارداد active خالی

مسیرها: admin/import.php:63 و includes/personnel_import.php:68. رفتار قبلی خالی→فعال برای حساب موجود حذف شد. ۱۸۱ بررسی تازه و mutation چهار حالت مسیر/runtime، اصلاح را تأیید کردند. vocabulary صریح و parser قبلی حفظ شده‌اند.

### RDATA-R1-02 — P2، باز: snapshot قدیمی می‌تواند سمت غیرتدریسی بدون روز کاری بسازد

مسیرهای مؤثر: includes/personnel_profile_service.php:18 و includes/personnel_import.php:100. lookup غیرقفل‌شونده username، read view را قبل از انتظار users می‌سازد. SELECT روزهای کاری پس از گرفتن قفل، consistent read غیرقفل‌شونده است و در REPEATABLE READ همچنان snapshot قبلی را می‌بیند.

بازتولید با helper واقعی و بدون تغییر برنامه، در هر دو PHP:

1. حساب اولیه سمت غیرتدریسی و روز کاری ۲ دارد.
2. تراکنش A با import جامع، سمت را دبیر و workdays صریح را خالی می‌کند؛ هنوز commit نشده است.
3. تراکنش B، همان حساب را با سمت غیرتدریسی و بدون ستون workdays وارد می‌کند؛ lookup اولیه اجرا و سپس انتظار واقعی روی users مشاهده می‌شود.
4. A commit می‌کند. B پروفایل جاری را زیر قفل می‌خواند، ولی validation روزها، روز ۲ را از snapshot قبلی می‌بیند؛ چون ستون workdays غایب است، روزی هم نمی‌نویسد.
5. B پذیرفته و commit می‌شود؛ نتیجه واقعی: title="Synthetic office" و workdays=0. این خلاف شرط حداقل یک روز سمت غیرتدریسی است.

نتیجه تشخیصی هر دو runtime: REPEATABLE-READ، real_lock_wait=true، accepted=true، confirmed_invariant_violation=true؛ بررسی invariant خروجی غیرصفر ۱ داد. این رفتار تأییدشده است، نه صرفاً احتمال نظری. fixture خارج مخزن review-workday-race.php از config disposable و schema تازه استفاده کرد و DB را در finally حذف کرد.

اصلاح پیشنهادی برای مجوز بعدی: روزهای مؤثر پس از قفل user با current/locking read خوانده شوند؛ ترتیب user→profile→workdays و مالکیت transaction حفظ شود. در این schedule، B بدون روز معتبر باید رد و کامل rollback شود، و نتیجه A باقی بماند. یک regression دائمی با همین دو اتصال/انتظار واقعی لازم است؛ schema یا global lock نیاز نیست. **در Phase B این اصلاح اجرا نشد.**

### RDATA-R1-03 — P3، باز: assertion ناقص در رقابت profile/reset

مسیر: tests/data001_personnel.php:263. دو حالت profile_reset و reset_profile فقط موفقیت عملیات، شمارش پروفایل، نسل و شمارش audit را بررسی می‌کنند. مقدار نهایی patch پروفایل در این شاخه assert نمی‌شود؛ شرط فعلی بین notes قبلی و مقدار مورد انتظار تمایز نمی‌گذارد. این یک شکاف قطعی در assertion است؛ از آن، خراب‌بودن اجرای فعلی همان دو schedule نتیجه گرفته نمی‌شود.

پیشنهاد: در profile_reset مقدار notes=First committed و در reset_profile مقدار personnel_code=SECOND_reset_profile و ثابت‌ماندن فیلدهای نامرتبط صریحاً بررسی شود؛ hash/flag و actor/action ممیزی نیز دقیق سنجیده شوند. اثربخشی این assertions در کپی disposable نشان داده شود. به‌علت فقط‌خواندنی بودن Phase B، تست دائمی تغییر نکرد.

یافته تازه P1 تأیید نشد. یافته P2 باز، مستقل از موفقیت اصلاح active، مانع READY FOR APPROVAL برای کل DATA-001 است.


## آمار و محدودیت‌ها

کل diff نسبت به HEAD: **9 فایل، 750 خط افزوده، 47 خط حذف‌شده**، شامل فایل‌های جدید untracked. فایل staged وجود ندارد؛ git diff --check موفق است. نسبت به پایان DATA-001، فقط دو مسیر import، تست DATA-001 و سند DATA-001 اصلاح و سند R1 اضافه شدند.

MySQL واقعی، PHP سی‌ودوبیتی و مرورگر تعاملی NOT RUN هستند؛ production عمداً استفاده نشده است. رقابت‌های دائمی مشخص‌شده پوشش داده می‌شوند، نه تمام ترتیب‌های ممکن هم‌زمانی. داده عملیاتی قدیمی بررسی یا ترمیم نشده است. deadlock/timeout احتمالی باید به rollback امن و درخواست مجدد منجر شود؛ retry یا قفل سراسری تازه اضافه نشده است.

- [x] قرارداد active برای هر دو import و CSV/XLSX، شامل whitespace Unicode، اصلاح و مستند شد.
- [x] unchanged به‌تنهایی نسل نمی‌افزاید؛ تغییر واقعی نشست را باطل می‌کند؛ reset مستقل حفظ است.
- [x] تست‌های دائمی و ماتریس تازه اجرا شدند؛ mutation رفتار قبلی را کشف کرد.
- [x] baseline، STAB/SEC، نسخه، schema، migration، manifest تاریخی و main حفظ شدند.
- [x] بازبینی Phase B منبع برنامه و تست‌ها را تغییر نداد؛ داده/کانفیگ واقعی استفاده نشد.
- [ ] RDATA-R1-02: current read روزها و regression رقابت باید با مجوز بعدی اصلاح شوند.
- [ ] RDATA-R1-03: assertion دقیق patch در رقابت profile/reset هنوز اضافه نشده است.
- [ ] پذیرش کامل DATA-001: به‌علت یافته P2 باز محقق نشده است.

**نتیجه نهایی: REQUEST_CHANGES**. اصلاح قرارداد active تکمیل شده، ولی DATA-001 برای commit تأیید نمی‌شود. هیچ commit/push/merge/deploy انجام نشده است؛ ادامه اصلاحات منتظر تصمیم مالک است.


وضعیت پس از DATA-001-R2: یافته‌های RDATA-R1-02 و RDATA-R1-03 اصلاح و با regression تازه تأیید شدند. نتایج و verdict تاریخی بالا مربوط به همان مرحله‌اند؛ نتیجه جاری در `DATA-001-R2.md` برابر **READY FOR APPROVAL** است. هیچ commit/push انجام نشده است.
