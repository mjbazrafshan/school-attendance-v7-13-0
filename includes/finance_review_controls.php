<?php
/** Included in the discount and refund review tables. */
if ($approvalPolicy===null): ?>
<p>سیاست مالی نیازمند بررسی مسئول سامانه است. تأیید این درخواست متوقف است.</p>
<?php return; endif;
$ownRequest = (int)$r['requested_by']===(int)$actor['id'];
$requestId = (int)$r['id'];
$token = $ownRequest ? FinanceApprovalPolicy::pendingToken((int)$actor['id'],$approvalKind,$requestId) : null;
?>
<form method="post" class="form-grid">
    <?=csrf_field()?>
    <input type="hidden" name="student_id" value="<?=$studentId?>">
    <input type="hidden" name="year_id" value="<?=$yearId?>">
    <input type="hidden" name="request_id" value="<?=$requestId?>">
    <?php if ($ownRequest && $approvalPolicy['mode']===FinanceApprovalPolicy::DUAL): ?>
        <p>در حالت دومدیر، تأیید این درخواست به مدیر دیگری نیاز دارد.</p>
    <?php elseif ($ownRequest && $token===null): ?>
        <label>رمز عبور فعلی <input type="password" name="password" autocomplete="current-password" required></label>
        <button class="btn small" name="action" value="reconfirm">بررسی رمز برای تأیید درخواست</button>
    <?php else: ?>
        <?php if ($token!==null): ?>
            <input type="hidden" name="confirmation" value="<?=e($token)?>">
            <p>تأیید مجدد تا سه دقیقه و برای یک بار معتبر است.</p>
        <?php endif; ?>
        <label>دلیل تأیید <input name="review_note" maxlength="500" required></label>
        <button class="btn small" name="action" value="approve">تأیید قطعی</button>
    <?php endif; ?>
    <button class="btn secondary small" name="action" value="reject" formnovalidate>رد درخواست</button>
</form>
