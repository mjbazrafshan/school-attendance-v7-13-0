'use strict';
// Run only against an isolated, authenticated synthetic administrator fixture
// with confirmed lessons from 1 Mehr, two or more subjects and multiple teachers.
const assert = require('node:assert/strict');
module.exports = async function attendanceAccessRegression(page, output) {
  const url = new URL(page.url());
  assert.equal(url.hostname,'127.0.0.1');
  assert.equal(url.pathname,'/admin/attendance_access.php');
  const capture = async name => {
    for (const width of [320,375,768,1280]) {
      await page.setViewportSize({width,height:900});
      await page.evaluate(() => document.fonts.ready);
      const issues = await page.evaluate(() => {
        const bad = [];
        if (document.documentElement.scrollWidth > innerWidth) bad.push('page overflow');
        const nodes = [...document.querySelectorAll('.ha button,.ha .btn,.ha summary,.ha input,.ha select,.ha-actions span,.ha-tabs a')];
        const shown = nodes.filter(el => !el.closest('details:not([open]) .ha-pick') && el.offsetWidth > 2 && el.offsetHeight > 2 && el.getClientRects().length);
        for (const [i,el] of shown.entries()) {
          const a = el.getBoundingClientRect();
          if (a.x < -1 || a.right > innerWidth+1) bad.push('overflow '+el.outerHTML.slice(0,40));
          for (const other of shown.slice(i+1)) {
            if (el.closest('.jalali-picker-wrap')?.contains(other)) continue;
            const b = other.getBoundingClientRect();
            if (Math.min(a.right,b.right)-Math.max(a.left,b.left)>2 && Math.min(a.bottom,b.bottom)-Math.max(a.top,b.top)>2) {
              bad.push('overlap '+el.tagName+' '+other.tagName);
            }
          }
        }
        return bad;
      });
      console.log(name,width,issues);
      await page.screenshot({path:output+'/'+name+'-'+width+'.png',fullPage:true});
      assert.deepEqual(issues,[]);
    }
  };
  assert.match(await page.locator('#ha-from').inputValue(),/\/۰۷\/۰۱$/);
  await capture('admin');
  await page.setViewportSize({width:320,height:900});
  await page.locator('#ha-from').scrollIntoViewIfNeeded();
  await page.evaluate(() => new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
  await page.locator('#ha-from').press('Enter');
  const calendar=page.getByRole('dialog',{name:'تقویم شمسی'}).filter({visible:true});
  await calendar.waitFor();
  const box=await calendar.boundingBox();
  assert(box.x>=0 && box.x+box.width<=320);
  await page.keyboard.press('Escape');
  const one = async field => {
    const group=page.locator('[data-group='+field+']');
    await group.locator('summary').click();
    await group.locator('[data-set=none]').click();
    const label=group.locator('label:visible').first();
    const title=await label.innerText();
    await group.locator('[type=search]').fill(title.trim());
    await label.click();
    assert.equal(await group.locator('input:checked:enabled').count(),1);
    await group.locator('[type=search]').fill('');
    if (field==='teachers') await capture('selection');
    await group.locator('summary').click();
  };
  const submit=async () => {
    await page.locator('#ha-form [type=submit]').click();
    await page.locator('.ha-confirm').waitFor();
  };
  const save=async () => {
    await page.locator('.ha-confirm button').click();
    await page.waitForURL('**/attendance_access.php?view=status');
  };
  await one('classes');
  await one('subjects');
  await one('teachers');
  await page.locator('#ha-duration').selectOption('year');
  await submit();
  await save();
  await page.goto(url.href);
  await submit();
  assert.match(await page.locator('.ha-stats strong').nth(1).innerText(),/[۱-۹]/);
  await capture('preview');
  await save();
  await capture('status');
  await page.goto(url.href);
  await page.locator('[value=close]+span').click();
  await submit();
  assert(await page.locator('[name=confirm_loss]').isVisible());
  await page.locator('[name=confirm_loss]').check();
  await save();
  assert(await page.getByText('لغوشده',{exact:true}).first().isVisible());
  await page.goto(url.href+'?view=history');
  await capture('history');
};
