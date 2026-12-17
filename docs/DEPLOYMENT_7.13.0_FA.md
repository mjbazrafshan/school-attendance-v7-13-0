# راهنمای نصب و ارتقای کنترل‌شدهٔ cPanel به ۷٫۱۳٫۰

**INTERNAL RELEASE CANDIDATE — NOT APPROVED FOR PRODUCTION**

این راهنما برای تمرین خصوصی است. هر اجرای عملیاتی به مجوز مستقل مالک نیاز دارد. برای نصب تازه فقط FULL و دستورهای INSTALL_FA.md روی بانک خالی، ساخت مدیر و حذف نصب‌کننده را دنبال کنید. برای ارتقا فقط نسخهٔ a9 با منشأ 8720361b75131189f0542a9572d96a4072dd3ea8 مجاز است. وصله یا تغییر محلی را خودکار برنگردانید.

## بررسی پیش از عملیات

در Terminal با همان UID وب و PHP 8.4 وصله‌شدهٔ ۶۴بیتی، MariaDB محلی 10.11 یا 11.4 و utf8mb4 کار کنید. PHP CLI و وب باید تنظیمات سازگار، HTTPS، قفل مشترک پایدار و افزونه‌های pdo_mysql، openssl، zip، zlib، posix، mbstring، simplexml و session داشته باشند. بدون کنترل مستقل ورودی وب، توقف cron و دسترسی لازم بانک برای DDL و بازیابی، ادامه ممنوع است. بانک دوم خالی با پسوند _r35check و مجوز همان حساب برای تمرین بازیابی ایجاد شود. تمام مسیرها واقعی و مطلق باشند.

```bash
umask 077
id -u
php -v
php -m
php -r 'echo ini_get("memory_limit"), PHP_EOL;'
df -Pk "$HOME"
sha256sum -c school-attendance-7.13.0-RC-*.zip.sha256
```

هش‌ها و شناسهٔ درخت باید با مرجع مستقل مالک تطبیق کنند. در صورت هر اختلاف توقف کنید. ROOT مسیر دقیق برنامه است. P پوشهٔ تازهٔ خصوصی خارج از همهٔ ریشه‌های وب، M پوشهٔ استخراج خصوصی MIGRATION و U پوشهٔ استخراج خصوصی UPDATE است. هیچ‌یک را در سایت باز نکنید. P و M و P/point خالی پیش از استخراج، و مسیر پایدار recovery_state_root باید متعلق به همان حساب با مجوز 0700 باشند. اگر والد سایت عمومی است مسیر خصوصی موجود را صریحاً بررسی کنید. تنظیمات فعلی config/config.php با مجوز 0600 حفظ شود. plan را به‌نام owner.json در P با مجوز 0600 و بدون رمز بسازید. نمونه زیر عمداً اجازهٔ اجرا نمی‌دهد.

```json
{
 "root":"/home/ACCOUNT/public_html/app","webroot":"/home/ACCOUNT/public_html",
 "state":"/home/ACCOUNT/private-state","uid":0,"tree":"SOURCE_TREE_FROM_RELEASE_METADATA",
 "host":"localhost","database":"ACCOUNT_school","account":"ACCOUNT_app",
 "scratch":"ACCOUNT_r35check","server":"VALUE_OF_@@hostname",
 "quota_free":0,"db_free":0,"expires":0,"authorize":"",
 "single_host":false,"ingress_closed":false,"writers_stopped":false,"backup_offsite":false
}
```

مقادیر مقصد و UID را مستقل از برنامه تطبیق دهید. سهمیه‌های آزاد فایل و بانک را از cPanel به بایت وارد کنید. میزبان فقط localhost یا 127.0.0.1 است. فرمان زیر فقط می‌خواند، ساختار و فایل‌ها، اندازه و ظرفیت، محدودیت حافظه، رمزگذاری و بازخوانی بکاپ و حقوق قبلی را می‌سنجد. کنترل بسته بودن بیرونی، نسخهٔ پشتیبان مستقل و سهمیه‌ها نیازمند تأیید انسانی است.

```bash
php "$M/att_r35_migrate.php" --host "$P/owner.json" preflight "$ROOT"
```

حد بالا ۲۵۰٬۰۰۰ ردیف، ۲۰ MiB برای دادهٔ خام و ۲۴ MiB برای فایل رمز‌شده است. با فضای ناکافی یا رد شدن آزمون حافظه، محدودیت‌ها را دور نزنید. مبدأ ۸۱ جدول با اثرانگشت b45360f7bc36430f7186d5d9f5cb10ee97a540bc85a86bd773ab8c70f4c97dfa است. هر خطا، شواهد مبهم، محدودیت غیرقابل سنجش یا مورد خارج از انتقال بدون توضیح مانع ادامه است.

## ترتیب پنجرهٔ مجاز

ورودی تمام دامنه‌ها را از وب‌سرور ببندید، تمام نویسندگان و cron را متوقف و درخواست‌ها را تخلیه کنید. بکاپ مستقل فایل‌ها و بانک را خارج از میزبان با بازیابی آزمایشی تأیید کنید. فقط پس از احراز، چهار پرچم را true کنید و preflight را تکرار کنید. مالک برای هر فرمان جداگانه expires را زمان یونیکس آینده در ۲۴ ساعت آتی و authorize را نام فرمان، دونقطه و owner_pin نهایی قرار دهد، مانند begin:PIN. باقی plan ثابت بماند. مجوز را پس از هر فرمان پاک کنید. این فایل خصوصی در اختیار مالک است و جای امضای مستقل را نمی‌گیرد.

هر سطر جداگانه و فقط با موفقیت مرحله قبل اجرا شود. پس از begin بسته بودن سایت را بررسی کنید. checkpoint باید بازیابی بانک دوم را تأیید کند. پیش از هر DDL از point و window.json نسخهٔ امن داشته باشید.

```bash
php "$M/att_r35_migrate.php" --host "$P/owner.json" begin "$ROOT"
php "$M/att_r35_migrate.php" --host "$P/owner.json" checkpoint "$ROOT" "$P/point"
php "$M/att_r35_migrate.php" --host "$P/owner.json" apply "$ROOT" "$P/point"
set -o pipefail
(cd "$U" && tar -cf - admin assets includes teacher) | tar -xf - -C "$ROOT"
php "$M/att_r35_migrate.php" --host "$P/owner.json" verify "$ROOT" "$P/point"
```

فقط فایل‌های اجرایی UPDATE مطابق مانیفست کپی شوند. تنظیم خصوصی، uploads، قواعد وب و تاریخچه نباید تغییر کنند. SQL خودکار اجرا نمی‌شود. نتیجه باید ۸۳ جدول با اثرانگشت 13ab250bc4e23e49f909596de0323c2d870ced1c1d00749273202eaa16424be5 و مجموعهٔ دقیق حقوق بدون اختلاف باشد. پس از بررسی مالک و تأیید مستقل فعال‌سازی در همان روز تهران اجرا شود.

```bash
php "$M/att_r35_migrate.php" --host "$P/owner.json" activate "$ROOT" "$P/point"
```

با حفظ انسداد بیرونی، workerها و OPcache وب را نوسازی کنید، نسخه، ورود، گزارش و دسترسی‌ها را در مسیر محدود بررسی کنید. فقط با تأیید جداگانه ورودی‌ها و سپس زمان‌بندی را باز کنید. در هر شکست توقف کنید و RECOVERY_7.13.0_FA.md را دنبال کنید.
