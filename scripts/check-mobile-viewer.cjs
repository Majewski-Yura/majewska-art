// Run with Playwright after starting the local site: node scripts/check-mobile-viewer.cjs
const { chromium } = require('playwright');
const assert = require('node:assert/strict');

(async () => {
  const browser = await chromium.launch({executablePath: process.env.CHROME_PATH || undefined});
  try {
    const page = await browser.newPage({
      isMobile: true, hasTouch: true, reducedMotion: 'reduce', viewport: {width: 393, height: 751}
    });
    await page.goto(process.argv[2] || 'http://localhost:8000/', {waitUntil: 'domcontentloaded'});
    const viewer = page.locator('#art-viewer');
    const archive = page.locator('.arc .ph').first();
    const available = page.locator('.work .ph').first();
    await page.locator('#site-preloader').waitFor({state: 'detached'});
    const brand = page.locator('header.top .brand');
    assert(await brand.evaluate(a => {
      const style = getComputedStyle(a);
      const rect = a.getBoundingClientRect();
      return style.fontFamily.includes('Great Vibes') && style.whiteSpace === 'nowrap' &&
        rect.height >= 44 && rect.right < innerWidth / 2 - 60 &&
        document.querySelector('#fav-open').getBoundingClientRect().left > innerWidth / 2 + 60;
    }));
    await page.locator('.burger').tap();
    await page.locator('#mnav a[href="#works"]').tap();
    const strip = page.locator('#works-list');
    await strip.evaluate(n => n.scrollIntoView({block: 'center'}));
    const area = await strip.boundingBox();
    const client = await page.context().newCDPSession(page);
    const touch = (type,x) => client.send('Input.dispatchTouchEvent', {
      type, touchPoints: x ? [{x, y: area.y + 140}] : []
    });
    await touch('touchStart', 305);
    for (let x = 285; x >= 105; x -= 20) {
      await touch('touchMove', x);
      await page.waitForTimeout(22);
    }
    await page.waitForTimeout(100);
    await touch('touchEnd');
    await page.waitForFunction(() => document.querySelector('#works-list').scrollLeft > 100);
    await page.waitForFunction(() => Math.abs(document.querySelectorAll('.work')[1].getBoundingClientRect().left -
      document.querySelector('#works .head').getBoundingClientRect().left) < 1);
    assert(await viewer.isHidden());
    assert.equal(await page.locator('#archive-list').evaluate(n => n.scrollLeft), 0);
    const offset = await strip.evaluate(n => n.scrollLeft);
    const layout = page.locator('.works-controls .arc-layout');
    await layout.tap();
    assert.equal(await strip.evaluate(n => getComputedStyle(n).gridTemplateColumns.split(' ').length), 2);
    assert(!await page.locator('#archive-list.is-grid').count());
    await layout.tap();
    assert.equal(await strip.evaluate(n => n.scrollLeft), offset);
    await page.locator('.works-controls [data-dir="-1"]').tap();
    await page.waitForFunction(() => document.querySelector('#works-list').scrollLeft === 0);
    assert(await page.locator('.works-controls [data-dir="-1"]').isDisabled());
    console.log('Mobile header, stock swipe, independent grids and scroll restoration passed.');
    let controls;
    // Opening from a card omits the direct-link flag. This used to toggle desktop mode on alternate taps.
    for (const card of [archive, archive, available, archive]) {
      await card.tap();
      await viewer.waitFor({state: 'visible'});
      assert.equal(await viewer.locator('.av-head #av-share:visible').count(), 1);
      assert(await viewer.locator('.av-zoom').isVisible());
      const bounds = await viewer.locator('.av-actions button').evaluateAll(buttons =>
        buttons.map(button => {
          const {x, y, width, height} = button.getBoundingClientRect();
          return [x, y, width, height];
        })
      );
      assert.equal(bounds.length, 2);
      assert.equal(bounds[0][1], bounds[1][1]);
      if (controls) assert.deepEqual(bounds, controls);
      else controls = bounds;
      await viewer.locator('#av-close').tap();
      await viewer.locator('#av-share').waitFor({state: 'detached'});
    }
    console.log('Mobile controls stayed in place on repeated opens.');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
