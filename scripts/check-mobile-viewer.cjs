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
