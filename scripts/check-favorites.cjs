// Start the local PHP site first. No account, remote upload or share is needed.
const {chromium} = require('playwright');
const assert = require('node:assert/strict');
const path = require('node:path');
const base=process.argv[2] || 'http://localhost:8000/';

(async()=>{
  const browser=await chromium.launch({executablePath:process.env.CHROME_PATH || undefined});
  try {
    const page=await browser.newPage({
      viewport:{width:390,height:844},isMobile:true,hasTouch:true,reducedMotion:'reduce'
    });
    const errors=[];
    page.on('pageerror',e=>errors.push(e.message));
    page.setDefaultTimeout(10000);
    const el=sel=>page.locator(sel);
    const tap=sel=>el(sel).tap();
    const visit=async()=>{
      await page.goto(base,{waitUntil:'domcontentloaded'});
      await el('#site-preloader').waitFor({state:'detached'});
    };
    await visit();
    const works=await el('#site-data').evaluate(n=>JSON.parse(n.textContent).works);
    const heart=i=>'[data-art-index="'+i+'"] .favorite-button';
    const check=async i=>{
      assert.equal(await el('#sc-title').textContent(),works[i].title);
      assert.equal(await el('#compare-strip [aria-pressed=true]').getAttribute('aria-label').then(t=>t.split(' · ')[0]),works[i].title);
      assert(new URL(await el('#sc-cta').getAttribute('href')).searchParams.get('text').includes(works[i].title));
    };
    await tap('#fav-open');
    assert(await el('#fav-empty').isVisible());
    await tap('#favorites .share-close');
    await tap(heart(0));
    assert.equal(await el(heart(0)).getAttribute('aria-pressed'),'true');
    assert(await el('#art-viewer').isHidden());
    await tap('[data-art-index="0"] .ph');
    assert.equal(await el('#av-fav').getAttribute('aria-pressed'),'true');
    await tap('#av-next');
    assert.equal(await el('#av-fav').getAttribute('aria-pressed'),'false');
    await tap('#av-fav');
    await tap('#av-close');
    await tap('#archive .arc-layout');
    const columns = p=>p.locator('#archive-list').evaluate(n=>getComputedStyle(n).gridTemplateColumns.split(' ').length);
    assert.equal(await columns(page),2);
    await tap(heart(4));
    // Both strips can still be fading a tap highlight after the viewer closes.
    for (const i of [0,4]) {
      await page.waitForFunction(s=>getComputedStyle(document.querySelector(s)).opacity==="0.5",heart(i));
      const opacity=await el('[data-art-index="'+i+'"] .art-tool').evaluateAll(els=>els.map(n=>getComputedStyle(n).opacity));
      assert.deepEqual(opacity,['0.5','0.5']);
    }
    assert.equal(await el('#fav-count').textContent(),'3');
    await visit();
    await tap('#fav-open');
    assert.equal(await el('#fav-list article').count(),3);
    await tap('#fav-list input[value="0"]');
    await tap('#fav-list input[value="4"]');
    await tap('#fav-room');
    assert.equal(await el('#compare-strip button').count(),2);
    await check(0);
    await el('#sc-tones-row button').nth(1).tap();
    const photo=await el('#room .photo').getAttribute('src');
    const initial=await el('#room .art').boundingBox();
    await tap('#room .art');
    await page.keyboard.press('ArrowRight');
    await el('#sc-full .art img[alt="'+works[4].title+'"]').first().waitFor({state:'attached'});
    assert.equal(await el('#sc-full .photo').getAttribute('src'),photo);
    await tap('#sc-full button');
    await el('#sc-full').waitFor({state:'hidden'});
    await check(4);
    assert.equal(await el('#room .photo').getAttribute('src'),photo);
    assert(Math.abs((await el('#room .art').boundingBox()).width/initial.width-works[4].w/works[0].w)<.01);
    await tap('#room .sw-next');
    await check(0);
    await tap('#compare-edit');
    assert.equal(await el('#fav-list input:checked').count(),2);
    await tap('#fav-wall');
    await el('.upload input').setInputFiles(path.join(__dirname,'../interiors/bed-wall.jpg'));
    await el('.wall-art').waitFor();
    await tap('#sc-light');
    const src=await el('#room .wallimg').getAttribute('src');
    const size=async()=>parseFloat(await el('#sc-size').inputValue());
    const before=await size();
    await el('#compare-strip button').last().tap();
    await check(4);
    assert.equal(await el('#room .wallimg').getAttribute('src'),src);
    assert.equal(await el('#sc-light').getAttribute('aria-pressed'),'true');
    assert(Math.abs(await size()-before*2)<.15);
    await tap('#sc-plane');
    if(await el('#measure-redo').isEnabled()) await tap('#measure-redo');
    const r=await el('#measure-photo').boundingBox();
    for(const [x,y] of [[.1,.1],[.9,.25],[.9,.75],[.1,.9]]) await page.touchscreen.tap(r.x+x*r.width,r.y+y*r.height);
    await el('#plane-width').fill('320');
    await el('#plane-height').fill('210');
    await tap('#measure-apply');
    const pose=()=>el('.wall-art').evaluate(n=>[n.style.left,n.style.top,n.style.transform]);
    const original=await pose();
    assert(original[2].startsWith('matrix3d'));
    await tap('#room .sw-prev');
    await check(0);
    assert(Math.abs(await size()-100*works[0].w/320)<.1);
    assert.equal(await el('#room .wallimg').getAttribute('src'),src);
    await tap('#room .sw-next');
    await check(4);
    assert.deepEqual(await pose(),original);
    await tap('#sc-close');
    await el('#fav-list .favorite-button').first().tap();
    assert.equal(await el('#fav-count').textContent(),'2');
    await tap('#favorites .share-close');
    await tap('[data-art-index="0"] .try');
    assert(await el('#sc-compare').isHidden());
    await tap('#room .sw-next');
    assert.equal(await el('#sc-title').textContent(),works[1].title);
    await tap('#sc-fav');
    assert.equal(await el('#fav-count').textContent(),'1');
    assert.deepEqual(errors,[]);
    const desktop=await browser.newPage({viewport:{width:1600,height:950},reducedMotion:'reduce'});
    await desktop.goto(base,{waitUntil:'domcontentloaded'});
    await desktop.locator('#archive .arc-layout').click();
    assert.equal(await columns(desktop),3);
    assert(await desktop.locator('#archive-list').evaluate(n=>n.clientWidth>innerWidth*.93));
    await desktop.locator('#archive .arc-layout').click();
    assert(await desktop.locator('#archive .arc-nav').isVisible());
    console.log('Favorites, reload, selected rooms, wall calibration, comparison controls and responsive archive passed.');
  } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
