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
    await mark([0,1,3,2]);
    assert(await p.locator('#measure-apply').isDisabled(), 'crossed quadrilateral');
    await tap('#measure-redo');
    await mark([0,1,2,3]);
    assert(await p.locator('#measure-apply').isEnabled(), 'optional measurements');
    await p.locator('#plane-width').fill('320');
    assert(await p.locator('#measure-apply').isDisabled(), 'incomplete dimensions');
    await p.locator('#plane-height').fill('210');
    await tap('#measure-apply');
    const scene = await p.locator('.wall-scene').boundingBox();
    // Independently invert the test trapezoid. Check actual CSS, including
    // perspective division, against all four catalog corners in centimetres.
    async function check(w,h) {
      const corners = await p.locator('.wall-art').evaluate(el => {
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
    assert((await check(70,70)).width < initial.width*.9, 'far end must look smaller');
    await tap('#room .sw-next');
    await check(80,60);
    await tap('#sc-plane');
    await tap('#measure-redo');
    await tap('#measure-cancel');
    await check(80,60);
    await tap('#sc-plane');
    await tap('#plane-off');
    assert(await p.locator('#sc-measure').isVisible());
    assert.equal(await p.locator('#scale.on-plane').count(), 0);
    console.log('Wall projection, physical dimensions, drag, painting change, cancel and reset passed.');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
