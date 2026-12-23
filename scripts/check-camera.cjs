// Start a local server first, e.g. php -S localhost:8000. Chromium supplies a
// virtual device. The motion test uses a translated room photo as a video feed.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');

(async () => {
  const browser = await chromium.launch({
    executablePath: process.env.CHROME_PATH || undefined,
    args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream']
  });
  try {
    const page = await browser.newPage({
      viewport: {width: 390, height: 844}, isMobile: true, hasTouch: true, reducedMotion: 'reduce'
    });
    const errors = [], writes = [];
    page.on('pageerror', err => errors.push(err.message));
    page.on('request', r => { if (!['GET','HEAD','OPTIONS'].includes(r.method())) writes.push(r.url()); });
    page.setDefaultTimeout(9500);
    const url = new URL(process.argv[2] || 'http://localhost:8000/');
    url.searchParams.set('art','zolotoy-moment-lebedya');
    await page.goto(url.href,{waitUntil:'domcontentloaded'});
    const tap = q => page.locator(q).tap();
    const open = () => tap('.cam-open:visible');
    const ready = () => page.locator('#cam-shoot:visible:enabled').waitFor();
    const ended = () => page.waitForFunction(() => window.originalTrack.readyState === 'ended');
    await page.evaluate(() => {
      const devices = navigator.mediaDevices;
      const get = devices.getUserMedia.bind(devices);
      window.calls = [];
      devices.getUserMedia = async config => {
        window.calls.push(config);
        const stream = await get(config);
        window.originalTrack = stream.getVideoTracks()[0];
        return stream;
      };
    });
    await tap('#av-wall');
    assert.equal(await page.evaluate(() => calls.length),0);
    assert.deepEqual(await page.locator('#room .upload button').allInnerTexts(),['Примерить через камеру','Загрузить фото стены']);
    await open();
    await ready();
    const request = await page.evaluate(() => calls[0]);
    assert.equal(request.audio,false);
    assert.equal(request.video.facingMode.ideal,'environment');
    assert(await page.locator('#cam-stage video').evaluate(v => v.videoWidth && v.muted && v.playsInline && !v.paused));
    await page.keyboard.press('Escape');
    await ended();
    assert(await page.locator('#scale').isVisible());

    await page.evaluate(async () => {
      const img = new Image();
      img.src = 'interiors/sofa-2.jpg';
      await img.decode();
      const canvas = document.createElement('canvas');
      canvas.width = 900;
      canvas.height = 758;
      const ctx = canvas.getContext('2d');
      let args;
      window.paint = (x, y, zoom, roll=0) => {
        args = [x,y,zoom,roll];
        ctx.fillStyle = window.blank ? '#000' : '#efe5de';
        ctx.fillRect(0,0,900,758);
        if (!window.blank && zoom) {
          ctx.save();
          ctx.translate(450+x,379+y);
          ctx.rotate(roll);
          ctx.drawImage(img,-604*zoom,-406*zoom,1208*zoom,812*zoom);
          ctx.restore();
        }
      };
      window.paint(0,0,1);
      navigator.mediaDevices.getUserMedia = async () => {
        if (window.deny) throw new DOMException('Denied','NotAllowedError');
        const stream = canvas.captureStream(24);
        const track = window.originalTrack = stream.getVideoTracks()[0];
        if (window.blankTracks) {
          window.blankTracks.push(track);
          window.blank = window.blankTracks.length===1;
        }
        const timer = setInterval(() => {
          if (track.readyState === 'ended') clearInterval(timer);
          else window.paint(...args);
        },42);
        if (window.delay) await new Promise(resolve => window.grant = resolve);
        return stream;
      };
    });
    await open();
    await ready();
    const art = page.locator('#cam-stage .art');
    const start = await art.boundingBox();
    await tap('#cam-pin');
    await page.waitForTimeout(350);
    await page.evaluate(() => paint(18,-9,1.025));
    await page.waitForFunction(box => {
      const now = document.querySelector('#cam-stage .art').getBoundingClientRect();
      return now.x > box.x+8 && now.y < box.y-5 && now.width > box.width+2;
    },start);
    assert.equal(await page.locator('#cam-pin').getAttribute('aria-pressed'),'true');
    // Losing the wall must not move the painting onto a blank surface.
    await page.evaluate(() => paint(0,0,0));
    await art.waitFor({state:'hidden'});
    assert(await page.locator('#cam-shoot').isDisabled());
    assert.equal(await page.locator('#cam-pin').getAttribute('aria-pressed'),'true');
    await page.evaluate(() => paint(0,0,1));
    await ready();
    const restored=await art.boundingBox();
    assert(Math.abs(restored.x-start.x)<3 && Math.abs(restored.y-start.y)<3);
    await page.evaluate(() => paint(0,0,1,.05));
    await page.waitForFunction(() => {
      const css=document.querySelector('#cam-stage .art').style.transform;
      return css.includes('matrix3d') && new DOMMatrix(css.slice(css.indexOf('matrix3d'))).m12>.025;
    });
    await tap('#cam-level');
    const leveled=await art.evaluate(el=>new DOMMatrix(el.style.transform.slice(el.style.transform.indexOf('matrix3d'))).m12);
    assert(Math.abs(leveled)<.001);
    assert.equal(await page.locator('#cam-pin').getAttribute('aria-pressed'),'true');
    await tap('#cam-pin');
    await tap('#cam-next');
    await ready();
    const session = await page.context().newCDPSession(page);
    const touch = (type,points) => session.send('Input.dispatchTouchEvent',{
      type, touchPoints:points.map(([x,y],id) => ({x,y,id}))
    });
    const initialWidth = (await art.boundingBox()).width;
    await touch('touchStart',[[155,245],[235,245]]);
    await touch('touchMove',[[135,245],[255,245]]);
    await touch('touchEnd',[]);
    assert((await art.boundingBox()).width > initialWidth*1.35,'pinch');
    await page.locator('#cam-size').fill('29.7');
    await page.touchscreen.tap(100,420);
    const placement = el => [el.style.left,el.style.top,el.style.width,el.querySelector('img').alt];
    const chosen = await art.evaluate(placement);
    assert(Math.abs(parseFloat(chosen[0])-100/390*100)<.1,'tap to reposition');
    await tap('#cam-shoot');
    await ended();
    const photo = page.locator('#room .wallimg');
    await photo.waitFor();
    const src = await photo.getAttribute('src');
    assert(src.startsWith('blob:'));
    assert.deepEqual(await page.locator('#room .art').evaluate(placement),chosen);
    assert.equal(await page.locator('#sc-title').textContent(),chosen[3]);
    const view = page.locator('#room .wall-scroll');
    const scroll = await view.evaluate(el => el.scrollTop);
    await tap('#room .art');
    await page.locator('#sc-full[open]').waitFor();
    assert.equal(await page.locator('#sc-full .wallimg').getAttribute('src'),src);
    assert.deepEqual(await page.locator('#sc-full .art').evaluate(placement),chosen);
    const clean = await page.locator('#sc-full .room').boundingBox();
    const ratio = await photo.evaluate(img => img.naturalWidth / img.naturalHeight);
    assert(Math.abs(clean.width/clean.height-ratio)<.002 && clean.height>(await view.boundingBox()).height,
      'show the entire portrait, including scrolled areas');
    await tap('#sc-full button');
    await page.waitForFunction(() => !document.fullscreenElement && !document.querySelector('#sc-full').open);
    assert.equal(await view.evaluate(el => el.scrollTop),scroll);
    assert(await page.locator('#sc-plane').isVisible());
    assert(await page.locator('#sc-download').isVisible());
    assert.equal(await page.locator('#room .cam-open').count(),0);
    assert.equal(await page.locator('#sc-camera').getAttribute('aria-label'),'Примерить через камеру');
    const [camera,photoButton] = await page.locator('#sc-swap button').evaluateAll(nodes =>
      nodes.map(b => b.getBoundingClientRect().toJSON()));
    assert(camera.right < photoButton.x && camera.y === photoButton.y);
    assert(camera.height>=44 && photoButton.height>=44);
    for (const [width,height] of [[320,568],[568,320],[844,390],[390,844]]) {
      await page.setViewportSize({width,height});
      await page.waitForFunction(() => [...document.querySelectorAll('#sc-swap button')].every(b=>{
        const rect=b.getBoundingClientRect();
        return [rect.top+2,rect.bottom-2].every(y=>b.contains(document.elementFromPoint(rect.x+rect.width/2,y)));
      }));
      const bar=await page.locator('#scale .sc-bar').boundingBox();
      const close=await page.locator('#sc-close').boundingBox();
      const room=await page.locator('#room').boundingBox();
      assert(close.x>=bar.x && close.x+close.width<=bar.x+bar.width/2);
      assert(bar.y+bar.height<=room.y+.5 || bar.x>=room.x+room.width-.5);
    }
    const [picker] = await Promise.all([page.waitForEvent('filechooser'),tap('#sc-photo')]);
    assert(await picker.element().evaluate(input=>input.matches('#sc-swap input[type=file]')));
    await picker.setFiles([]);
    assert.equal(await photo.getAttribute('src'),src);

    await page.evaluate(() => window.deny=true);
    await open();
    await page.locator('#cam-retry').waitFor();
    assert(await page.locator('#cam-file').isVisible());
    await page.evaluate(() => { window.deny=false; paint(0,0,0); });
    await tap('#cam-retry');
    await ready();
    await tap('#cam-pin');
    await page.waitForFunction(() => document.querySelector('#cam-tip').textContent.includes('ориентиров'));
    assert.equal(await page.locator('#cam-pin').getAttribute('aria-pressed'),'false');
    await page.evaluate(() => {
      Object.defineProperty(document,'hidden',{configurable:true,value:true});
      document.dispatchEvent(new Event('visibilitychange'));
      delete document.hidden;
    });
    await ended();
    assert(await page.locator('#camera-preview').isHidden());
    assert.equal(await photo.getAttribute('src'),src);

    // A blank first stream must never show floating controls on black.
    await page.evaluate(() => { window.blankTracks=[]; });
    await open();
    await page.waitForFunction(() => window.blankTracks.length===1);
    await page.waitForTimeout(450);
    assert(await page.locator('#cam-panel').isHidden());
    await ready();
    assert.deepEqual(await page.evaluate(() => blankTracks.map(t=>t.readyState)),['ended','live']);
    assert(await page.locator('#cam-feed').evaluate(c=>c.getContext('2d').getImageData(2,2,1,1).data[0]>100));
    await tap('#cam-close');
    await ended();
    await page.evaluate(() => { delete window.blankTracks; });

    // A permission prompt can outlive the dialog. Stop that late stream too.
    await page.evaluate(() => window.delay=true);
    await open();
    await page.waitForFunction(() => !!window.grant);
    await tap('#cam-close');
    await page.evaluate(() => window.grant());
    await ended();
    assert.equal(await photo.getAttribute('src'),src);
    assert.deepEqual(errors,[]);
    assert.deepEqual(writes,[]);
    console.log('Camera, tracking, gestures, still, privacy, denied and delayed permission passed.');
  } finally {
    await browser.close();
  }
})().catch(err => {console.error(err);process.exitCode=1;});
