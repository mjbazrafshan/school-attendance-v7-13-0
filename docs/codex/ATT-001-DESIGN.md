# ATT-001 — پیشنهاد ذخیره‌سازی و گردش کار ثبت حضور گذشته

**وضعیت — طرح مصوب برای توسعه و آزمون مصنوعی.** مرجع عملیاتی همچنان 7.11.4.4 است. اجرای این DDL فقط در محیط دورریختنی تصویب شده است.

## آنچه اکنون قابل استفاده است

- `academic_years` شناسه، عنوان آزاد، وضعیت جاری و زمان ایجاد دارد. هیچ‌کدام تاریخ آموزشی اول مهر را اثبات نمی‌کنند. تاریخ شروع باید صریحاً بر اساس سال شمسی تأیید شود.
- `teaching_assignments` و `teaching_schedule` وضعیت جاری‌اند. هم‌دبیر و وضعیت تخصیص قابل تغییرند و حذف زنگ می‌تواند `attendance_sessions.schedule_id` را null کند. شناسه و زمان ایجاد، اعتبار برنامه برای یک تاریخ گذشته را اثبات نمی‌کنند.
- `student_class_history` برای بازهٔ عضویتِ تاریخ‌دار و پیوسته قابل استفاده است. انتهای بازه انحصاری است. رکوردهای `initial` از تاریخ مهاجرت به بعد شاهد دارند. سابقهٔ جداگانهٔ فعالیت هنرجو کامل نیست. `students.active` فقط وضعیت فعلی است.
- `attendance_sessions.session_date` تاریخ درس، `session_no` شمارهٔ زنگ و `attendance_records.marked_at` و `attendance_change_log.changed_at` زمان واقعی ثبت و اصلاح‌اند. این جدول‌ها، ممیزی و کنترل نسخهٔ تراکنش قابل استفاده‌اند. جلسهٔ موجود به‌تنهایی فهرست کامل واجدان حضور یا برنامهٔ کل روز را اثبات نمی‌کند.

## DDL دقیق پیشنهادی

طرح بر بازه‌های تأییدشدهٔ جدا برای هر کلاس تکیه دارد. انتهای همهٔ بازه‌ها انحصاری است. یک عملیات مدیر می‌تواند پیش‌نمایش یک برنامهٔ مستند را برای چند کلاس و چند هفته تأیید و بازه‌های مربوط را در یک تراکنش ثبت کند. تیم پیاده‌سازی باید قبل از freeze نام قیود را در staging روی MariaDB 10.11 تطبیق دهد.

