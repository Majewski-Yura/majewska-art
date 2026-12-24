// Run against the PHP entrypoint. WEBKIT=1 for Playwright's WebKit.
const assert = require('node:assert/strict');
const {chromium, webkit} = require('playwright');
const rooms = require('../journal/scenes.json');
const base = process.argv[2] || 'http://127.0.0.1:8395/';

async function checkPage(page, url) {
  assert.equal((await page.goto(url)).status(), 200, url);
  await page.evaluate(async () => {
    await document.fonts.ready;
    for (const photo of document.images) photo.loading = 'eager';
    await Promise.all(Array.from(document.images, photo => photo.decode()));
  });
  for (const width of [320, 390, 768, 1280]) {
    await page.setViewportSize({width, height:840});
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
    assert.ok(overflow <= 1, url+' overflows at '+width+' by '+overflow);
  }
}

(async () => {
  const browser = process.env.WEBKIT ? await webkit.launch({executablePath:webkit.executablePath()}) :
    await chromium.launch({executablePath:process.env.CHROMIUM || '/usr/bin/chromium'});
  try {
    const page = await browser.newPage({viewport:{width:390,height:840}});
    const errors = [];
    page.setDefaultTimeout(6000);
    page.on('pageerror', e => errors.push(e.message));
    await checkPage(page, base+'?journal');
    await page.setViewportSize({width:390,height:840});
    const articles = await page.locator('.entries .entry').evaluateAll(nodes =>
      nodes.map(a => ({url:a.href, topic:a.dataset.topic})));
    assert.equal(articles.length, new Set(articles.map(a => a.url)).size);
    for (const btn of await page.locator('.filters button').all()) {
      await btn.click();
      const topic = await btn.getAttribute('data-filter');
      const shown = await page.locator('.entry:visible').evaluateAll(nodes => nodes.map(a => a.href));
      assert.deepEqual(shown, articles.filter(a => !topic || a.topic === topic).map(a => a.url));
    }
    let samples = 0, diagrams = 0, old = 0;
    for (const {url} of articles) {
      await checkPage(page, url);
      await page.setViewportSize({width:390, height:840});
      const slug = new URL(url).searchParams.get('article');
      const room = rooms[slug];
      const next = await page.locator('.more-stories .entry').evaluateAll(nodes => nodes.map(a => a.href));
      assert.equal(next.length, 2, url);
      for (const href of next) assert.ok(articles.some(a => a.url === href), href);
      if (!room) {
        for (let j=0; j<3; ++j) {
          await page.locator('label[for=opt'+j+']').click();
          await page.locator('.view.v'+j).waitFor({state:'visible'});
        }
        ++old;
        continue;
      }
      diagrams += await page.locator('.story .plan svg').count();
      for (const [i, set] of room.options.entries()) {
        if (room.options.length > 1) await page.locator('label[for=ex'+i+']').click();
        assert.equal(await page.locator('.example .sample:visible').count(), 1, slug);
        const plate = page.locator('.sample.v'+i+' .plate');
        assert.ok(await plate.isVisible(), slug);
        const hrefs = await page.locator('.example .legend:visible a').evaluateAll(nodes => nodes.map(a => a.getAttribute('href')));
        assert.deepEqual(hrefs, set.map(s => '/?art='+s));
        if (room.plane) {
          const shot = plate.locator('.render');
          assert.equal(await shot.count(), 1);
          assert.ok(await shot.evaluate(img => img.naturalWidth >= 768 &&
            Math.abs(img.naturalWidth / img.naturalHeight - img.clientWidth / img.clientHeight) < .02), slug);
        } else {
          assert.equal(await plate.locator('.canvas .diffuse .light img').count(), set.length, slug);
          assert.equal(await plate.locator('.diffuse').first().evaluate(el => getComputedStyle(el).mixBlendMode), 'multiply');
        }
        const outside = await plate.evaluate(el => {
          const b = el.getBoundingClientRect();
          return [...el.querySelectorAll('.canvas')].some(item => {
            const r = item.getBoundingClientRect();
            return !r.width || !r.height || r.top < b.top-1 || r.bottom > b.bottom+1 || r.left < b.left-1 || r.right > b.right+1;
          });
        });
        assert.equal(outside, false, slug);
        ++samples;
      }
    }
    assert.deepEqual(errors, []);
    console.log(browser.browserType().name(), {articles:articles.length, samples, diagrams, old});
  } finally {
    await browser.close();
  }
})().catch(e => {console.error(e);process.exitCode=1});
