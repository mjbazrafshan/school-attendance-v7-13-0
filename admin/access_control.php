<?php
/**
 * راهنمای فایل: admin/access_control.php
 * مسئولیت: رابط مدیریت مجوز سمت و فرد، اعطای عملیات مستقل و ثبت تغییرات در دفتر ممیزی.
 * مسیر اجرا: نیازمند مجوز صفحه در require_admin یا require_real_admin؛ POST فقط با مجوز عملیات.
 * وابستگی‌های مستقیم: /../includes/app.php, /../includes/footer.php, /../includes/header.php.
 * جدول‌های اشاره‌شده در SQL این فایل: admin_permission_audit, admin_position_permissions, admin_user_permissions, personnel_positions, personnel_profiles, users.
 * راهنمای گام‌به‌گام ارتباط فایل‌ها: docs/FILE_MAP_FA.md و docs/ARCHITECTURE_FA.md.
 */

require __DIR__.'/../includes/app.php';
$actor=require_real_admin();
$pageTitle='مجوزهای دسترسی پرسنل';
$pages=admin_permission_catalog();
$operations=admin_operation_catalog();
// هر کلید عملیات همان جدول مجوزهای قدیمی را به کار می‌برد؛ مهاجرت SQL لازم نیست.
// مجوزهای قدیمی فقط اجازهٔ مشاهده هستند، نه ثبت یا تغییر.
$catalog=$pages;
foreach ($operations as $opKey=>$entry) {
    $catalog[$opKey]=['اقدام: '.$entry[1].' ('.($pages[$entry[0]][0]??$entry[0]).')',[]];
}
$positions=$pdo->query("SELECT id,title FROM personnel_positions WHERE active=1 ORDER BY title")->fetchAll();
$personnel=$pdo->query("SELECT u.id,u.username,u.first_name,u.last_name,COALESCE(pp.custom_position_title,pos.title,'بدون سمت') AS position_title FROM users u LEFT JOIN personnel_profiles pp ON pp.user_id=u.id LEFT JOIN personnel_positions pos ON pos.id=pp.position_id WHERE u.role='teacher' ORDER BY u.active DESC,u.last_name,u.first_name")->fetchAll();
$kind=($_GET['kind']??'position')==='user'?'user':'position';
$targetId=(int)($_GET['target']??0);
if($targetId<1) $targetId=(int)(($kind==='position'?$positions:$personnel)[0]['id']??0);
$validTargets=array_column($kind==='position'?$positions:$personnel,'id');
if($targetId>0 && !in_array($targetId,array_map('intval',$validTargets),true))$targetId=0;
if(is_post()){
    verify_csrf();
    $kind=post_string('kind',16);$targetId=(int)($_POST['target_id']??0);
    try{
        if(!in_array($kind,['position','user'],true)||$targetId<1)throw new RuntimeException('سمت یا فرد انتخاب‌شده نامعتبر است.');
        $q=$pdo->prepare($kind==='position'?'SELECT id FROM personnel_positions WHERE id=? AND active=1':"SELECT id FROM users WHERE id=? AND role='teacher'");
        $q->execute([$targetId]);if(!$q->fetchColumn())throw new RuntimeException('فرد یا سمت انتخاب‌شده یافت نشد.');
        $values=$_POST['permissions']??[];
        if(!is_array($values)) throw new RuntimeException('مجوزهای انتخابی معتبر نیستند.');
        foreach(array_keys($values) as $key)if(!isset($catalog[$key]))throw new RuntimeException('مجوز ناشناخته ارسال شده است.');
        $pdo->beginTransaction();
        $oldQuery=$pdo->prepare($kind==='position'?'SELECT permission_key FROM admin_position_permissions WHERE position_id=? FOR UPDATE':'SELECT permission_key,is_allowed FROM admin_user_permissions WHERE user_id=? FOR UPDATE');
        $oldQuery->execute([$targetId]);
        $before=$oldQuery->fetchAll(PDO::FETCH_ASSOC);
        if($kind==='position'){
            $pdo->prepare('DELETE FROM admin_position_permissions WHERE position_id=?')->execute([$targetId]);
            $stmt=$pdo->prepare('INSERT INTO admin_position_permissions(position_id,permission_key) VALUES(?,?)');
            foreach(array_keys($values) as $key)if($values[$key]==='allow')$stmt->execute([$targetId,$key]);
        } else {
            $pdo->prepare('DELETE FROM admin_user_permissions WHERE user_id=?')->execute([$targetId]);
            $stmt=$pdo->prepare('INSERT INTO admin_user_permissions(user_id,permission_key,is_allowed) VALUES(?,?,?)');
            foreach($values as $key=>$state)if(in_array($state,['allow','deny'],true))$stmt->execute([$targetId,$key,$state==='allow'?1:0]);
        }
        $afterQuery=$pdo->prepare($kind==='position'?'SELECT permission_key FROM admin_position_permissions WHERE position_id=?':'SELECT permission_key,is_allowed FROM admin_user_permissions WHERE user_id=?');
        $afterQuery->execute([$targetId]);
        $after=$afterQuery->fetchAll(PDO::FETCH_ASSOC);
        $pdo->prepare('INSERT INTO admin_permission_audit(actor_user_id,subject_kind,subject_id,previous_grants,current_grants) VALUES(?,?,?,?,?)')->execute([
            (int)$actor['id'],$kind,$targetId,
            json_encode($before,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
            json_encode($after,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)
        ]);
        $pdo->commit();set_flash('success','مجوزهای دسترسی ذخیره شدند.');
    } catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();set_flash('error',$e instanceof RuntimeException?$e->getMessage():'ذخیره مجوزها ناموفق بود.');}
    redirect('admin/access_control.php?kind='.($kind==='user'?'user':'position').'&target='.$targetId);
}
$current=[];
if($targetId>0){
    $q=$pdo->prepare($kind==='position'?'SELECT permission_key FROM admin_position_permissions WHERE position_id=?':'SELECT permission_key,is_allowed FROM admin_user_permissions WHERE user_id=?');$q->execute([$targetId]);
    foreach($q->fetchAll() as $row)$current[$row['permission_key']]=$kind==='position'?'allow':((int)$row['is_allowed']===1?'allow':'deny');
}
// پیش‌نمایش دقیق مجوزهای مؤثر فرد انتخاب‌شده (صرفاً خواندنی).
// برای مدیر این ابزار کمک می‌کند تفاوت مجوز سمت، استثنای فرد و نقش را ببیند.
$effectivePreview=null;
if($kind==='user' && $targetId>0) {
    $profileQuery=$pdo->prepare("SELECT u.id,u.role,u.active,pp.position_id,pos.title AS position_title,pos.active AS position_active
        FROM users u LEFT JOIN personnel_profiles pp ON pp.user_id=u.id
        LEFT JOIN personnel_positions pos ON pos.id=pp.position_id WHERE u.id=? LIMIT 1");
    $profileQuery->execute([$targetId]);
    $effectiveActor=$profileQuery->fetch();
    if($effectiveActor) {
        $effectiveGrants=[];
        foreach(array_keys($pages) as $pageKey) {
            $effectiveGrants[$pageKey]=admin_can_permission($pdo,$effectiveActor,$pageKey);
        }
        foreach(array_keys($operations) as $operationKey) {
            $effectiveGrants[$operationKey]=admin_can_operation($pdo,$effectiveActor,$operationKey);
        }
        $effectivePreview=['actor'=>$effectiveActor,'grants'=>$effectiveGrants];
    }
}
require __DIR__.'/../includes/header.php';
?>
<section class="card"><h2>واگذاری دسترسی به قسمت‌های مدیریت</h2>
<p class="help-text">برای هر بخش، ابتدا «مشاهده» را مجاز کنید و سپس هر عملیات مثل افزودن، ویرایش یا حذف را جداگانه مجاز نمایید. مجوز فردی بر مجوز سمت اولویت دارد. سمت غیرفعال هیچ مجوزی منتقل نمی‌کند. مجوزهای قدیمی، پس از این ارتقا، فقط دسترسی مشاهده می‌دهند.</p>
<div class="actions"><a class="btn <?=$kind==='position'?'':'secondary'?>" href="<?=e(url('admin/access_control.php?kind=position'))?>">مجوز بر اساس سمت</a><a class="btn <?=$kind==='user'?'':'secondary'?>" href="<?=e(url('admin/access_control.php?kind=user'))?>">مجوز فردی</a></div>
<form method="get" class="filters" style="margin:16px 0"><input type="hidden" name="kind" value="<?=e($kind)?>"><div class="filter-item"><label for="target">انتخاب <?= $kind==='position'?'سمت':'فرد' ?></label><select id="target" name="target" onchange="this.form.submit()">
<?php foreach($kind==='position'?$positions:$personnel as $option):?><option value="<?=(int)$option['id']?>" <?=$targetId===(int)$option['id']?'selected':''?>><?=e($kind==='position'?$option['title']:trim($option['first_name'].' '.$option['last_name']).' — '.$option['position_title'].' ('.$option['username'].')')?></option><?php endforeach;?></select></div><button class="btn secondary">نمایش</button></form>
<?php if($targetId>0):?><form method="post"><?=csrf_field()?><input type="hidden" name="kind" value="<?=e($kind)?>"><input type="hidden" name="target_id" value="<?=$targetId?>">
<div class="actions" style="margin-top:14px"><button type="button" id="grant-all-operations" class="btn secondary">اعطای مشاهدهٔ همه صفحات (بدون عملیات)</button><button type="button" id="reset-operations" class="btn secondary">بازنشانی انتخاب‌ها</button></div>
<div class="permission-grid">
<?php foreach($catalog as $key=>$definition):?><div class="permission-option" <?=isset($operations[$key])?'data-operation="1"':''?>><strong><?=e($definition[0])?></strong><div class="permission-choice">
<label><input type="radio" name="permissions[<?=e($key)?>]" value="inherit" <?=!isset($current[$key])?'checked':''?>><?= $kind==='position'?'بدون دسترسی':'ارث‌بری' ?></label>
<label><input type="radio" name="permissions[<?=e($key)?>]" value="allow" <?=($current[$key]??'')==='allow'?'checked':''?>>مجاز</label>
<?php if($kind==='user'):?><label><input type="radio" name="permissions[<?=e($key)?>]" value="deny" <?=($current[$key]??'')==='deny'?'checked':''?>>ممنوع</label><?php endif;?></div></div><?php endforeach;?></div>
<div class="note">تنظیمات سراسری، پاک‌سازی، تغییر ساختار سازمانی، واگذاری مجوزهای انضباطی و بازنشانی رمز حساب‌های دانش‌آموزان فقط برای مدیر اصلی است. انجام عملیات نیازمند هم‌زمان مجوز مشاهدهٔ صفحه و همان عملیات است.</div>
<div class="actions"><button class="btn" type="submit">ذخیره مجوزها</button></div></form>
<?php else:?><p class="empty">ابتدا یک فرد یا سمت تعریف کنید.</p><?php endif;?></section>
<script>
(()=>{const form=document.querySelector('form[method="post"]');if(!form)return;
const select=(value)=>{form.querySelectorAll('input[type="radio"][value="'+value+'"]').forEach(el=>{el.checked=true;});};
document.getElementById('grant-all-operations')?.addEventListener('click',()=>{form.querySelectorAll('.permission-option').forEach(box=>{if(!box.dataset.operation)box.querySelector('input[type=radio][value=allow]')?.click();});});
document.getElementById('reset-operations')?.addEventListener('click',()=>select('inherit'));
})();
</script>
<?php if($effectivePreview): ?>
<section class="card"><h2>مجوزهای مؤثر این همکار</h2>
<p class="help-text">این فهرست با همان منطق احراز مجوز سمت سرور ساخته می‌شود؛ صرف دیدن یک صفحه به معنی اجازهٔ ثبت در آن نیست. اگر حساب یا سمت غیرفعال باشد مجوزها متوقف می‌شوند.</p>
<?php if((int)$effectivePreview['actor']['active']!==1): ?><div class="alert alert-warning">این حساب غیرفعال است و حق استفاده از سامانه ندارد.</div><?php endif; ?>
<div class="table-wrap"><table><thead><tr><th>بخش/عملیات</th><th>مجوز مؤثر</th></tr></thead><tbody>
<?php foreach($catalog as $permissionKey=>$definition): ?>
<tr><td><?=e($definition[0])?><small class="table-subtext"><?=e($permissionKey)?></small></td>
<td><?=!empty($effectivePreview['grants'][$permissionKey])?'<span class="badge success">مجاز</span>':'<span class="badge">ممنوع</span>'?></td></tr>
<?php endforeach; ?>
</tbody></table></div></section>
<?php endif; ?>
<?php require __DIR__.'/../includes/footer.php'; ?>