```sql
ALTER TABLE academic_years
    ADD COLUMN starts_on DATE NULL DEFAULT NULL,
    ADD COLUMN starts_on_confirmed_by BIGINT UNSIGNED NULL DEFAULT NULL,
    ADD COLUMN starts_on_confirmed_at TIMESTAMP NULL DEFAULT NULL,
    ADD KEY ix_ay_start_actor (starts_on_confirmed_by),
    ADD CONSTRAINT fk_ay_start_actor FOREIGN KEY (starts_on_confirmed_by)
        REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    ADD CONSTRAINT ck_ay_start_confirmation CHECK (
        (starts_on IS NULL AND starts_on_confirmed_by IS NULL
            AND starts_on_confirmed_at IS NULL)
        OR (starts_on IS NOT NULL AND starts_on_confirmed_by IS NOT NULL
            AND starts_on_confirmed_at IS NOT NULL)
    );

ALTER TABLE school_classes
    ADD UNIQUE KEY uq_att_class_year (id, academic_year_id);

CREATE TABLE attendance_timetable_ranges (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    class_id BIGINT UNSIGNED NOT NULL,
    academic_year_id BIGINT UNSIGNED NOT NULL,
    class_label VARCHAR(255) NOT NULL,
    valid_from DATE NOT NULL,
    valid_until DATE NOT NULL,
    evidence_ref VARCHAR(250) NOT NULL,
    change_reason VARCHAR(250) NOT NULL,
    confirmed_by BIGINT UNSIGNED NOT NULL,
    confirmed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_attr_class_start (class_id, academic_year_id, valid_from),
    KEY ix_attr_actor (confirmed_by),
    CONSTRAINT ck_attr_dates CHECK (valid_from < valid_until),
    CONSTRAINT fk_attr_class_year FOREIGN KEY (class_id, academic_year_id)
        REFERENCES school_classes(id, academic_year_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_attr_actor FOREIGN KEY (confirmed_by)
        REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE attendance_timetable_slots (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    range_id BIGINT UNSIGNED NOT NULL,
    assignment_id BIGINT UNSIGNED NOT NULL,
    source_schedule_id BIGINT UNSIGNED NULL DEFAULT NULL,
    subject_id BIGINT UNSIGNED NOT NULL,
    subject_label VARCHAR(160) NOT NULL,
    teacher_id BIGINT UNSIGNED NOT NULL,
    co_teacher_id BIGINT UNSIGNED NULL DEFAULT NULL,
    weekday TINYINT UNSIGNED NOT NULL,
    shift ENUM('morning','afternoon') NOT NULL,
    period_no TINYINT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_atts_bell (range_id, weekday, shift, period_no),
    KEY ix_atts_assignment (assignment_id),
    KEY ix_atts_source (source_schedule_id),
    KEY ix_atts_subject (subject_id),
    KEY ix_atts_teacher (teacher_id),
    KEY ix_atts_co_teacher (co_teacher_id),
    CONSTRAINT ck_atts_bell CHECK (weekday BETWEEN 0 AND 5 AND period_no > 0),
    CONSTRAINT ck_atts_teachers CHECK (co_teacher_id IS NULL OR co_teacher_id <> teacher_id),
    CONSTRAINT fk_atts_range FOREIGN KEY (range_id)
        REFERENCES attendance_timetable_ranges(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_atts_assignment FOREIGN KEY (assignment_id)
        REFERENCES teaching_assignments(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_atts_source FOREIGN KEY (source_schedule_id)
        REFERENCES teaching_schedule(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_atts_subject FOREIGN KEY (subject_id)
        REFERENCES subjects(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_atts_teacher FOREIGN KEY (teacher_id)
        REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_atts_co_teacher FOREIGN KEY (co_teacher_id)
        REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE attendance_timetable_cancellations (
    slot_id BIGINT UNSIGNED NOT NULL,
    lesson_date DATE NOT NULL,
    reason VARCHAR(250) NOT NULL,
    evidence_ref VARCHAR(250) NOT NULL,
    confirmed_by BIGINT UNSIGNED NOT NULL,
    confirmed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (slot_id, lesson_date),
    KEY ix_attc_actor (confirmed_by),
    CONSTRAINT fk_attc_slot FOREIGN KEY (slot_id)
        REFERENCES attendance_timetable_slots(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_attc_actor FOREIGN KEY (confirmed_by)
        REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE attendance_roster_ranges (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    class_id BIGINT UNSIGNED NOT NULL,
    academic_year_id BIGINT UNSIGNED NOT NULL,
    valid_from DATE NOT NULL,
    valid_until DATE NOT NULL,
    evidence_ref VARCHAR(250) NOT NULL,
    change_reason VARCHAR(250) NOT NULL,
    confirmed_by BIGINT UNSIGNED NOT NULL,
    confirmed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_artr_class_start (class_id, academic_year_id, valid_from),
    KEY ix_artr_actor (confirmed_by),
    CONSTRAINT ck_artr_dates CHECK (valid_from < valid_until),
    CONSTRAINT fk_artr_class_year FOREIGN KEY (class_id, academic_year_id)
        REFERENCES school_classes(id, academic_year_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_artr_actor FOREIGN KEY (confirmed_by)
        REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE attendance_roster_intervals (
    range_id BIGINT UNSIGNED NOT NULL,
    student_id BIGINT UNSIGNED NOT NULL,
    valid_from DATE NOT NULL,
    valid_until DATE NOT NULL,
    reason VARCHAR(250) NULL DEFAULT NULL,
    PRIMARY KEY (range_id, student_id, valid_from),
    KEY ix_ari_student_dates (student_id, valid_from, valid_until),
    CONSTRAINT ck_ari_dates CHECK (valid_from < valid_until),
    CONSTRAINT fk_ari_range FOREIGN KEY (range_id)
        REFERENCES attendance_roster_ranges(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_ari_student FOREIGN KEY (student_id)
        REFERENCES students(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE attendance_sessions
    ADD COLUMN lesson_class_id BIGINT UNSIGNED NULL DEFAULT NULL,
    ADD COLUMN lesson_shift ENUM('morning','afternoon') NULL DEFAULT NULL,
    ADD COLUMN confirmed_slot_id BIGINT UNSIGNED NULL DEFAULT NULL,
    ADD COLUMN confirmed_slot_linked_by BIGINT UNSIGNED NULL DEFAULT NULL,
    ADD COLUMN confirmed_slot_linked_at TIMESTAMP NULL DEFAULT NULL,
    ADD UNIQUE KEY uq_att_actual_bell
        (lesson_class_id, session_date, lesson_shift, session_no),
    ADD UNIQUE KEY uq_att_confirmed_slot (confirmed_slot_id, session_date),
    ADD KEY ix_att_slot_link_actor (confirmed_slot_linked_by),
    ADD CONSTRAINT fk_att_lesson_class FOREIGN KEY (lesson_class_id)
        REFERENCES school_classes(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    ADD CONSTRAINT fk_att_confirmed_slot FOREIGN KEY (confirmed_slot_id)
        REFERENCES attendance_timetable_slots(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    ADD CONSTRAINT fk_att_slot_link_actor FOREIGN KEY (confirmed_slot_linked_by)
        REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    ADD CONSTRAINT ck_att_actual_bell CHECK (
        (lesson_class_id IS NULL AND lesson_shift IS NULL)
        OR (lesson_class_id IS NOT NULL AND lesson_shift IS NOT NULL AND session_no > 0)
    ),
    ADD CONSTRAINT ck_att_slot_link CHECK (
        (confirmed_slot_id IS NULL AND confirmed_slot_linked_by IS NULL
            AND confirmed_slot_linked_at IS NULL)
        OR (confirmed_slot_id IS NOT NULL AND confirmed_slot_linked_by IS NOT NULL
            AND confirmed_slot_linked_at IS NOT NULL AND lesson_class_id IS NOT NULL)
    );
```

