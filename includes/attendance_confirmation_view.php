<?php
/** Administrator view for the historical attendance workflow. */
$activationUrl = url('admin/attendance_history.php');
$cancelUrl = url('admin/attendance_history.php?view=cancellations');
$days = school_week_days();
$shifts = school_shifts();
$periods = [1,2,3];
?>
<div class="history-activation">
<nav class="actions history-nav" aria-label="حضور و غیاب گذشته">
<a class="btn <?= $view==='activation' ? '' : 'secondary' ?>" href="<?=e($activationUrl)?>" <?= $view==='activation' ? 'aria-current="page"' : '' ?>>فعال‌سازی ثبت گذشته</a>
<a class="btn <?= $view==='cancellations' ? '' : 'secondary' ?>" href="<?=e($cancelUrl)?>" <?= $view==='cancellations' ? 'aria-current="page"' : '' ?>>لغو زنگ و تعطیلی</a>
</nav>
<?php if ($view==='cancellations'): ?>
<section class="card">
<h2>لغو زنگ و تعطیلی</h2>
<p>برای هر زنگ لغوشده، تاریخ و مرجع مستند را ثبت کنید. اگر جلسه قبلاً ثبت شده، سوابق آن برای بررسی مدیر باقی می‌ماند.</p>
<?php if (!$confirmed): ?><p>برای سال جاری هنوز زنگ تأییدشده‌ای وجود ندارد.</p><?php else: ?>
<form method="post" action="<?=e($cancelUrl)?>" class="history-controls">
<?=csrf_field()?>
<input type="hidden" name="action" value="cancel">
<div class="history-field history-wide"><label for="cancel-slot">زنگ تأییدشده</label><select class="filter-control" id="cancel-slot" name="slot" required>
<option value="">یک زنگ انتخاب کنید</option>
<?php foreach ($confirmed as $slot): ?><option value="<?=(int)$slot['id']?>"><?=e($slot['class_label'].' · '.$slot['subject_label'].' · '.school_slot_label((int)$slot['weekday'],$slot['shift'],(int)$slot['period_no']).' · '.jalali_date_display($slot['valid_from']))?></option><?php endforeach; ?>
</select></div>
<div class="history-field"><label for="cancel-date">تاریخ لغو</label><input id="cancel-date" class="jalali-date filter-control" name="lesson_date" required></div>
<div class="history-field"><label for="cancel-reference">مرجع مدرک</label><input id="cancel-reference" class="filter-control" name="evidence" maxlength="250" required></div>
<div class="history-field history-wide"><label for="cancel-reason">دلیل لغو</label><input id="cancel-reason" class="filter-control" name="reason" maxlength="250" required></div>
<div class="history-wide"><button class="btn" type="submit">ثبت لغو زنگ</button></div>
</form>
<?php endif; ?>
</section>
<?php else: ?>
<section class="card">
<h2>سال تحصیلی، کلاس‌ها و تاریخ</h2>
<p>بازه‌ای را انتخاب کنید که بتوانید برنامه و فهرست آن را بررسی کنید. اگر برنامه در میانهٔ بازه تغییر کرده، بخش‌های جداگانه را پیش‌نمایش بگیرید.</p>
<?php if (!$year || !$year['starts_on']): ?>
<p>برای فعال‌سازی، ابتدا تاریخ آغاز سال جاری را تأیید کنید.</p>
<a class="btn" href="<?=e(url('admin/academic_years.php'))?>">تأیید آغاز سال جاری</a>
<?php else: ?>
<form method="get" action="<?=e($activationUrl)?>" class="history-controls" id="history-preview">
<div class="history-field history-wide"><label for="history-year">سال تحصیلی</label>
<select id="history-year" name="year" class="filter-control" aria-describedby="history-year-help" required>
<?php foreach ($years as $academicYear): $current=(int)$academicYear['id']===(int)$year['id']; ?>
<option value="<?=(int)$academicYear['id']?>" <?=$current?'selected':'disabled'?>><?=e($academicYear['name'].($current?' (سال جاری)':''))?></option>
<?php endforeach; ?>
</select><p class="help-text" id="history-year-help">فعال‌سازی برای سال جاری با آغاز تأییدشده انجام می‌شود.</p></div>
<fieldset class="history-fieldset history-wide" id="history-classes">
<legend>کلاس‌ها</legend>
<div class="actions history-class-actions" data-class-actions hidden>
<button class="btn secondary small" type="button" data-class-select="all">انتخاب همه</button>
<button class="btn secondary small" type="button" data-class-select="none">لغو انتخاب همه</button>
<span class="help-text" aria-live="polite" data-class-count></span>
</div>
<?php if (!$classes): ?><p>در سال جاری هنوز کلاسی تعریف نشده است.</p><?php endif; ?>
<div class="history-class-list">
<?php foreach ($classes as $row): ?>
<label class="history-choice history-class"><input name="classes[]" type="checkbox" value="<?=(int)$row['id']?>" <?=isset($selected[(int)$row['id']])?'checked':''?>><span><?=e(school_class_label($row))?></span></label>
<?php endforeach; ?>
</div>
</fieldset>
<div class="history-field"><label for="history-from">از تاریخ</label><input class="jalali-date filter-control" id="history-from" name="from" required value="<?=e(jalali_date_display($from ?? $year['starts_on']))?>"></div>
<div class="history-field"><label for="history-last">تا تاریخ (شامل این روز)</label><input class="jalali-date filter-control" id="history-last" name="last" required value="<?=e(jalali_date_display($last ?? date('Y-m-d')))?>"></div>
<div class="history-wide"><button class="btn" type="submit" <?=!$classes?'disabled':''?>>پیش‌نمایش برنامه و فهرست</button></div>
</form>
<?php endif; ?>
</section>
<?php if ($preview): ?>
<form method="post" action="<?=e($activationUrl)?>" id="history-confirm" data-draft="<?=e(json_encode($draft,JSON_INVALID_UTF8_SUBSTITUTE) ?: 'null')?>">
<?=csrf_field()?>
<input type="hidden" name="year" value="<?=(int)$year['id']?>">
<input type="hidden" name="from" value="<?=e($from)?>"><input type="hidden" name="last" value="<?=e($last)?>">
<input type="hidden" name="review_data" value="">
<section class="card">
<h2>بررسی برنامه و فهرست</h2>
<p>بازهٔ <?=e(jalali_date_display($from))?> تا <?=e(jalali_date_display($last))?>. همهٔ ردیف‌های پیشنهادی باید تأیید، اصلاح یا با مدرک کنار گذاشته شوند. ردیف بدون تصمیم، فعال‌سازی را متوقف می‌کند.</p>
<p>اگر برنامه و فهرست کامل‌اند، پس از بررسی از دکمه‌های انتخاب همه استفاده کنید. برای کنارگذاری یا تغییر سوابق، مرجع مدرک مدرسه یا دفتر کلاس را وارد کنید.</p>
</section>
<?php foreach ($preview as $item):
    $id = (int)$item['class']['id'];
    $people = array_column($item['people'],null,'id');
    $dated = array_filter($item['people'],static fn(array $p): bool=>$p['valid_from']!==null);
    $undated = array_filter($people,static fn(array $p): bool =>
        $p['valid_from']===null && !($p['dated_outside_range'] ?? false));
