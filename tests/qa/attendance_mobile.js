'use strict';
// Playwright regression helper. The caller supplies an authenticated, disposable
// loopback fixture opened on a NEW historical lesson with at least 30 synthetic pupils.
const assert = require('node:assert/strict');

module.exports = async function checkAttendanceControls(page, output, lessonDate) {
  const url = new URL(page.url());
  assert.equal(url.hostname, '127.0.0.1');
  assert.equal(url.pathname, '/teacher/attendance.php');
  assert.equal(url.searchParams.get('date'), lessonDate);
  assert(url.searchParams.has('confirmed_slot'));
  const count = await page.locator('#attendance-form .student-attendance').count();
  assert(count >= 30);
  const date = await page.locator('.attendance-overview-stats strong').nth(1).innerText();
  const button = page.locator('#attendance-form button[type=submit]');
  const results = [];
  for (const width of [320,375,768,1280]) {
    await page.setViewportSize({width,height:800});
    for (const position of ['mid','end']) {
      const expected = results.length ? 'ذخیرهٔ اصلاح حضور و غیاب ' : 'ثبت حضور و غیاب ';
      assert.equal((await button.innerText()).trim(),expected + date);
      if (!results.length) await page.locator('#all-present').click();
      else await page.locator('.student-attendance').first()
        .locator(results.length%2 ? '.late-choice' : '.present-choice').click();
      await page.evaluate(async pos => {
        await document.fonts.ready;
        window.scrollTo({top:document.documentElement.scrollHeight*(pos==='mid' ? .45 : 1),behavior:'instant'});
        await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
      },position);
      const hit = await button.evaluate(btn => {
        const b=btn.getBoundingClientRect();
        const nav=document.querySelector('.teacher-bottom-nav');
        const n=nav.getBoundingClientRect();
        const x=b.left+b.width/2, y=b.top+b.height/2;
        return {x,y,rtl:document.documentElement.dir,scroll:document.documentElement.scrollWidth,
          top:b.top,bottom:b.bottom,navTop:n.height ? n.top : innerHeight,
          clickable:btn.contains(document.elementFromPoint(x,y)),
          navClickable:n.height>0 && nav.contains(document.elementFromPoint(n.width/2,n.top+n.height/2))};
      });
      assert.equal(hit.rtl,'rtl');
      assert.equal(hit.scroll,width);
      assert(hit.top>=0 && hit.bottom<=hit.navTop && hit.clickable);
      assert.equal(hit.navClickable,width<=860);
      await page.screenshot({path:output+'/toolbar-'+position+'-'+width+'.png'});
      // A raw pointer click cannot silently auto-scroll a covered button into view.
      const saved = page.waitForResponse(r => r.url()===page.url() && r.request().method()==='POST');
      await page.mouse.click(hit.x,hit.y);
      assert.equal((await saved).status(),302);
      await page.getByText('با ثبت تاریخچه تغییرات ذخیره شد.',{exact:false}).waitFor();
      await page.waitForLoadState('load');
      assert.equal(await page.locator('#attendance-form .student-attendance').count(),count);
      assert.equal((await button.innerText()).trim(),'ذخیرهٔ اصلاح حضور و غیاب '+date);
      results.push({width,position,count,...hit});
    }
  }
  await page.setViewportSize({width:375,height:800});
  await page.locator('.teacher-bottom-nav a[href*="teacher/index.php"]').first().click();
  assert.equal(new URL(page.url()).pathname,'/teacher/index.php');
  return results;
};
