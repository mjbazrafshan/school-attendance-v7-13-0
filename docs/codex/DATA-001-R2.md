# DATA-001-R2 — سازگاری روزهای کاری و تکمیل آزمون هم‌زمانی

مخزن mjbazrafshan/school-attendance-v7-10-1، شاخه fix/personnel-integrity-a3، مبنا و HEAD برابر 54cdd8006f8f78daadbea25f54dc43258f20aa88 و APP_VERSION برابر 7.11.4.4 است. تغییرات مراحل قبلی محلی و بدون commit حفظ شدند. مجوز این مرحله فقط RDATA-R1-02 و RDATA-R1-03 را پوشش می‌دهد.

## علت و اصلاح RDATA-R1-02

SELECT غیرقفل‌شونده username، read view را پیش از انتظار users می‌ساخت؛ خواندن ساده روزها پس از انتظار نیز در REPEATABLE READ همان تصویر قدیمی را می‌دید. در نتیجه import دوم می‌توانست روز حذف‌شده توسط تراکنش اول را مبنای پذیرش سمت غیرتدریسی قرار دهد.

personnel_profile_workdays در includes/personnel_profile_service.php، زیر transaction caller و قفل حساب teacher، روزها را با SELECT … ORDER BY weekday FOR UPDATE می‌خواند. این current read، هم commit رقیب و هم تغییرات خود caller را می‌بیند. سرویس commit نمی‌کند. caller قبل از آن پروفایل را قفل کرده است؛ قرارداد user→profile→workdays حفظ می‌شود. isolation و قرارداد username/identity تغییر نکرده‌اند؛ قفل سراسری و schema تازه وجود ندارد.

import جامع برای اعتبارسنجی روزهای غایب از همین helper استفاده می‌کند. خواندن تعداد روزها در فرم مدیر نیز جای خود را به همین current read داد. خواندن سمت در این مسیرها locking read موجود است. writerهای فرم و import پیش از تغییر روزها قفل همان users را دارند؛ ابزار cleanup_test_teacher نیز پیش از حذف، users را FOR UPDATE می‌گیرد و کل حساب را حذف می‌کند. فهرست data_transfer، رجیستری نگهداری/انتقال داده است و مسیر ذخیره پروفایل نیست؛ دست‌نخورده ماند. خواندن UI و گزارش‌ها خارج از validation این invariant تغییر نکرد.

شرط کسب‌وکار: درخواست سمت غیرتدریسی باید حداقل یک روز کاری معتبر ارائه کند یا روز معتبر موجود را حفظ کند. نبود ستون روزها مجوز اختراع یا برگرداندن روز حذف‌شده نیست. خالی صریح برای غیرتدریسی رد می‌شود؛ semantics قبلی دبیر/هنرآموز و ستون‌های غایب حفظ است. حساب، پروفایل، password/session، روزها و audit همچنان در transaction همان ردیف هستند.

## regression دائمی

در tests/data001_personnel.php، data_workday_concurrency دو اتصال مستقل و worker جدا دارد:

1. fixture دارای سمت غیرتدریسی، روز ۲، profile پُر، نسل ۷ و یک حساب نامرتبط است.
2. A از helper واقعی import، سمت دبیر و روزهای خالی صریح را اعمال می‌کند و transaction را باز نگه می‌دارد.
3. B از helper واقعی import، سمت غیرتدریسی، reset معتبر و active=0 را درخواست می‌کند؛ در حالت نامعتبر ستون روزها غایب است.
4. انتظار واقعی B در INNODB_LOCK_WAITS، روی PRIMARY جدول users همان DB مشاهده می‌شود؛ سپس A commit می‌کند.
5. B باید با پیام دقیق روزهای کاری رد شود. snapshot کامل با نتیجه مورد انتظار A مقایسه می‌شود: روزها خالی و سمت دبیر باقی می‌ماند؛ سایر profile/user/history/password/session/audit عیناً حفظ می‌شوند.
6. در حالت مجاور معتبر، A سمت غیرتدریسی و روز ۳ را صریح commit می‌کند؛ B بدون ستون روزها باید از current read معتبر استفاده کند و پذیرفته شود. روز ۳، profile نامرتبط، hash جدید، forced-change، نسل ۹ (یک reset و یک تغییر active) و audit منتسب به مدیر بررسی می‌شوند.