?>
<section class="card history-review" data-review-class="<?=$id?>">
<input type="hidden" name="classes[]" value="<?=$id?>">
<h2><?=e(school_class_label($item['class']))?></h2>
<div data-review-kind="plan">
<h3>برنامهٔ پیشنهادی</h3>
<?php if (!$item['plan']): ?><p>از برنامهٔ جاری زنگی پیدا نشد. زنگ مستند را در بخش اصلاحات اضافه کنید.</p><?php else: ?>
<button type="button" class="btn secondary small" data-review-all hidden>انتخاب همهٔ زنگ‌های بررسی‌شده</button>
<table class="history-table">
<thead><tr><th scope="col">تصمیم</th><th scope="col">درس و دبیر</th><th scope="col">روز و زنگ</th></tr></thead>
<tbody>
<?php foreach ($item['plan'] as $index=>$slot): ?>
<tr data-review-row data-key="plan-<?=$index?>" data-review-value="<?=e(json_encode(['assignment'=>(string)$slot['id'],'day'=>(string)$slot['weekday'],'shift'=>$slot['shift'],'period'=>(string)$slot['period_no'],'co'=>(string)$slot['co_teacher_user_id']]))?>">
<td><label class="history-choice"><input type="checkbox" data-include aria-label="<?=e('تأیید '.$slot['title'].'، '.school_slot_label((int)$slot['weekday'],$slot['shift'],(int)$slot['period_no']))?>"><span>تأیید</span></label>
<label class="history-choice"><input type="checkbox" data-exclude aria-label="<?=e('کنارگذاری '.$slot['title'].'، '.school_slot_label((int)$slot['weekday'],$slot['shift'],(int)$slot['period_no']))?>"><span>کنارگذاری</span></label></td>
<td><strong><?=e($slot['title'])?></strong><small><?=e($slot['teacher'].($slot['co_teacher']!==''?'، هم‌دبیر '.$slot['co_teacher']:''))?></small></td>
<td><?=e(school_slot_label((int)$slot['weekday'],$slot['shift'],(int)$slot['period_no']))?></td>
</tr>
<?php endforeach; ?>
</tbody></table>
<?php endif; ?>
<details class="history-advanced" data-advanced="plan">
<summary>اصلاحات برنامه و زنگ‌های دیگر</summary>
<p>برای جایگزینی، ردیف پیشنهادی را انتخاب نکنید و درس مستند را در همان روز، شیفت و زنگ اضافه کنید. اگر در آن نوبت کلاسی برگزار نمی‌شد، کنارگذاری را انتخاب کنید. برای تغییرات میان سال، بازه‌های جداگانه تأیید کنید.</p>
<div data-extra-rows></div>
<button type="button" class="btn secondary small" data-add-row>افزودن زنگ</button>
<template>
<div class="history-extra" data-review-row>
<div class="history-controls">
<label class="history-field history-wide">درس و دبیر<select class="filter-control" data-review-field="assignment" required>
<option value="">انتخاب کنید</option><?php foreach ($item['assignments'] as $course): ?><option value="<?=(int)$course['id']?>"><?=e($course['title'].' · '.$course['teacher'])?></option><?php endforeach; ?>
</select></label>
<label class="history-field">روز<select class="filter-control" data-review-field="day" required><option value="">انتخاب کنید</option><?php foreach ($days as $key=>$label): ?><option value="<?=$key?>"><?=e($label)?></option><?php endforeach; ?></select></label>
<label class="history-field">شیفت<select class="filter-control" data-review-field="shift" required><option value="">انتخاب کنید</option><?php foreach ($shifts as $key=>$shift): ?><option value="<?=e($key)?>"><?=e($shift['label'])?></option><?php endforeach; ?></select></label>
<label class="history-field">زنگ<select class="filter-control" data-review-field="period" required><option value="">انتخاب کنید</option><?php foreach ($periods as $period): ?><option value="<?=$period?>"><?=e(session_period_label($period))?></option><?php endforeach; ?></select></label>
<label class="history-field">هم‌دبیر<select class="filter-control" data-review-field="co"><option value="">بدون هم‌دبیر</option><?php foreach ($teachers as $teacher): ?><option value="<?=(int)$teacher['id']?>"><?=e(full_name($teacher))?></option><?php endforeach; ?></select></label>
</div>
<button type="button" class="btn secondary small" data-remove-row>برداشتن ردیف زنگ</button>
</div>
</template>
</details>
</div>
<div data-review-kind="members">
<h3>فهرست هنرجویان با سابقهٔ تاریخ‌دار</h3>
<?php if (!$dated): ?><p>بازهٔ عضویت تاریخ‌داری ثبت نشده است. در صورت داشتن مدرک، عضویت را در بخش اصلاحات وارد کنید.</p><?php else: ?>
<button type="button" class="btn secondary small" data-review-all hidden>انتخاب همهٔ عضویت‌های بررسی‌شده</button>
<table class="history-table">
<thead><tr><th scope="col">تصمیم</th><th scope="col">هنرجو</th><th scope="col">بازهٔ پیشنهادی</th></tr></thead>
<tbody>
<?php foreach ($dated as $index=>$p):
    $begin = max($from,$p['valid_from']);
    $end = (new DateTimeImmutable(min($until,$p['valid_until'] ?? $until)))->modify('-1 day')->format('Y-m-d');
