// Run after starting the site with php -S localhost:8000.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const path = require('node:path');

(async () => {
  const browser = await chromium.launch({executablePath: process.env.CHROME_PATH || undefined});
  try {
    const p = await browser.newPage({
      isMobile: true, hasTouch: true, reducedMotion: 'reduce', viewport: {width: 390, height: 844}
    });
    const url = new URL(process.argv[2] || 'http://localhost:8000/');
    url.searchParams.set('art','zolotoy-moment-lebedya');
    await p.goto(url.href, {waitUntil: 'domcontentloaded'});
    const tap = selector => p.locator(selector).tap();
    await tap('#av-wall');
    await p.locator('.upload input').setInputFiles(path.join(__dirname, '../interiors/bed-wall.jpg'));
    await tap('#sc-plane');
    const corners = [[.1,.1],[.9,.25],[.9,.75],[.1,.9]];
    async function mark(order) {
      for (const i of order) {
        const r = await p.locator('#measure-photo').boundingBox();
        await p.touchscreen.tap(r.x + corners[i][0]*r.width, r.y + corners[i][1]*r.height);
      }
    }
    if (await p.locator('#measure-redo').isEnabled()) await tap('#measure-redo');
    await mark([0,1,3,2]);
    assert(await p.locator('#measure-apply').isDisabled(), 'crossed quadrilateral');
    await tap('#measure-redo');
    await mark([0,1,2,3]);
    assert(await p.locator('#measure-apply').isEnabled(), 'optional measurements');
    await p.locator('#plane-width').fill('320');
    assert(await p.locator('#measure-apply').isDisabled(), 'incomplete dimensions');
    await p.locator('#plane-height').fill('210');
    await tap('#measure-apply');
    assert(await p.locator('#sc-scale-hint').isHidden());
    const scene = await p.locator('.wall-scene').boundingBox();
    // Independently invert the test trapezoid. Check actual CSS, including
    // perspective division, against all four catalog corners in centimetres.
    async function check(w,h,root='#room') {
      const corners = await p.locator(root+' .wall-art').evaluate(el => {
        const rect = el.parentElement.getBoundingClientRect();
        const style = getComputedStyle(el);
        const mat = new DOMMatrix(style.transform);
        return [[0,0],[1,0],[1,1],[0,1],[.5,.5]].map(([u,v]) => {
          const q = mat.transformPoint(new DOMPoint(u*parseFloat(style.width), v*parseFloat(style.height)));
          const x = parseFloat(el.style.left)/100 + q.x/q.w/rect.width;
          const y = parseFloat(el.style.top)/100 + q.y/q.w/rect.height;
          const U = (x-.1)/(1.34-.6*x);
          const V = (y-.5)*(1+.6*U)/.8+.5;
          return {x,y,cmX:U*320,cmY:V*210};
        });
      });
      const mid = corners[4];
      for (const [i,pt] of corners.slice(0,4).entries()) {
        assert(Math.abs(pt.cmX-mid.cmX-(i===0 || i===3 ? -w : w)/2)<2, 'wall width');
        assert(Math.abs(pt.cmY-mid.cmY-(i<2 ? -h : h)/2)<2, 'wall height');
      }
      return {mid, width: corners[1].x-corners[0].x};
    }
    const initial = await check(70,70);
    await p.mouse.move(scene.x+initial.mid.x*scene.width, scene.y+initial.mid.y*scene.height);
    await p.mouse.down();
    await p.mouse.move(scene.x+.73*scene.width, scene.y+.38*scene.height, {steps: 6});
    await p.mouse.up();
    const moved = await check(70,70);
    assert(moved.width < initial.width*.9, 'far end must look smaller');
    await tap('#room .wall-art');
    const full = await check(70,70,'#sc-full');
    assert(Math.abs(full.width-moved.width)<.001 && Math.abs(full.mid.x-moved.mid.x)<.001 &&
      Math.abs(full.mid.y-moved.mid.y)<.001, 'projection changed in full screen');
    await tap('#sc-full button');
    await p.locator('#sc-full').waitFor({state:'hidden'});
    assert.deepEqual(await check(70,70),moved);
    await tap('#room .sw-next');
    await check(80,60);
    await tap('#sc-plane');
    await tap('#measure-redo');
    await tap('#measure-cancel');
    await check(80,60);
    await tap('#sc-plane');
    await tap('#plane-off');
    assert(await p.locator('#sc-measure').isVisible());
    assert(await p.locator('#sc-scale-hint').isVisible());
    assert.equal(await p.locator('#scale.on-plane').count(), 0);
    console.log('Wall projection, physical dimensions, drag, painting change, cancel and reset passed.');

    // The reference room is a trapezoid with furniture covering part of
    // the floor line. Also test a crop without a ceiling and an empty photo.
    const wall = [[.086,.086],[.84,.227],[.88,.80],[.063,.93]];
    async function upload(kind) {
      const src = await p.locator('.wallimg').getAttribute('src');
      const encoded = await p.evaluate(({kind,wall}) => {
        const c = document.createElement('canvas');
        c.width = 960;
        c.height = 660;
        const ctx = c.getContext('2d');
        function fill(points,color) {
          ctx.fillStyle = color;
          ctx.beginPath();
          for (const [x,y] of points) ctx.lineTo(x*c.width,y*c.height);
          ctx.closePath();
          ctx.fill();
        }
        const [a,b,c1,d] = wall;
        fill([[0,0],[1,0],[1,1],[0,1]],'#ae9581');
        if (kind !== 'blank') {
          fill([[0,0],[1,0],b,a],'#faf4ed');
          fill([[0,1],[1,1],c1,d],'#6f5038');
          fill(wall,'#dfccb8');
          if (kind === 'crop') fill([a,b,[b[0],0],[a[0],0]],'#dfccb8');
          ctx.fillStyle='#725649';
          ctx.fillRect(260,395,390,220);
        }
        return c.toDataURL('image/jpeg',.90).split(',')[1];
      }, {kind,wall});
      await p.locator('#sc-swap input').setInputFiles({
        name: 'room.jpg', mimeType: 'image/jpeg', buffer: Buffer.from(encoded,'base64')
      });
      await p.waitForFunction(old => document.querySelector('.wallimg')?.src !== old, src);
    }
    const points = () => p.locator('.measure-point:visible').evaluateAll(nodes =>
      nodes.map(el => [parseFloat(el.style.left)/100,parseFloat(el.style.top)/100]));
    await upload('complete');
    assert(await p.locator('#scale.on-plane').count(), 'complete wall applies automatically');
    await tap('#sc-plane');
    const detected = await points();
    assert.equal(detected.length,4);
    detected.forEach(([x,y],i) => assert(Math.hypot(x-wall[i][0],y-wall[i][1])<.025));
    await p.locator('.measure-point').first().press('Shift+ArrowRight');
    const changed = await points();
    assert.notDeepEqual(changed,detected);
    await tap('#measure-apply');
    await tap('#sc-plane');
    assert.deepEqual(await points(),changed);
    await tap('#measure-auto');
    assert.deepEqual(await points(),detected);
    await tap('#measure-cancel');
    await upload('crop');
    assert.equal(await p.locator('#scale.on-plane').count(),0);
    await tap('#sc-plane');
    assert.equal((await points()).length,4,'partial wall suggests editable corners');
    await tap('#measure-apply');
    assert(await p.locator('#scale.on-plane').count());
    await upload('blank');
    assert.equal(await p.locator('#scale.on-plane').count(),0);
    await tap('#sc-plane');
    assert.equal((await points()).length,0);
    assert(await p.locator('#measure-apply').isDisabled());
    assert(!await p.locator('#measure-auto').isVisible());
    console.log('Wall detection, edits, restore, crop and blank-photo fallback passed.');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
