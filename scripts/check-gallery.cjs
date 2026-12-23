// Check the catalogue tour, the animated viewer and the buyer questions in a real layout.
const {chromium, webkit} = require('playwright');
const assert = require('node:assert/strict');
const url=process.argv[2] || 'http://localhost:8000/';
const ios=process.env.WEBKIT==='1';

(async()=>{
  const browser=ios ? await webkit.launch({executablePath:webkit.executablePath()}) : await chromium.launch({executablePath:process.env.CHROME_PATH || undefined});
  try {
    for (const width of ios ? [390] : [390,1366]) {
      const mobile=width===390;
      const p=await browser.newPage({viewport:{width,height:844},isMobile:mobile,hasTouch:mobile,reducedMotion:'no-preference'});
      const errors=[];
      p.on('pageerror',e=>errors.push(e.message));
      p.setDefaultTimeout(15000);
      const q=s=>p.locator(s).first();
      const press=s=>mobile?q(s).tap():q(s).click();
      const center=s=>q(s).evaluate(n=>n.scrollIntoView({block:'center',behavior:'instant'}));
      await p.goto(url,{waitUntil:'domcontentloaded'});
      await q('#site-preloader').waitFor({state:'detached'});
      assert(await q('.bigline + #try + #works').count());
      assert(await q('#reviews + #faq').count());
      assert.equal(await q('#try-video').getAttribute('src'),null);
      if (mobile) {
        // Leave bandwidth for the hero until the stock strip approaches the screen.
        assert.equal(await p.locator('#works-list .pic img[src]').count(),1);
      }
      const shortcut = q('#try-quick');
      const corner = await shortcut.boundingBox();
      assert(corner.x>0 && corner.x+corner.width<=width && corner.y+corner.height>800);
      assert.equal(await q('#try-quick video').evaluate(v=>v.muted && v.playsInline && v.loop),true);
      if (!ios) await p.waitForFunction(()=>document.querySelector('#try-quick video').currentTime>0);
      const pause=await p.addStyleTag({content:
        '#try :is(.try-copy,.try-phone) { animation-play-state:paused!important }'
      });
      await center('#try');
      await q('#try.try-shown.try-visible').waitFor();
      const motion=await q('#try').evaluate(el=>{
        const copy=el.querySelector('.try-copy'),phone=el.querySelector('.try-phone');
        const demo=el.querySelector('.try-demo');
        const left=n=>n.getBoundingClientRect().left;
        const from=[left(copy),left(phone)];
        const rings=['::before','::after'].map(p=>getComputedStyle(demo,p).animationName);
        const slides=[copy,phone].flatMap(n=>n.getAnimations().filter(a=>a.animationName==='trySlide'));
        slides.forEach(a=>a.finish());
        return {rings,opposed:from[0]<left(copy) && from[1]>left(phone),tilted:getComputedStyle(phone).transform!=='none'};
      });
      await pause.evaluate(el=>el.remove());
      assert(motion.opposed && motion.tilted);
      assert.deepEqual(motion.rings,['tryRipple','tryRipple']);
      await p.waitForFunction(()=>document.querySelector('#try-video').currentTime>.08);
      const checkHeader=shown=>p.waitForFunction(visible=>{
        const box=document.querySelector('header.top').getBoundingClientRect();
        return visible ? Math.abs(box.top)<1 : box.bottom<=0;
      },shown);
      await checkHeader(!mobile);
      if (mobile) {
        await p.evaluate(()=>window.scrollBy(0,-60));
        await checkHeader(true);
        await center('#try');
        await checkHeader(false);
      }
      const section=await q('#try').boundingBox();
      const phone=await q('.try-phone').boundingBox();
      const copy=await q('.try-copy').boundingBox();
      assert(copy.x+copy.width<=phone.x && phone.y<copy.y+copy.height);
      if(mobile) assert(section.height<410);
      const catalogLeft=(await q('#works .head h2').boundingBox()).x;
      assert.equal(await q('.works-controls .arc-layout').isVisible(),mobile);
      for (const selector of ['#try-title', '#try .try-copy p', '#try-start']) {
        const left=(await q(selector).boundingBox()).x;
        assert(Math.abs(left-catalogLeft)<1, selector+' should align with the catalogue');
      }
      await press('#try-play');
      assert(await q('#try-video').evaluate(v=>v.paused));
      await press('#try-expand');
      await p.waitForFunction(()=>{
        const v=document.querySelector('#try-player[open] video');
        return v && v.controls && Math.abs(v.duration-18)<0.1 && !v.paused;
      });
      assert((await q('#try-video').boundingBox()).width>phone.width);
      await press('#try-player button');
      await q('.try-phone video').waitFor();
      assert(await q('#try-video').evaluate(v=>v.paused && !v.controls));
      assert(Math.abs((await q('#try').boundingBox()).height-section.height)<1);
      await press('#try-play');
      await p.waitForFunction(()=>!document.querySelector('#try-video').paused);
      assert.deepEqual(await shortcut.boundingBox(),corner);
      if (mobile) assert(corner.width<=170 && corner.height<=50);
      assert(await q('#try-quick span').isVisible());
      assert.equal((await q('#try-quick span').innerText()).replace(/\s+/g,' '),'Примерить на своей стене');
      await press('#try-quick');
      await q('#scale.only-upload[open] .upload .cam-open').waitFor();
      assert(await shortcut.isHidden());
      assert(await q('#room .upload .link').isVisible());
      await press('#sc-close');
      await q('#scale').waitFor({state:'hidden'});
      await shortcut.waitFor();
      await press('#try-dismiss');
      assert(await shortcut.isHidden() && await q('#scale').isHidden());
      assert(await q('#try-quick video').evaluate(v=>v.paused));
      await press('#try-start');
      await q('#scale.only-upload[open]').waitFor();
      assert.deepEqual(await p.locator('#scale .modes button').allTextContents(),['Своя стена','Визуалы']);
      assert.equal(await q('#scale [data-mode=wall]').getAttribute('aria-pressed'),'true');
      assert(await q('#room .upload .cam-open').isVisible());
      assert(await q('#room .upload .link').isVisible());
      assert(await q('#camera-preview').isHidden());
      await press('#scale [data-mode=room]');
      assert.equal(await q('#sc-title').textContent(),'Цветочная колыбель');
      assert(await q('#try-video').evaluate(v=>v.paused));
      await press('#room .sw-next');
      await p.waitForFunction(()=>document.querySelector('#sc-title').textContent==='Золотой момент лебедя');
      await press('#sc-close');
      await q('#scale').waitFor({state:'hidden'});
      const viewer=q('#art-viewer');
      const checkHover=async selector=>{
        if(mobile) return;
        await q(selector).hover();
        await p.waitForTimeout(650); // Longer than the old 350 ms hover delay.
        assert(await viewer.isHidden(),selector+' opened on hover');
        assert(await q('#scale').isHidden());
        assert(!new URL(p.url()).searchParams.has('art'));
      };
      for(const selector of ['.work .ph','.arc .ph']) {
        await center(selector);
        await q('#try.try-visible').waitFor({state:'detached'});
        if (mobile && selector==='.work .ph') {
          // A fast swipe can jump to the last painting before another intersection event.
          await p.waitForFunction(()=>Array.from(document.querySelectorAll('#works-list .pic'))
            .every(pic=>Array.from(pic.children).some(img=>img.complete && img.naturalWidth>0)));
        }
        await q(selector).locator('img').first().evaluate(n=>n.decode());
        await p.waitForTimeout(550);
        if(mobile){
          const section=selector.startsWith('.work')?'#works':'#archive';
          const row=q(section+'-list');
          const target=await row.evaluate(n=>n.children[1].offsetLeft-n.children[0].offsetLeft);
          if(!ios){
            const session=await p.context().newCDPSession(p);
            const y=(await row.boundingBox()).y+100;
            const touch=(type,x)=>session.send('Input.dispatchTouchEvent',{type,touchPoints:x==null?[]:[{x,y}]});
            for(const dir of [1,-1]){
              const edge=await row.evaluate((n,dir)=>{
                n.scrollLeft=dir>0?n.scrollWidth:0;
                return n.scrollLeft;
              },dir);
              await touch('touchStart',195);
              for(let n=1;n<=5;n++) await touch('touchMove',195-dir*28*n);
              const stretch=await row.evaluate(n=>parseFloat(n.style.translate));
              assert(stretch*dir < -15 && Math.abs(stretch)<64);
              await touch('touchEnd');
              await p.waitForFunction(s=>!document.querySelector(s+'-list').style.translate,section);
              assert(Math.abs(await row.evaluate(n=>n.scrollLeft)-edge)<1);
              assert(await viewer.isHidden());
            }
            await touch('touchStart',300);
            for(let n=1;n<=6;n++) await touch('touchMove',300-target*.1*n);
            assert(await row.evaluate(n=>n.scrollLeft>0 && +n.querySelector('.ph').style.scale<1 &&
              n.querySelector('.art-tool').style.translate!==''));
            await p.waitForTimeout(120);
            await touch('touchEnd');
            await session.detach();
          } else await press(section+' [data-dir="1"]');
          await p.waitForFunction(([s,x])=>{
            const row=document.querySelector(s+'-list');
            return Math.abs(row.scrollLeft-x)<2 && !row.style.scrollSnapType &&
              !row.querySelector('.ph').style.scale && !row.querySelector('.art-tool').style.translate;
          },[section,target]);
          assert(await viewer.isHidden());
          await press(section+' [data-dir="-1"]');
          await p.waitForFunction(s=>{
            const row=document.querySelector(s+'-list');
            return row.scrollLeft<1 && !row.style.scrollSnapType;
          },section);
        }
        await checkHover(selector);
        // Focus follows the close button. It must not pull the dialog sideways
        // while the button slides into view, even on the very first frame.
        await viewer.evaluate(el=>{
          el.addEventListener('focusin',()=>{
            el.maxShift=0;
            function sample() {
              el.maxShift=Math.max(el.maxShift,Math.abs(el.scrollLeft),Math.abs(el.scrollTop));
              if(el.classList.contains('av-enter')) requestAnimationFrame(sample);
            }
            requestAnimationFrame(sample);
          },{once:true});
        });
        await press(selector);
        await viewer.waitFor();
        assert(await viewer.evaluate(el=>el.classList.contains('av-enter')));
        assert(await q('#av-prev').evaluate(el=>getComputedStyle(el).animationName==='avControls'));
        await q('#art-viewer.av-enter').waitFor({state:'detached'});
        assert.equal(await viewer.evaluate(el=>el.maxShift),0,selector+' moved during opening');
        assert.equal(await q('#av-title').textContent(),await q(selector+' img').getAttribute('alt'));
        if(mobile && selector==='.work .ph'){
          const title=await q('#av-title').textContent();
          for(const dir of [1,-1]){
            await press(dir>0?'#av-next':'#av-prev');
            const state=await p.evaluate(()=>{
              const picture=document.querySelector('#av-move').firstElementChild;
              const motion=picture.getAnimations()[0].effect;
              return {start:new DOMMatrix(motion.getKeyframes()[0].transform).m41,
                width:document.querySelector('#av-stage').clientWidth,
                caption:document.querySelector('.av-caption').getAnimations().length};
            });
            assert.equal(state.start,dir*state.width);
            assert(state.caption>0);
            await q('#av-stage .av-side').waitFor({state:'detached'});
          }
          assert.equal(await q('#av-title').textContent(),title);
        }
        if(selector==='.work .ph') await press('#av-close');
        else await p.keyboard.press('Escape');
        assert(await viewer.evaluate(el=>el.classList.contains('av-exit')));
        await viewer.waitFor({state:'hidden'});
        assert(await q(selector).isVisible());
        assert.equal(await p.locator('#av-share,#av-fav').count(),0);
      }
      if (!mobile) {
        const art=q('.work .ph > .pic');
        await p.mouse.move(1,1);
        await center('.work .ph > .pic');
        await p.waitForTimeout(650);
        await art.hover();
        await p.waitForFunction(()=>getComputedStyle(document.querySelector('.work .ph > .pic')).animationName==='artGlow');
        if(await viewer.getAttribute('data-previews')==='on'){
          const detail=q('.work-previews button');
          await detail.waitFor();
          await detail.hover();
          const button=await detail.boundingBox();
          assert(Math.abs(button.width-button.height)<1 && button.width>=44);
          await detail.click();
          await q('#av-move>.av-fragment').waitFor();
          await press('#av-close');
          await viewer.waitFor({state:'hidden'});
        }else{
          assert.equal(await p.locator('.work-previews').count(),0);
          assert(await q('#av-media').isHidden());
        }
        await p.mouse.move(1,1);
        await q('.work-previews').waitFor({state:'detached'});
      }
      await center('#archive .arc-layout');
      await press('#archive .arc-layout');
      await checkHover('#archive-list .ph');
      await press('#archive-list .ph');
      await press('#av-next');
      await press('#av-close');
      await viewer.waitFor({state:'hidden'});
      assert.equal(await p.locator('.arc .ph[style*="visibility: hidden"]').count(),0);
      // Collapsing the tall grid without scrolling must not leave the portrait above its section.
      await center('#archive .arc-layout');
      await p.evaluate(()=>scrollBy(0,20));
      await p.evaluate(()=>new Promise(done=>requestAnimationFrame(()=>requestAnimationFrame(done))));
      await press('#archive .arc-layout');
      await q('#archive-list:not(.is-grid)').waitFor();
      assert(await p.evaluate(()=>document.querySelector('.about .par').getBoundingClientRect().top >=
        document.querySelector('#archive-list').getBoundingClientRect().bottom));
      const questionCount=await q('#site-data').evaluate(n=>JSON.parse(n.textContent).faq.length);
      assert.equal(await p.locator('#faq summary').count(),questionCount);
      assert.equal(await p.locator('#faq summary svg[aria-hidden=true]').count(),questionCount);
      assert.doesNotMatch(await q('#faq-list').innerText(),/по моей фотографии/i);
      if (mobile) {
        assert(await p.locator('#faq summary, #faq summary svg').evaluateAll(nodes =>
          nodes.every(el => getComputedStyle(el).webkitTapHighlightColor === 'rgba(0, 0, 0, 0)')));
      }
      await press('#faq summary');
      assert(await q('#faq details p').isVisible());
      await press('#faq summary');
      assert(await q('#faq details p').isHidden());
      assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
      await p.reload({waitUntil:'domcontentloaded'});
      await q('#site-preloader').waitFor({state:'detached'});
      assert(await shortcut.isHidden());
      assert.equal(await q('#try-quick video').getAttribute('src'),null);
      assert.deepEqual(errors,[]);
      console.log(ios?'WebKit':'Chromium',width,'tour, video, animated gallery, return to grid and FAQ passed');
      await p.close();
    }
  } finally {await browser.close();}
})().catch(e=>{ console.error(e);process.exitCode=1; });