انتظارها bounded هستند؛ worker، pipe، transaction، webroot و DB در مسیرهای success/failure پاک می‌شوند. فقط fixture و config synthetic و allowlist صریح قبلی استفاده می‌شود. assertion شکست‌خورده exception و exit غیرصفر می‌دهد.

## تکمیل RDATA-R1-03

هر دو ترتیب profile_reset و reset_profile اکنون fixture با فیلدهای غیرNULL دارند. کل ردیف نهایی profile با انتظار مستقل مقایسه می‌شود؛ فقط timestamp خودکار به‌عنوان تغییر مجاز لحاظ شده است. notes و personnel_code هر دو، و تمام فیلدهای نامرتبط بررسی می‌شوند. رمز ConcurrentPassword42! باید معتبر و رمز قدیمی نامعتبر باشد؛ نسل دقیق ۲، forced-change=1، یک audit با actor مدیر و action=admin_reset لازم است. snapshot حساب نامرتبط باید ثابت بماند. رفتار صحیح برنامه برای ساده‌کردن تست تغییر نکرد.

## قرارداد active و دامنه فایل‌ها

قرارداد R1 عیناً حفظ شد: missing/empty/whitespace حساب موجود را تغییر نمی‌دهد، مقدار صریح معتبر اعمال می‌شود، نامعتبر رد می‌شود، unchanged به‌تنهایی نسل نمی‌افزاید و حساب تازه default قبلی دارد. admin/import.php و parser active نسبت به شروع R2 تغییر ندارند؛ همان ۱۸۱ بررسی active در اجرای کامل DATA پوشش داده می‌شوند.

فایل‌های R2: includes/personnel_profile_service.php، includes/personnel_import.php، admin/teachers.php، tests/data001_personnel.php، سند جدید docs/codex/DATA-001-R2.md و اشاره وضعیت در DATA-001.md و DATA-001-R1.md. سایر تغییرات DATA/STAB/SEC حفظ شده‌اند.

## دستورها و نتایج تازه

```sh
DATA001_TEST_CONFIG=/private/disposable.php php tests/data001_personnel.php --workdays-only
DATA001_TEST_CONFIG=/private/disposable.php php tests/data001_personnel.php
SEC001_R1_TEST_CONFIG=/private/disposable.php php tests/sec001_r1.php
SEC001_TEST_CONFIG=/private/disposable.php php tests/sec001_personnel.php
STAB001_TEST_CONFIG=/private/disposable.php php tests/stab001_installation.php
git diff --check
```

کانفیگ خصوصی بیرون مخزن و متغیرهای *_PHP_BIN برای wrapper runtime استفاده شدند. در workdays-only، چند بررسی مشترک fixture/isolation نیز اجرا می‌شوند. active و profile/reset و شش رقابت قبلی داخل اجرای کامل هستند و اجرای جداگانه اضافه برای آن‌ها شمرده نمی‌شود. سه smoke داخل STAB هستند. نتایج قدیمی R1 شواهد تاریخی‌اند؛ جدول زیر فقط اجرای تازه R2 است.