?>
<tr data-review-row data-key="members-<?=$index?>" data-review-value="<?=e(json_encode(['student'=>(string)$p['id'],'start'=>$begin,'end'=>$end]))?>">
<td><label class="history-choice"><input type="checkbox" data-include aria-label="<?=e('تأیید '.full_name($p).'، از '.jalali_date_display($begin))?>"><span>تأیید</span></label>
<label class="history-choice"><input type="checkbox" data-exclude aria-label="<?=e('کنارگذاری '.full_name($p).'، از '.jalali_date_display($begin))?>"><span>کنارگذاری</span></label></td>
<td><?=e(full_name($p))?><small><?=e(persian_digits($p['student_code']))?></small></td>
<td><span class="history-date"><?=e(jalali_date_display($begin))?></span> تا <span class="history-date"><?=e(jalali_date_display($end))?></span></td>
</tr>
<?php endforeach; ?>
</tbody></table>
<?php endif; ?>
<details class="history-advanced" data-advanced="members" <?=$undated?'open':''?>>
<summary>عضویت‌های نیازمند بررسی و اصلاحات فهرست</summary>
<?php if ($undated): ?><p>برای این هنرجویان در بازهٔ انتخابی سابقهٔ قابل پیشنهاد پیدا نشد. تاریخ عضویت را از روی مدرک بررسی کنید.</p><ul><?php foreach ($undated as $p): ?><li><?=e(full_name($p).' · '.persian_digits($p['student_code']))?></li><?php endforeach; ?></ul><?php endif; ?>
<p>بازه‌های تاریخ‌دار سامانه، ورود، انتقال و وقفهٔ ثبت‌شده را حفظ می‌کنند. برای اصلاح تاریخ یا تعیین تکلیف هنرجوی بدون سابقهٔ تاریخ‌دار، بازه‌های عضویت و کنارگذاری را با مدرک وارد کنید تا تمام روزهای مورد بررسی پوشش داده شوند.</p>
<div data-extra-rows></div>
<button type="button" class="btn secondary small" data-add-row>افزودن بازهٔ عضویت یا کنارگذاری</button>
<label class="history-choice history-empty"><input type="checkbox" data-empty-roster><span>مدرک نشان می‌دهد این کلاس در این بازه هنرجوی فعال نداشت.</span></label>
<template>
<div class="history-extra" data-review-row>
<div class="history-controls">
<label class="history-field">هنرجو<select class="filter-control" data-review-field="student" required>
<option value="">انتخاب کنید</option><?php foreach ($people as $p): ?><option value="<?=(int)$p['id']?>"><?=e(full_name($p).' · '.persian_digits($p['student_code']))?></option><?php endforeach; ?>
</select></label>
<label class="history-field">تصمیم<select class="filter-control" data-review-field="decision"><option value="include">تأیید عضویت</option><option value="exclude">کنارگذاری با مدرک</option></select></label>
<div class="history-field"><label class="history-extra-label">اولین روز بازه</label><input class="jalali-date filter-control" data-review-field="start" required></div>
<div class="history-field"><label class="history-extra-label">آخرین روز بازه (شامل این روز)</label><input class="jalali-date filter-control" data-review-field="end" required></div>
</div>
<button type="button" class="btn secondary small" data-remove-row>برداشتن بازهٔ عضویت</button>
</div>
</template>
</details>
</div>
</section>
<?php endforeach; ?>
<section class="card">
<h2>تأیید و فعال‌سازی</h2>
<div class="history-controls">
<div class="history-field"><label for="history-source">منبع بررسی</label><select id="history-source" name="source_type" class="filter-control">
<?php foreach (['review'=>'مدیر، بر پایهٔ سوابق موجود سامانه','school'=>'مدارک مدرسه','register'=>'دفتر کلاس'] as $key=>$label): ?><option value="<?=$key?>" <?=$sourceType===$key?'selected':''?>><?=e($label)?></option><?php endforeach; ?>
</select></div>
<div class="history-field" data-source-reference><label for="history-source-ref">عنوان یا مرجع مدرک</label><input id="history-source-ref" class="filter-control" name="source_ref" maxlength="180" value="<?=e($sourceRef)?>"></div>
<div class="history-field"><label for="history-reason">دلیل</label><select id="history-reason" name="reason_type" class="filter-control">
<?php foreach (['activation'=>'فعال‌سازی ثبت گذشته','change'=>'تغییر برنامه یا فهرست','missing'=>'تکمیل سوابق بررسی‌شده'] as $key=>$label): ?><option value="<?=$key?>" <?=$reasonType===$key?'selected':''?>><?=e($label)?></option><?php endforeach; ?>
</select></div>
<details class="history-advanced history-wide" <?=$kind!=='both'?'open':''?>><summary>تأیید جداگانهٔ برنامه یا فهرست</summary>
<div class="history-field"><label for="history-kind">دامنهٔ تأیید</label><select name="kind" id="history-kind" class="filter-control">
<?php foreach (['both'=>'برنامه و فهرست','timetable'=>'فقط برنامه','roster'=>'فقط فهرست'] as $key=>$label): ?><option value="<?=$key?>" <?=$kind===$key?'selected':''?>><?=e($label)?></option><?php endforeach; ?>
</select></div></details>
</div>
<label class="history-choice history-reviewed"><input name="reviewed" value="yes" type="checkbox" required><span>ردیف‌های انتخاب‌شده و استثناهای همین بازه را بررسی کردم و درستی آن‌ها را تأیید می‌کنم.</span></label>
<noscript><p>برای انتخاب ردیف‌های بررسی‌شده و فعال‌سازی، جاوااسکریپت مرورگر را روشن کنید.</p></noscript>
<button class="btn" type="submit" data-confirm-history disabled>فعال‌سازی ثبت گذشته</button>
</section>
</form>
<?php endif; ?>
<?php endif; ?>
</div>
<script src="<?=e(url('assets/js/attendance-history.js'))?>" defer></script>
