// Run against the local PHP site. Artificially hold originals so both layers
// and the output of an immediate download can be checked independently.
const { chromium, webkit } = require('playwright');
const assert = require('node:assert/strict');
const sharp = require('sharp');
const base = process.argv[2] || 'http://localhost:8000/';
const ios = process.env.WEBKIT === '1';
(async () => {
  const browser = ios ? await webkit.launch({executablePath:webkit.executablePath()}) :
    await chromium.launch({executablePath:process.env.CHROME_PATH || undefined});
  try {
    const p = await browser.newPage({viewport:{width:390,height:844},isMobile:true,hasTouch:true});
    p.setDefaultTimeout(10000);
    const requests = [], errors = [];
    p.on('pageerror', err => errors.push(err.message));
    let release, wait;
    const hold = () => { wait = new Promise(resolve => {release = resolve;}); };
    await p.route('**/*',async route => {
      const url = new URL(route.request().url());
      if (url.origin !== new URL(base).origin) return route.abort();
      if (/^\/(media\/(work|room|wall)-|interiors\/)/.test(url.pathname)) {
        requests.push(url.pathname);
        await wait;
      }
      await route.continue();
    });
    const ready = selector => p.waitForFunction(s => {
      const img = document.querySelector(s);
      return img && img.naturalWidth && img.complete && getComputedStyle(img).opacity === '1';
    },selector);
    const burst = selector => p.evaluate(s => {
      for (let i = 0; i < 5; i++) document.querySelector(s).click();
    },selector);
    const verifyLast = async selector => {
      await ready(selector+' .av-preview');
      await p.waitForFunction(s=>document.querySelector(s+' img').hasAttribute('src'), selector);
      const last = await p.locator(selector+' img').first().evaluate(img => new URL(img.src).pathname);
      if (!requests.includes(last)) await p.waitForRequest(r => new URL(r.url()).pathname === last);
      assert.deepEqual(requests.filter(u=>/^\/media\/(work|wall)-/.test(u)), [last]);
      release();
      await ready(selector+' img');
      await p.locator(selector+' .av-preview').waitFor({state:'detached'});
    };
    await p.goto(new URL('?art=zolotoy-moment-lebedya',base).href,{waitUntil:'domcontentloaded'});
    await ready('#av-move > .pic img');
    await p.locator('#art-viewer.av-enter').waitFor({state:'detached'});
    requests.length = 0;
    hold();
    await burst('#av-next');
    await verifyLast('#av-move > .pic');
    hold();
    await p.locator('#av-room').click();
    await ready('#room .room-preview');
    release();
    await ready('#room .photo');
    await ready('#room .art img');
    const photo = await p.locator('#room .photo').elementHandle();
    requests.length = 0;
    hold();
    await burst('#room .sw-next');
    await verifyLast('#room .art');
    assert(await photo.evaluate(im=>im === document.querySelector('#room .photo')));
    const painting = await p.locator('#room .art').elementHandle();
    hold();
    await p.locator('#sc-tones-row [title="Шалфей"]').click();
    await p.locator('#sc-ints-row button').nth(2).click();
    await ready('#room .room-preview');
    await p.locator('.previous-room').waitFor({state:'detached'});
    assert(await painting.evaluate(el=>el === document.querySelector('#room .art')));
    assert.equal(await p.locator('#sc-tones-row .on').getAttribute('title'), 'Шалфей');
    const download = p.waitForEvent('download');
    await p.evaluate(()=>{
      document.querySelector('#room .sw-next').click();
      document.querySelector('#sc-download').click();
    });
    await ready('#room .art .av-preview');
    assert(await p.locator('#sc-download').isDisabled());
    release();
    const file = await download;
    const {format,width,height} = await sharp(await file.path()).metadata();
    assert.equal(format,'jpeg');
    assert.deepEqual([width,height],await p.locator('#room .photo').evaluate(im=>[im.naturalWidth,im.naturalHeight]));
    await ready('#room .art img');
    assert.deepEqual(errors, []);
    console.log(ios?'WebKit':'Chromium', 'last selection, preview, scene reuse and immediate export OK',width,height);
  } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