## قواعد تراکنش و گردش کار

1. **شروع سال.** مدیر اصلی تاریخ را برای شناسهٔ دقیق سال ثبت کند. سرور ورودی را از راه توابع موجود تقویم رفت‌وبرگشت کند و برای سال جاری فقط `07/01` شمسی معتبر را بپذیرد. مقدار null یا بیش از یک سال جاری، ثبت گذشته را متوقف می‌کند. کران بالا امروز در `Asia/Tehran` و پیش از اول مهر سال شمسی بعد است. اگر نشانگر سال جاری هنوز به‌روز نشده باشد، این مرز مانع ورود به سال بعد می‌شود.
2. **تأیید جمعی برنامه.** مدیر ابتدا برنامهٔ دارای شاهد هر کلاس را در یک بازه پیش‌نمایش می‌کند. پیش‌نمایش زنگ‌ها، دبیرها، تغییرات و تعارض را نشان می‌دهد. تأیید POST با CSRF و مجوز مدیر اصلی، شناسهٔ مالک عمل و زمان را ثبت می‌کند. روز/شیفت/زنگ در بازه هویت ثابت دارد. نام کلاس و درس هنگام تأیید همراه هویت آن‌ها ثبت می‌شود. هویت تاریخی دبیر و هم‌دبیر با شناسهٔ ذخیره‌شده تعیین می‌شود. تغییر برنامه با بازهٔ جدا از تاریخ اثر انجام می‌شود. `source_schedule_id` فقط پیوند کمکی است و حذف آن، هویت تاریخی سطر تأییدشده را عوض نمی‌کند.
3. **تأیید فهرست فقط در صورت نیاز.** اگر بازه‌های عضویت و شاهد فعالیت همان روز کافی‌اند، فهرست از همان شواهد خوانده می‌شود. در نبود پوشش، مدیر یک فهرست تاریخ‌دار را برای بازهٔ کلاس تأیید می‌کند. ثبت‌نام دیرهنگام، انتقال، خروج و قطع یا بازگشت فعالیت با بازه‌های عضویت و دلیل صریح مدل می‌شوند. فهرست نامطمئن ثبت را مسدود می‌کند. تأیید مدیر رکوردهای اصلی `student_class_history` را بازنویسی نمی‌کند.
4. **عدم تداخل و تکرار.** کلید یکتا فقط نقطهٔ شروع را محافظت می‌کند. در تأیید بازه، سطر سال و کلاس‌ها به‌ترتیب ثابت قفل می‌شوند و هم‌پوشانی بازه‌های کلاس، خروج بازهٔ فرزند از والد و تعارض عضویت یک هنرجو بین کلاس‌ها بررسی می‌شوند. ردیف هنرجوی درگیر نیز به‌ترتیب شناسه قفل می‌شود تا تغییر هم‌زمان عضویت دوباره بررسی شود. بازهٔ مصرف‌شده با سوابق ثبت‌شده حذف یا بازنویسی نمی‌شود. اصلاحات به تاریخ‌های فاقد رکورد، با پیش‌نمایش و شاهد تازه محدود می‌شوند. یک سابقهٔ موجود فقط با تطابق قطعی به پیوند اضافه می‌شود. اگر جلسهٔ قدیمی یا چند زنگ هم‌نام محتمل باشد، مسیر ثبت به بررسی مدیر برمی‌گردد. هر مسیر نوشتن، کلید مشترک کلاس، تاریخ، شیفت و زنگ را زیر قفل کلاس به‌کار می‌برد. قیود جداگانهٔ مسیر جاری و تأییدشده نیز حفظ می‌شوند.
5. **تعطیلی و لغو.** برنامهٔ تأییدشده فقط انتظار برگزاری را نشان می‌دهد. تعطیلی و لغو مستند با تاریخ و زنگ ثبت می‌شوند و ثبت حضور را در آن زنگ می‌بندند. مدیر می‌تواند تعطیلی یک روز را برای همهٔ کلاس‌های انتخابی در یک عملیات ثبت کند. خروجیِ حضور فقط از ثبت صریح دبیر ساخته می‌شود. یک درس جابه‌جاشده تا تأیید مستقلِ زنگ جایگزین قابل ثبت نیست.
6. **دبیر.** هفتهٔ جاری پیش‌فرض است. پیمایش قبل و بعد، بازگشت به هفتهٔ جاری، انتخاب شمسی و بازگشت به اول مهر فراهم می‌شوند. زنگ‌های مجاز، بی‌ثبت، ثبت‌شده، لغوشده یا نیازمند بررسی با تاریخ واقعی نمایش داده می‌شوند. POST باید دوباره سال، تاریخ، صحت زنگ، وضعیت تأیید، مجوز فعلی دبیر یا هم‌دبیر، نقش آن‌ها در مدرک تاریخی، فهرست، CSRF و نسخه را زیر قفل بسنجد. زنگ آینده فقط خواندنی است. زمان واقعی ورود یا اصلاح با تاریخ درس معوض نمی‌شود.

