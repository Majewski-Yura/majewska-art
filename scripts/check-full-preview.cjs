// Run against the PHP entry point. Use WEBKIT=1 to cover the mobile viewport fallback.
const {chromium,webkit}=require('playwright');
const assert=require('node:assert/strict');
const path=require('node:path');
const url=new URL('?art=zolotoy-moment-lebedya',process.argv[2] || 'http://localhost:8000/');
const ios=process.env.WEBKIT==='1';

(async()=>{
  const browser=ios ? await webkit.launch({executablePath:webkit.executablePath()}) :
    await chromium.launch({executablePath:process.env.CHROME_PATH || undefined});
  try {
    for (const [width,height,mobile] of [[390,844,true],[1366,800,false]]) {
      const page=await browser.newPage({viewport:{width,height},isMobile:mobile,hasTouch:mobile,reducedMotion:'reduce'});
      const errors=[];
      page.setDefaultTimeout(9500);
      page.on('pageerror',err=>errors.push(err.message));
      const el=s=>page.locator(s);
      const tap=s=>mobile ? el(s).tap() : el(s).click();
      const photo=el('#sc-full .room');
      const closed=async()=>{
        await el('#sc-full').waitFor({state:'hidden'});
        await page.waitForFunction(()=>!document.fullscreenElement && !document.querySelector('#sc-full img'));
        assert(await el('#scale[open]').isVisible());
        assert.equal(page.url(),url.href);
      };
      const checkFrame=async()=>{
        await el('#sc-full[open]').waitFor();
        await page.waitForFunction(()=>{
          const r=document.querySelector('#sc-full .room').getBoundingClientRect();
          return r.x>=-1 && r.y>=-1 && Math.min(Math.abs(r.x),Math.abs(r.y))<1 &&
            Math.abs(2*r.x+r.width-innerWidth)<1 && Math.abs(2*r.y+r.height-innerHeight)<1;
        });
        assert.equal(await photo.locator('.sw,.lamp,button,.info,.sc-bar').count(),0);
        assert(await page.evaluate(()=>[[2,2],[innerWidth/2,innerHeight/2],[innerWidth-2,innerHeight-2]]
          .every(([x,y])=>document.elementFromPoint(x,y)?.closest('#sc-full'))));
        assert(await photo.evaluate(frame=>{
          const original=document.querySelector('#room .wall-scene') || document.querySelector('#room');
          const src=(el,s)=>el.querySelector(s).src;
          const position=el=>{
            const box=el.getBoundingClientRect(),art=el.querySelector('.art').getBoundingClientRect();
            return [(art.x-box.x)/box.width,(art.y-box.y)/box.height,art.width/box.width,art.height/box.height];
          };
          const placed=position(original);
          return src(frame,'.wallimg,.photo')===src(original,'.wallimg,.photo') &&
            src(frame,'.art img')===src(original,'.art img') &&
            position(frame).every((v,i)=>Math.abs(v-placed[i])<.001);
        }));
      };
      await page.goto(url.href,{waitUntil:'domcontentloaded'});
      await tap('#av-room');
      await tap('#sc-tones-row [title="Шалфей"]');
      await el('#room .photo').evaluate(img=>img.decode());
      await tap('#room .art');
      await checkFrame();
      if (mobile) {
        await page.setViewportSize({width:height,height:width});
        await checkFrame();
        await page.setViewportSize({width,height});
        await checkFrame();
        if (!ios) {
          const session=await page.context().newCDPSession(page);
          const touch=(type,xy)=>session.send('Input.dispatchTouchEvent',{
            type,touchPoints:xy.map(([x,y],id)=>({x,y,id}))
          });
          await touch('touchStart',[[145,406],[245,406]]);
          await touch('touchMove',[[90,406],[300,406]]);
          await touch('touchEnd',[]);
          assert((await photo.boundingBox()).width>width*1.8);
          const before=await photo.boundingBox();
          await touch('touchStart',[[130,400]]);
          await touch('touchMove',[[185,400]]);
          await touch('touchEnd',[]);
          assert((await photo.boundingBox()).x>before.x+40);
        }
      }
      await tap('#sc-full button');
      await closed();
      assert.equal(await el('#sc-tones-row [title="Шалфей"]').getAttribute('aria-pressed'),'true');
      if (!mobile) {
        await el('#room .room-background').press('Enter');
        await checkFrame();
        await page.keyboard.press('Escape');
        await closed();
      }
      await tap('#scale [data-mode=wall]');
      await el('.upload input').setInputFiles(path.join(__dirname,'../interiors/bed-wall.jpg'));
      await el('#room .wallimg').evaluate(img=>img.decode());
      await tap('#sc-light');
      await tap('#room .lamp');
      assert(await el('#sc-full').isHidden());
      const art=el('#room .art');
      const r=await art.boundingBox(), x=r.x+r.width/2, y=r.y+r.height/2;
      await page.mouse.move(x,y);
      await page.mouse.down();
      await page.mouse.move(x+30,y+24,{steps:5});
      await page.mouse.up();
      assert(await el('#sc-full').isHidden());
      const moved=await art.boundingBox();
      assert(moved.x>r.x+25);
      await tap('#room .art');
      await checkFrame();
      await tap('#sc-full button');
      await closed();
      assert.deepEqual(await art.boundingBox(),moved);
      assert.equal(await el('#sc-light').getAttribute('aria-pressed'),'true');
      const wall=await el('#room').boundingBox();
      if (mobile) await page.touchscreen.tap(wall.x+25,wall.y+25);
      else await page.mouse.click(wall.x+25,wall.y+25);
      await checkFrame();
      await page.keyboard.press('Escape');
      await closed();
      await tap('#room .sw-next');
      assert(await el('#sc-full').isHidden());
      assert.equal(await el('#sc-title').textContent(),'Шёпот листьев');
      assert.deepEqual(errors,[]);
      console.log(width,height,'clean preview, original composition, return and gestures OK');
      await page.close();
    }
  } finally { await browser.close(); }
})().catch(e=>{console.error(e);process.exitCode=1});
