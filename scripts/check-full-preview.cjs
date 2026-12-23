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
      const session=mobile&&!ios ? await page.context().newCDPSession(page) : null;
      const touch=(type,xy)=>session.send('Input.dispatchTouchEvent',{
        type,touchPoints:xy.map(([x,y],id)=>({x,y,id}))
      });
      const swipe=async(dx,dy=0,x=width/2,y=height/2)=>{
        if (session) {
          await touch('touchStart',[[x,y]]);
          await touch('touchMove',[[x+dx,y+dy]]);
          await touch('touchEnd',[]);
        } else {
          await page.mouse.move(x,y);
          await page.mouse.down();
          await page.mouse.move(x+dx,y+dy,{steps:5});
          await page.mouse.up();
        }
      };
      const closed=async(expected=url.href)=>{
        await el('#sc-full').waitFor({state:'hidden'});
        await page.waitForFunction(()=>!document.fullscreenElement && !document.querySelector('#sc-full img'));
        assert(await el('#scale[open]').isVisible());
        assert.equal(page.url(),expected);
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
      const nextUrl=new URL('?art=shepot-listev',url).href;
      const editorRoundTrip=async()=>{
        const room=await el('#room').boundingBox(),x=room.x+room.width/2,y=room.y+room.height*.82;
        const src=()=>el('#room .photo,#room .wallimg').getAttribute('src');
        const initial=await src();
        const art=await el('#room .art').boundingBox();
        if (await el('#room .wallimg').count()) await swipe(-125,0,x,y);
        else await swipe(-125,0,art.x+art.width/2,art.y+art.height/2);
        await closed(nextUrl);
        assert.equal(await el('#sc-title').textContent(),'Шёпот листьев');
        assert.equal(await src(),initial);
        await swipe(125,0,x,y);
        await closed();
        assert.equal(await el('#sc-title').textContent(),'Золотой момент лебедя');
        assert.equal(await src(),initial);
      };
      const selected=async(next)=>{
        const title=next?'Шёпот листьев':'Золотой момент лебедя';
        await page.waitForFunction(name=>['#room','#sc-full[open]'].every(s=>{
          const img=document.querySelector(s+' .art img');
          return img?.alt===name && img.complete && img.naturalWidth && !img.dataset.original;
        }),title);
        assert.equal(page.url(),next?nextUrl:url.href);
        assert.equal(await el('#sc-title').textContent(),title);
        assert(new URL(await el('#sc-cta').getAttribute('href')).searchParams.get('text').includes(title));
        await checkFrame();
      };
      const roundTrip=async()=>{
        const background=await photo.locator('.photo,.wallimg').elementHandle();
        await swipe(-135);
        await selected(true);
        await swipe(135);
        await selected(false);
        assert(await background.evaluate(n=>n.isConnected));
      };
      await page.goto(url.href,{waitUntil:'domcontentloaded'});
      await tap('#av-room');
      await tap('#sc-tones-row [title="Шалфей"]');
      await el('#room .photo').evaluate(img=>img.decode());
      const gap=(await el('#room').boundingBox()).x-(await el('#scale').boundingBox()).x;
      if (mobile) assert.equal(gap,0);
      else assert(gap>=16);
      await editorRoundTrip();
      await tap('#room .art');
      await checkFrame();
      await swipe(12,110);
      await swipe(-12);
      await selected(false);
      await roundTrip();
      if (mobile) {
        await page.setViewportSize({width:height,height:width});
        await checkFrame();
        await page.setViewportSize({width,height});
        await checkFrame();
        if (!ios) {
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
        await page.keyboard.press('ArrowRight');
        await selected(true);
        await page.keyboard.press('ArrowLeft');
        await selected(false);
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
      await page.mouse.move(x+60,y+12,{steps:5});
      await page.mouse.up();
      assert(await el('#sc-full').isHidden());
      const moved=await art.boundingBox();
      assert(moved.x>r.x+25);
      await closed();
      await editorRoundTrip();
      await tap('#room .art');
      await checkFrame();
      await roundTrip();
      await tap('#sc-full button');
      await closed();
      assert.deepEqual(await art.boundingBox(),moved);
      assert.equal(await el('#sc-light').getAttribute('aria-pressed'),'true');
      const wall=await el('#room').boundingBox();
      if (mobile) await page.touchscreen.tap(wall.x+25,wall.y+25);
      else await page.mouse.click(wall.x+25,wall.y+25);
      await checkFrame();
      await swipe(-145);
      await selected(true);
      await page.keyboard.press('Escape');
      await closed(nextUrl);
      assert.equal(await el('#sc-title').textContent(),'Шёпот листьев');
      await tap('#room .sw-prev');
      await tap('#room .sw-next');
      assert(await el('#sc-full').isHidden());
      assert.equal(await el('#sc-title').textContent(),'Шёпот листьев');
      assert.deepEqual(errors,[]);
      console.log(width,height,'clean preview, original composition, return and gestures OK');
      await page.close();
    }
  } finally { await browser.close(); }
})().catch(e=>{console.error(e);process.exitCode=1});