## مالی و بسته‌بندی

FIN-001 اکنون در مسیر شواهد تاریخی حضور، `DATE(a.marked_at)=s.session_date` را همراه با حضور یا تأخیر و عضویت همان کلاس می‌سنجد. ثبت گذشته با timestamp واقعی امروز، به‌خودی‌خود مدرک حضوری هم‌روز محسوب نمی‌شود. اصلاح دیرهنگام یک رکورد هم‌روز ممکن است با تغییر `marked_at` مدرک موجود را از بررسی بعدی خارج کند. شکل نمایش این اثر به مدیر باید در پذیرش ATT-001 بررسی شود. صدور بدهی به همان مسیر بازبینی صریح مدیر، قفل و مجوز فعلی محدود می‌ماند. داده و قواعد مالی در این مرحله تغییر نمی‌کنند.

مهاجرت آینده باید افزایشی و همراه preflight باشد. پیش از DDL، منشأ نصب، ساختار، تداخل کلیدها و checkpoint مشترک فایل و DB بررسی شوند. تاریخ موجود و پیوند جدید null می‌مانند. جدول‌های جدید خالی آغاز می‌شوند. سوابق مالی، حضور، تخصیص و عضویت بازنویسی نمی‌شوند. rollback آزموده‌شده از checkpoint فایل و DB انجام می‌شود. اتکا به rollback تراکنشی DDL برای این مسیر کافی نیست.

پشتیبان کامل جداول را از متادیتا می‌خواند و سازگاری ساختاری را کنترل می‌کند. قالب پشتیبان پیش و پس از مهاجرت باید جدا و با fingerprint مناسب rehearsal شود. هویت جداول، FKها، آخرین نوشتن، لاگ تصویب، حفاظت export و رد نسخهٔ ناسازگار در بازیابی آزموده شوند. FULL آینده DDL همسان نصب تازه نیاز دارد. UPDATE آینده به مسیر SQL و preflight مصوب جدید نیاز دارد. قرارداد UPDATE فعلی مبتنی بر نسخهٔ شناخته‌شده و فاقد SQL، مجوز افزودن SQL به ZIP کنونی ایجاد نمی‌کند.

## آزمون‌های لازم پس از تصویب

اول مهر و آخر یک بازه، هفتهٔ قبل/بعد، خطای تاریخ آزاد و null، رد آینده، سال نادرست، روز هفتهٔ زنگ، دبیر و هم‌دبیر معتبر و نامعتبر، انتقال آبان، عضو قبلی، فعالیت نامعلوم، دو بازهٔ هم‌پوشان، تغییر برنامه، تعطیلی و لغو، سابقهٔ بدون شناسه، تلاش هم‌زمان برای ایجاد و اصلاح، نسخهٔ کهنه، حفظ زمان واقعی، سازگاری گزارش و عدم تغییر مالی. تمرین نصب، ارتقا، شکست مسیر و بازیابی هر دو PHP با دادهٔ مصنوعی لازم است.

**راه محدود بدون اسکیما** شامل زمان شروع تأییدشده در پیکربندی خصوصی و نمایش سوابق موجود است. دادهٔ فعلی برای ایجاد ایمن همهٔ جلسات تاریخی کافی نیست. طرح بازه‌ای تنها در مواردی که شاهد معتبر قابل ارائه است چرخهٔ تأیید را از «هر درس» به «هر بازه و موارد استثنا» کاهش می‌دهد.
