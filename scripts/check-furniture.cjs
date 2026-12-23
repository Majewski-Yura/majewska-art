// Run against the local site with Playwright and Chromium.
const assert = require('node:assert/strict');
const path = require('node:path');
const { chromium } = require('playwright');

(async () => {
  const browser = await chromium.launch({executablePath: process.env.CHROME_PATH || undefined});
  try {
    const page = await browser.newPage({
      isMobile: true, hasTouch: true, reducedMotion: 'reduce', viewport: {width: 390, height: 844}
    });
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    const base = new URL(process.argv[2] || 'http://localhost:8000/');
    base.searchParams.set('art', 'zolotoy-moment-lebedya');
    await page.goto(base.href, {waitUntil: 'domcontentloaded'});
    const works = await page.locator('#site-data').evaluate(el => JSON.parse(el.textContent).works);
    works.sort((a,b) => (a.status === 'archive') - (b.status === 'archive'));
    const first = works.findIndex(w => w.slug === 'zolotoy-moment-lebedya');
    assert(first >= 0);
    const photo = path.join(__dirname, '../interiors/bed-wall.jpg');
    const tap = selector => page.locator(selector).tap();
    const field = page.locator('#measure-cm');
    const apply = page.locator('#measure-apply');
    const checkSize = async (width, height) => {
      const scene = await page.locator('.wall-scene').boundingBox();
      const art = await page.locator('.wall-art').boundingBox();
      // The reference spans 60% of the photo and represents 200 cm.
      const pixelsPerCm = scene.width * .6 / 200;
      assert(Math.abs(art.width - width * pixelsPerCm) < 1, 'width for ' + width);
      assert(Math.abs(art.height - height * pixelsPerCm) < 1, 'height for ' + height);
    };
    await tap('#av-wall');
    await page.locator('.upload input').setInputFiles(photo);
    const hint = page.locator('#sc-scale-hint');
    await hint.waitFor({state:'visible'});
    await tap('#sc-measure');
    const box = await page.locator('#measure-photo').boundingBox();
    const edge = x => page.touchscreen.tap(box.x + box.width * x, box.y + box.height * .6);
    await edge(.2);
    await field.fill('200');
    assert(await apply.isDisabled());
    await edge(.8);
    await field.fill('0');
    assert(await apply.isDisabled());
    await field.fill('200');
    await apply.tap();
    assert(await hint.isHidden());
    for (let i = 0; i < works.length; i++) {
      const w = works[(first + i) % works.length];
      assert.equal(await page.locator('#sc-title').textContent(), w.title);
      await checkSize(w.w, w.shape === 'round' ? w.w : w.h);
      await tap('#room .sw-next');
    }
    await tap('#sc-measure');
    await field.fill('120,5');
    await tap('#measure-cancel');
    await checkSize(works[first].w, works[first].h);
    await page.locator('#sc-size').press('ArrowRight');
    assert(!await page.locator('#sc-measure.active').count());
    assert(await hint.isVisible());
    assert.match(await hint.textContent(), /вручную/);
    await tap('#sc-measure');
    assert.equal(await field.inputValue(), '200');
    await apply.tap();
    await checkSize(works[first].w, works[first].h);
    assert(await hint.isHidden());
    await page.locator('#sc-swap input').setInputFiles(path.join(__dirname, '../interiors/bed-1.jpg'));
    await page.locator('#sc-measure:not(.active)').waitFor();
    assert(await hint.isVisible());
    assert.match(await hint.textContent(), /ширину дивана/);
    await tap('#sc-measure');
    assert.equal(await field.inputValue(), '');
    assert.equal(await page.locator('.measure-point:visible').count(), 0);
    assert.deepEqual(errors, []);
    console.log('Furniture scale checked for ' + works.length + ' paintings, manual override and photo replacement.');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
