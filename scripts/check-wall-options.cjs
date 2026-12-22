// Test both wall preview choices, including old artwork links opened on mobile.
const {chromium,webkit} = require('playwright');
const assert = require('node:assert/strict');
const path = require('node:path');
const url = new URL(process.argv[2] || 'http://localhost:8000/');
url.searchParams.set('art','zolotoy-moment-lebedya');
url.searchParams.set('ar','1');
url.searchParams.set('quicklook','1');
url.searchParams.set('utm_source','instagram');

(async () => {
  const ios = process.env.WEBKIT==='1';
  const browser = ios ? await webkit.launch({executablePath:webkit.executablePath()}) : await chromium.launch({executablePath:process.env.CHROME_PATH || undefined});
  try {
    for (const [ua,width,height] of [
      ['iPhone Safari',390,844], ['iPhone YaBrowser',320,568], ['iPhone Instagram',844,390],
      ['Android Chrome',360,740], ['Desktop',1366,900]
    ]) {
      const mobile = ua!=='Desktop';
      const p = await browser.newPage({userAgent:ua,viewport:{width,height},isMobile:mobile,hasTouch:mobile,reducedMotion:'reduce'});
      const errors = [];
      p.on('pageerror',e=>errors.push(e.message));
      p.on('popup',()=>errors.push('Unexpected app handoff'));
      p.setDefaultTimeout(10000);
      await p.addInitScript(()=>{
        window.cameraCalls=0;
        Object.defineProperty(navigator,'mediaDevices',{value:{getUserMedia:async ()=>{
          window.cameraCalls++;
          throw new DOMException('Denied','NotAllowedError');
        }}});
      });
      const l=s=>p.locator(s);
      const tap=s=>mobile ? l(s).tap() : l(s).click();
      await p.goto(url.href,{waitUntil:'domcontentloaded'});
      await l('#art-viewer[open]').waitFor();
      const cleaned = new URL(p.url());
      assert.equal(cleaned.searchParams.get('art'),url.searchParams.get('art'));
      assert.equal(cleaned.searchParams.get('utm_source'),'instagram');
      assert(!cleaned.searchParams.has('ar') && !cleaned.searchParams.has('quicklook'));
      await tap('#av-wall');
      const choices = l('#room .upload :is(button,a)');
      assert.deepEqual(await choices.allInnerTexts(),['Примерить через камеру','Загрузить фото стены']);
      assert.equal(await l('#life-size,#cam-actual,a[rel="ar"],a[href^="x-safari-"]').count(),0);
      assert.equal(await p.evaluate(()=>window.cameraCalls),0);
      const [picker] = await Promise.all([p.waitForEvent('filechooser'),tap('.upload .link')]);
      await picker.setFiles([]);
      await tap('.upload .cam-open');
      await l('#cam-retry').waitFor();
      assert.equal(await p.evaluate(()=>window.cameraCalls),1);
      const [fallback] = await Promise.all([p.waitForEvent('filechooser'),tap('#cam-file')]);
      await fallback.setFiles(path.join(__dirname,'../interiors/bed-wall.jpg'));
      await l('#room .wallimg').waitFor();
      assert.equal(await l('#sc-swap :is(button,a)').count(),2);
      await tap('#sc-camera');
      await l('#cam-retry').waitFor();
      assert.equal(await p.evaluate(()=>window.cameraCalls),2);
      await tap('#cam-close');
      assert(await l('#room .wallimg').isVisible());
      if (ua==='iPhone Safari') {
        await l('#sc-light').waitFor();
        assert(await l('#sc-persp').isHidden());
        const position = await l('#room .art').evaluate(a=>a.style.transform);
        await tap('#sc-light');
        assert(await l('#room .lamp').isVisible());
        assert.equal(await l('#sc-shadow,#sc-sd').count(),0);
        const shadow=await l('#room .art').evaluate(el=>getComputedStyle(el).boxShadow);
        const [dx,dy,blur]=shadow.match(/-?[\d.]+px/g).map(parseFloat);
        assert(Math.hypot(dx,dy)<=1.1 && blur<=3.1, shadow);
        assert.equal(await l('#room .art').evaluate(a=>a.style.transform),position);
        await tap('#sc-light');
        assert(await l('#room .lamp').isHidden());
        assert.equal(await l('#sc-shadow,#sc-sd').count(),0);
      }
      assert.deepEqual(errors,[]);
      await p.close();
      console.log(ua, width, height, 'passed');
    }
  } finally {
    await browser.close();
  }
})().catch(err=>{console.error(err);process.exitCode=1;});