| بررسی تازه R2 | PHP 8.1.34 | PHP 8.4.28 |
|---|---|---|
| DATA-001 کامل، شامل active و profile/reset و رقابت‌های قدیم/جدید | PASS؛ ۳۴۲ بررسی | PASS؛ ۳۴۲ بررسی |
| regression متمرکز workdays با بررسی‌های مشترک fixture/isolation | PASS؛ ۵۱ بررسی | PASS؛ ۵۱ بررسی |
| SEC-001-R1 | PASS؛ ۳۹۴ بررسی | PASS؛ ۳۹۴ بررسی |
| SEC-001 | PASS؛ ۲۳۱ assertion | PASS؛ ۲۳۱ assertion |
| STAB-001 | PASS؛ ۸۵ بررسی | PASS؛ ۸۵ بررسی |
| فایل‌های مستقل موجود | PASS؛ هر ۳۱ فایل | PASS؛ هر ۳۱ فایل |
| staging smoke داخل STAB | PASS؛ هر سه | PASS؛ هر سه |
| syntax کل پروژه | PASS؛ ۱۶۰ PHP | PASS؛ ۱۶۰ PHP، صفر هشدار |
| mutation هدفمند snapshot | PASS؛ 0→255→0 | PASS؛ 0→255→0 |

همه اجراهای صحیح خروجی صفر داشتند. Engine واقعی 10.11.20-MariaDB-ubu2204 و isolation برابر REPEATABLE-READ بود. اجرای نهایی DATA در PHP 8.4 پس از تقویت حالت معتبر به «بدون ستون روزها» دوباره انجام شد؛ نتایج سایر suites مربوط به همان کد برنامه ثابت‌اند. assertions هم‌پوشان دوباره جمع نشده‌اند.


برای اثربخشی، فقط FOR UPDATE از SELECT روزها در helper یک کپی مبتنی بر allowlist حذف شد. در هر دو runtime، baseline=0، نسخه نادرست=255 با شکست دقیق workday stale-snapshot regression و restored=0 بود. بایت‌های restore برابر اصل و منبع دائمی ثابت بود؛ کپی‌های معیوب حذف شدند. در پایان، صفر دیتابیس/webroot موقت باقی بود؛ دو کانتینر مختص این مرحله و فایل‌های اتصال نیز حذف شدند. این اثبات مستقیماً خواندن snapshot قدیمی را هدف می‌گیرد.

## بازبینی هدفمند و پذیرش

RDATA-R1-02 و RDATA-R1-03 حل شدند. بازبینی هدفمند کامل diff، PK مقصد، جداسازی INSERT/UPDATE، محدودیت‌های UNIQUE/FK، error sanitization، حفظ optional field، مرز transaction، ترتیب قفل، نقش/مجوز، حفظ active و مسیرهای SEC/STAB را کنترل کرد. تفاوت R2 با snapshot آغاز فقط چهار فایل کد/تست و اسناد وضعیت است. source active، نسخه، schema، migration و manifestهای تاریخی ثابت‌اند. یافته تازه مادی در دامنه این بازبینی تأیید نشد.

- [x] خواندن جاری پس از انتظار account lock؛ بدون تغییر isolation یا قفل سراسری.
- [x] رد و rollback درخواست نامعتبر، حفظ commit اول و snapshot کامل، پذیرش همسایه معتبر با روزهای غایب.
- [x] اثربخشی regression روی خواندن قدیمی و restore بایت‌به‌بایت.
- [x] assertion کامل هر دو ترتیب profile/reset و حساب نامرتبط.
- [x] قرارداد active و تمام مجموعه‌های قبلی در دو runtime حفظ شدند.
- [x] diff بدون فایل نامرتبط، داده واقعی یا credential؛ هیچ فایل staged وجود ندارد.


کل diff نسبت به HEAD، با احتساب untracked: **10 فایل، 880 خط افزوده و 47 خط حذف‌شده**. git diff --check موفق است.

MySQL واقعی، PHP سی‌ودوبیتی، مرورگر تعاملی و بررسی داده عملیاتی قدیمی NOT RUN هستند. production استفاده نشده است. رقابت‌های تعیین‌شده آزمایش شده‌اند؛ همه interleavingهای ممکن اثبات نشده‌اند. نسخه، schema، migration تاریخی، manifest، main و قرارداد active تغییر نکردند. هیچ commit/push/merge/deploy انجام نشده است.

**نتیجه: READY FOR APPROVAL**. تغییرات محلی باقی می‌مانند؛ ادامه کار منتظر تأیید مالک است.
