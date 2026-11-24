<?php
/**
 * راهنمای فایل: includes/teacher_bottom_nav.php
 * مسئولیت: ارائهٔ تابع‌های کمکی منطق کسب‌وکار برای بخش‌های دیگر سامانه.
 * مسیر اجرا: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود.
 * وابستگی‌های مستقیم: بدون require مستقیم در متن فایل.
 * جدول‌های اشاره‌شده در SQL این فایل: کوئری مستقیم ندارد یا کوئری در فایل کمکی است.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

/** Accessible mobile navigation shared by all teacher pages. */
?>
<nav class="teacher-bottom-nav" aria-label="دسترسی سریع دبیر">
  <a href="<?=e(url('teacher/index.php'))?>" <?=in_array($teacherCurrentPage,['index.php','attendance.php'],true)?'aria-current="page"':''?>><svg aria-hidden="true" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18M8 14h3m2 0h3m-8 4h3"/></svg><span>برنامه</span></a>
  <a href="<?=e(url('teacher/grades.php'))?>" <?=$teacherCurrentPage==='grades.php'?'aria-current="page"':''?>><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M12 6c-3-2-6-2-9-2v15c3 0 6 0 9 2 3-2 6-2 9-2V4c-3 0-6 0-9 2zm0 0v15"/></svg><span>نمرات</span></a>
  <a href="<?=e(url('teacher/discipline.php'))?>" <?=$teacherCurrentPage==='discipline.php'?'aria-current="page"':''?>><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M4 3v18M4 4h16l-4 6 4 6H4"/></svg><span>انضباط</span></a>
  <a href="<?=e(url('teacher/personnel.php'))?>" <?=$teacherCurrentPage==='personnel.php'?'aria-current="page"':''?>><svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="12" cy="7" r="3"/><path d="M6 21v-2a6 6 0 0 1 12 0v2M3 10h2m14 0h2"/></svg><span>پرسنل</span></a>
  <a href="<?=e(url('teacher/workload.php'))?>" <?=$teacherCurrentPage==='workload.php'?'aria-current="page"':''?>><svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg><span>ساعات</span></a>
</nav>
