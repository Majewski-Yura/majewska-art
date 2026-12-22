// Run against the PHP entry point. Do not open any external purchase links.
const { chromium, webkit } = require('playwright');
const assert = require('node:assert/strict');
const path = require('node:path');
const base = new URL(process.argv[2] || 'http://localhost:8000/');
const ios = process.env.WEBKIT === '1';
const photos = process.env.CAPTURES;
const scene = path.resolve(__dirname,'../interiors/bed-wall.jpg');

(async()=>{
  const browser = ios ? await webkit.launch({executablePath:webkit.executablePath()}) :
    await chromium.launch({executablePath:process.env.CHROME_PATH || undefined});
  try {
    for (const [width,height,touch] of [[1168,735,false],[390,844,true],[844,390,true],[320,568,true],[800,600,false],[1440,900,false]]) {
      const p=await browser.newPage({viewport:{width,height},hasTouch:touch,isMobile:touch,reducedMotion:'reduce'});
      p.setDefaultTimeout(9500);
      const errors=[];
      p.on('pageerror',err=>errors.push(err.message));
      const q=s=>p.locator(s).first();
      const press=s=>touch?q(s).tap():q(s).click();
      const wait=async s=>q(s).waitFor({state:'visible'});
      const snap=async name=>{
        if(photos)await p.screenshot({path:path.join(photos,(ios?'wk':'ch')+width+'-'+name+'.jpg'),quality:92});
      };
      const hidden=()=>q('dialog[open]').waitFor({state:'detached'});
      const downloadPreview=async()=>{
        const download=p.waitForEvent('download');
        await press('#sc-download');
        const file=await download;
        assert.equal(await file.failure(),null);
        assert.match(file.suggestedFilename(),/\.jpe?g$/i);
        const jpeg=await require('node:fs/promises').readFile(await file.path());
        assert.equal(jpeg.readUInt16BE(),0xffd8);
        assert(jpeg.length>10000);
      };
      const checkControls=async name=>{
        await p.evaluate(()=>document.fonts.ready);
        const read=()=>p.evaluate(()=>{
          const rect=s=>document.querySelector(s).getBoundingClientRect();
          const dlg=rect('#scale');
          return ['#sc-close','#sc-download','#sc-cta'].map(s=>{
            const r=rect(s);
            const hit=document.elementFromPoint(r.left+r.width/2,r.top+r.height/2);
            return {s,active:!!hit?.closest(s),inside:r.top>=dlg.top-1 && r.bottom<=Math.min(dlg.bottom,innerHeight)+1 &&
              r.left>=dlg.left-1 && r.right<=Math.min(dlg.right,innerWidth)+1 && r.height>=40,y:r.y};
          });
        });
        const before=await read();
        await snap(name);
        assert(before.every(v=>v.active&&v.inside),JSON.stringify({width,height,name,before}));
        await p.locator('#scale .info').evaluate(el=>el.scrollTop=el.scrollHeight);
        const after=await read();
        assert.deepEqual(after,before,'actions moved with settings on '+width);
        if(name==='wall')await snap('tools');
      };
      if(width===390 || width===1168){
        const start=new URL('?utm_source=gallery-test',base).href;
        await p.goto(start,{waitUntil:'domcontentloaded'});
        await q('#site-preloader').waitFor({state:'detached'});
        assert.equal(await p.locator('figure[data-art-index] a.art-title-link').count(),25);
        const first='.work .art-title-link';
        await q(first).evaluate(el=>el.scrollIntoView({block:'center'}));
        const top=await p.evaluate(()=>scrollY);
        await press(first);
        await wait('#art-viewer[open]');
        await press('#av-next');
        await p.waitForURL(/art=zolotoy-moment-lebedya/);
        await p.goBack();
        await hidden();
        assert.equal(p.url(),start);
        assert(Math.abs(await p.evaluate(()=>scrollY)-top)<4,'catalogue scroll position changed');
        await p.goForward();
        await wait('#art-viewer[open]');
        assert.equal(await q('#av-title').textContent(),'Золотой момент лебедя');
        await press('#av-close');
        await p.waitForURL(start);
        await press('.work .ph');
        await wait('#art-viewer[open]');
        await p.keyboard.press('Escape');
        await p.waitForURL(start);
        await press('.work .ph');
        await press('#av-room');
        await wait('#scale[open]');
        await p.goBack();
        await hidden();
        assert.equal(p.url(),start);
        await press('.work .try');
        await wait('#scale[open]');
        await p.goBack();
        await hidden();
        assert.equal(p.url(),start);
        await press('.arc-layout');
        await press('.arc .art-title-link');
        await press('#av-room');
        await wait('#scale[open]');
        assert.equal(await q('#sc-cta').textContent(),'Заказать');
        await p.goBack();
        await hidden();
        assert.equal(p.url(),start);
        // An incoming artwork URL must not insert a synthetic catalogue visit.
        await p.goto(new URL('?art=lebedi',base).href,{waitUntil:'domcontentloaded'});
        await wait('#art-viewer[open]');
        await p.goBack({waitUntil:'domcontentloaded'});
        assert.equal(p.url(),start);
      }
      const direct=new URL('?art=tsvetochnaya-kolybel',base);
      await p.goto(direct.href,{waitUntil:'domcontentloaded'});
      await press('#av-room');
      await q('#room .photo').evaluate(img=>img.decode());
      assert.equal(await q('#sc-cta').textContent(),'Купить');
      assert.match(await q('#sc-cta').getAttribute('href'),/^https:\/\/t\.me\/majewska_art\?/);
      await checkControls('room');
      if(width===1168 || width===390)await downloadPreview();
      await press('#room [data-mode=wall]');
      await q('.upload input').setInputFiles(scene);
      await wait('#room .wallimg');
      await q('#room .wallimg').evaluate(img=>img.decode());
      await checkControls('wall');
      if(width===1168 || width===390)await downloadPreview();
      if(!touch){
        await q('#sc-ry').press('ArrowRight');
        assert.equal(await q('#sc-ry').inputValue(),'1');
        await press('#sc-reset');
        assert.equal(await q('#sc-ry').inputValue(),'0');
      }
      await press('#sc-close');
      await hidden();
      await p.waitForURL(base.href);
      assert.deepEqual(errors,[]);
      await p.close();
      console.log(width,height,'OK');
    }
  } finally { await browser.close(); }
})().catch(err=>{console.error(err);process.exitCode=1});
