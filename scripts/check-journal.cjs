// Run against the PHP entrypoint. WEBKIT=1 for Playwright's WebKit.
const assert = require('node:assert/strict');
const {chromium, webkit} = require('playwright');
const rooms = require('../journal/scenes.json');
const fs = require('node:fs');
const articlesText = fs.readFileSync(require.resolve('../journal/articles.md'), 'utf8');
const data = JSON.parse(fs.readFileSync(require.resolve('../index.html'), 'utf8')
  .split('id="site-data">')[1].split('</script>')[0]);
const works = new Map(data.works.map(w => [w.slug, w]));
const base = process.argv[2] || 'http://127.0.0.1:8395/';

async function checkPage(page, url) {
  assert.equal((await page.goto(url)).status(), 200, url);
  await page.evaluate(async () => {
    await document.fonts.ready;
    for (const photo of document.images) photo.loading = 'eager';
    await Promise.all(Array.from(document.images, photo => photo.decode()));
    for (const canvas of document.querySelectorAll('.canvas')) {
      const light = canvas.querySelectorAll('.surface .diffuse');
      if (!canvas.querySelector('.pigment') || light.length !== 1 ||
          !light[0].querySelector('.light img')) throw Error('Incomplete canvas on '+location.href);
      const {opacity, mixBlendMode} = getComputedStyle(light[0]);
      if (!(+opacity > 0 && +opacity < 1) || mixBlendMode !== 'multiply')
        throw Error('Missing directional or ambient light on '+location.href);
    }
  });
  for (const width of [320, 390, 768, 1280]) {
    await page.setViewportSize({width, height:840});
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
    assert.ok(overflow <= 1, url+' overflows at '+width+' by '+overflow);
    const clipped = await page.locator('.canvas.arch,.canvas.round').evaluateAll(canvases =>
      canvases.every(canvas => {
        const surface = canvas.querySelector('.surface');
        return surface && getComputedStyle(surface).clipPath !== 'none' &&
          surface.querySelector('.pigment') && surface.querySelector('.diffuse');
      }));
    assert.ok(clipped, url+' has an unclipped canvas at '+width);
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
      const cover = room ? (room.cover ? [room.cover] : room.options[0]) :
        [data.articles[slug].cover.slug];
      const active = room ? page.locator('.example').first().locator('.legend:visible a') :
        page.locator('.lead .note:visible a');
      assert.deepEqual(await active.evaluateAll(links => links.map(a => a.getAttribute('href'))),
        cover.map(s => '/?art='+s), slug+' should open with its cover');
      const next = await page.locator('.more-stories .entry').evaluateAll(nodes => nodes.map(a => a.href));
      assert.equal(next.length, 2, url);
      for (const href of next) assert.ok(articles.some(a => a.url === href), href);
      if (!room) {
        const count = await page.locator('input[name=view]').count();
        for (let j=0; j<count; ++j) {
          await page.locator('label[for=opt'+j+']').click();
          await page.locator('.view.v'+j).waitFor({state:'visible'});
        }
        ++old;
        continue;
      }
      diagrams += await page.locator('.story .plan svg').count();
      const body = articlesText.split('# '+slug+'|')[1].split('\n# ')[0];
      const groups = Array.from(body.matchAll(/^@(?:room|compare ([a-z0-9-]+))$/gm),
        ([, work]) => work ? room.options.map(() => [work]) : room.options);
      assert.equal(await page.locator('.example').count(), groups.length);
      for (const [group, options] of groups.entries()) {
        const example = page.locator('.example').nth(group);
        for (const [i, set] of options.entries()) {
          if (options.length > 1) await example.locator('.choice label').nth(i).click();
          assert.equal(await example.locator('.sample:visible').count(), 1, slug);
          const plate = example.locator('.sample.v'+i+' .plate');
          assert.ok(await plate.isVisible(), slug);
          const hrefs = await example.locator('.legend:visible a').evaluateAll(nodes => nodes.map(a => a.getAttribute('href')));
          assert.deepEqual(hrefs, set.map(s => '/?art='+s));
          if (room.plane || await plate.locator('.render').count()) {
            const shot = plate.locator('.render');
            assert.equal(await shot.count(), 1);
            assert.ok(await shot.evaluate(img => img.naturalWidth >= 768 &&
              Math.abs(img.naturalWidth / img.naturalHeight - img.clientWidth / img.clientHeight) < .02), slug);
          } else {
            assert.equal(await plate.locator('.canvas .diffuse .light img').count(), set.length, slug);
            const opacity = await plate.locator('.diffuse').evaluateAll(ns => ns.map(n => +getComputedStyle(n).opacity));
            assert.ok(opacity.every(n => Math.abs(n - (1 - (room.light.fill ?? .55))) < .001), slug);
            const scale = (await plate.boundingBox()).width / 768 * (room.r - room.l) / room.cm;
            for (const [index, id] of set.entries()) {
              const {w, h} = works.get(id);
              const canvas = plate.locator('.canvas').nth(index);
              const box = await canvas.boundingBox();
              assert.ok(Math.abs(box.width - w * scale) < 1 && Math.abs(box.height - h * scale) < 1,
                slug+' should preserve the dimensions of '+id);
              if (!room.frameMargin?.[id]) {
                const pigment = await canvas.locator('.pigment').boundingBox();
                assert.ok(['x','y','width','height'].every(k => Math.abs(pigment[k] - box[k]) < 1),
                  slug+' should show the entire artwork '+id);
              }
            }
          }
          const outside = await plate.evaluate(el => {
            const b = el.getBoundingClientRect();
            return [...el.querySelectorAll('.canvas')].some(item => {
              const r = item.getBoundingClientRect();
              return !r.width || !r.height || r.top < b.top-1 || r.bottom > b.bottom+1 || r.left < b.left-1 || r.right > b.right+1;
            });
          });
          assert.equal(outside, false, slug);
          assert.equal(await example.locator('.sample:visible').getAttribute('href'), '/?art='+set[0]);
          ++samples;
        }
        assert.equal(await page.locator('.example .sample:visible').count(), groups.length);
      }
    }
    assert.deepEqual(errors, []);
    console.log(browser.browserType().name(), {articles:articles.length, samples, diagrams, old});
  } finally {
    await browser.close();
  }
})().catch(e => {console.error(e);process.exitCode=1});
