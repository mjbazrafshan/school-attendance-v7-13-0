<?php
/**
 * راهنمای فایل: includes/footer.php
 * مسئولیت: پایان صفحه، فایل‌های JS و نوارهای کاربری وابسته به نقش.
 * مسیر اجرا: فایل کمکی؛ توسط صفحهٔ فراخوان وارد می‌شود.
 * وابستگی‌های مستقیم: بدون require مستقیم در متن فایل.
 * جدول‌های اشاره‌شده در SQL این فایل: کوئری مستقیم ندارد یا کوئری در فایل کمکی است.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */
 if (($navUser['role'] ?? '') === 'student'): ?>
<?php if ((int)($navUser['must_change_password'] ?? 0) !== 1): ?>
<nav class="student-bottom-nav" aria-label="دسترسی سریع دانش‌آموز">
  <a href="<?=e(url('student/index.php'))?>" <?= $studentCurrentPage === 'index.php' ? 'aria-current="page"' : '' ?>><svg aria-hidden="true" viewBox="0 0 24 24"><path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/></svg><span>خانه</span></a>
  <a href="<?=e(url('student/schedule.php'))?>" <?= $studentCurrentPage === 'schedule.php' ? 'aria-current="page"' : '' ?>><svg aria-hidden="true" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18M8 14h3m2 0h3m-8 4h3"/></svg><span>برنامه</span></a>
  <a href="<?=e(url('student/attendance.php'))?>" <?= $studentCurrentPage === 'attendance.php' ? 'aria-current="page"' : '' ?>><svg aria-hidden="true" viewBox="0 0 24 24"><rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h5m-5 5 2 2 5-5"/></svg><span>حضور من</span></a>
  <a href="<?=e(url('student/grades.php'))?>" <?= $studentCurrentPage === 'grades.php' ? 'aria-current="page"' : '' ?>><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M12 6c-3-2-6-2-9-2v15c3 0 6 0 9 2 3-2 6-2 9-2V4c-3 0-6 0-9 2zm0 0v15"/></svg><span>نمرات</span></a>
  <a href="<?=e(url('student/password.php'))?>" <?= $studentCurrentPage === 'password.php' ? 'aria-current="page"' : '' ?>><svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/></svg><span>حساب</span></a>
</nav>
<?php endif; ?>
<?php endif; ?>
<footer class="footer"><div><?=e(school_brand_title($pdo))?><?php $schoolContact=school_profile($pdo); if($schoolContact['phone']!==''): ?> · تلفن: <?=e(persian_digits($schoolContact['phone']))?><?php endif; ?><?php if($schoolContact['address']!==''): ?> · <?=e($schoolContact['address'])?><?php endif; ?></div><div>نسخه <?= e(APP_VERSION) ?></div></footer>
</main>
<script src="<?=e(url('assets/js/persian-numerals.js?v='.rawurlencode(APP_VERSION)))?>" defer></script>
<?php if (($navUser['role'] ?? '') !== 'student'): ?><script src="<?= e(url('assets/js/jalali-datepicker.js?v=3.0')) ?>" defer></script><?php endif; ?>
</body>
</html>
