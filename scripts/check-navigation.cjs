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
      const checkNote=async prefix=>{
        const note=q('#'+prefix+'-order-note');
        const link=q(prefix==='av'?'#av-buy':'#sc-cta');
        assert.equal(await note.textContent(),'Откроется Telegram с готовым сообщением');
        assert.equal(await link.getAttribute('aria-describedby'),prefix+'-order-note');
        assert.equal(await note.getAttribute('role'),'tooltip');
        await p.mouse.move(1,1);
        await note.waitFor({state:'hidden'});
        const buy=await link.boundingBox();
        if(touch){
          assert.equal(await note.evaluate(el=>getComputedStyle(el).display),'none');
          // Exercise the first tap without visiting Telegram.
          await link.evaluate(a=>a.addEventListener('click',e=>{
            e.preventDefault();a.dataset.tapped='yes';
          },{once:true}));
          await link.tap();
          assert.equal(await link.getAttribute('data-tapped'),'yes');
          assert(await note.isHidden());
          return;
        }
        await link.hover();
        await note.waitFor({state:'visible'});
        const rect=await note.boundingBox();
        assert(rect && rect.y>=0 && rect.y+rect.height<=buy.y && rect.x>=0 && rect.x+rect.width<=width+1 &&
          rect.x<buy.x+buy.width && rect.x+rect.width>buy.x,
          JSON.stringify({prefix,width,height,rect,buy}));
        assert.deepEqual(await link.boundingBox(),buy,'showing the tooltip moved the button');
        await p.mouse.move(1,1);
        await note.waitFor({state:'hidden'});
        await p.keyboard.press('Tab');
        await link.focus();
        await note.waitFor({state:'visible'});
        await link.blur();
        await note.waitFor({state:'hidden'});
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
        await checkNote('sc');
        // The mode labels and corner actions must stay legible without covering the photo.
        const controls=await q('#scale .sc-bar').evaluate(bar=>{
          const photo=document.querySelector('#room').getBoundingClientRect();
          const luminance=value=>{
            const [r,g,b]=value.match(/[\d.]+/g).map(Number).map(x=>x/255)
              .map(x=>x<=.04045?x/12.92:((x+.055)/1.055)**2.4);
            return .2126*r+.7152*g+.0722*b+.05;
          };
          return [...bar.querySelectorAll('button')].map(el=>{
            const r=el.getBoundingClientRect(), style=getComputedStyle(el);
            const fg=luminance(style.color);
            const bg=luminance(style.backgroundColor==='rgba(0, 0, 0, 0)' ?
              getComputedStyle(el.parentElement).backgroundColor : style.backgroundColor);
            return {key:el.id||el.dataset.mode,
              outside:r.bottom<=photo.top+.5 || r.left>=photo.right-.5,
              reachable:el.contains(document.elementFromPoint(r.x+r.width/2,r.y+r.height/2)),
              fits:el.scrollWidth<=el.clientWidth+1 && r.height>=40 && r.width>=36,
              contrast:el.dataset.mode ? Math.max(fg,bg)/Math.min(fg,bg) : null};
          });
        });
        assert.deepEqual(controls.map(c=>c.key),['sc-close','wall','room','sc-fav','sc-share']);
        assert(controls.every(c=>c.outside && c.reachable && c.fits && (c.contrast===null || c.contrast>=4.5)),
          JSON.stringify({width,height,name,controls}));
        if(name==='wall'){
          assert(await q('#sc-title').evaluate(el=>{
            const bounds=el.parentElement.getBoundingClientRect(), r=el.getBoundingClientRect();
            return r.top>=bounds.top-1 && r.bottom<=bounds.bottom+1;
          }), 'title clipped after loading a wall photo');
        }
        const before=await read();
        await snap(name);
        assert(before.every(v=>v.active&&v.inside),JSON.stringify({width,height,name,before}));
        await p.locator('#scale .info').evaluate(el=>el.scrollTop=el.scrollHeight);
        const after=await read();
        assert.deepEqual(after,before,'actions moved with settings on '+width);
        if(name==='room' && touch){
          assert(await q('#sc-tones-row').evaluate(el=>{
            const pane=el.closest('.info').getBoundingClientRect(), row=el.getBoundingClientRect();
            return row.height>0 && row.top>=pane.top-1 && row.bottom<=pane.bottom+1;
          }),'palette not reachable above fixed buttons on '+width);
        }
        if(name==='wall')await snap('tools');
      };
      if(width===390 || width===1168){
        const start=new URL('?utm_source=gallery-test',base).href;
        await p.goto(start,{waitUntil:'domcontentloaded'});
        await q('#site-preloader').waitFor({state:'detached'});
        assert.equal(await p.locator('figure[data-art-index] a.art-title-link').count(),25);
        const contrast=await q('.work .try').evaluate(el=>{
          const luminance=value=>{
            const [r,g,b]=value.match(/[0-9.]+/g).slice(0,3).map(Number).map(x=>x/255)
              .map(x=>x<=.04045?x/12.92:((x+.055)/1.055)**2.4);
            return .2126*r+.7152*g+.0722*b+.05;
          };
          const a=luminance(getComputedStyle(el).color);
          const b=luminance(getComputedStyle(document.body).backgroundColor);
          return Math.max(a,b)/Math.min(a,b);
        });
        assert(contrast>=4.5,'catalogue contrast '+contrast);
        const first='.work .art-title-link';
        await q(first).evaluate(el=>el.scrollIntoView({block:'center'}));
        const top=await p.evaluate(()=>scrollY);
        await press(first);
        await wait('#art-viewer[open]');
        assert(await q('#av-all').isHidden());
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
        await press('#archive .arc-layout');
        await press('.arc .art-title-link');
        await press('#av-room');
        await wait('#scale[open]');
        assert.equal(await q('#sc-cta').textContent(),'Заказать');
        await checkNote('sc');
        await p.goBack();
        await hidden();
        assert.equal(p.url(),start);
        await p.goto(new URL('?utm_source=gallery-test&art=lebedi',base).href,{waitUntil:'domcontentloaded'});
        await wait('#av-all');
        await press('#av-next');
        await press('#av-all');
        await hidden();
        await p.waitForURL(start+'#works');
        assert(await q('#works .head h2').evaluate(el=>el.getBoundingClientRect().top>=0 &&
          el.getBoundingClientRect().bottom<innerHeight && document.activeElement===el));
        await press('.work .art-title-link');
        await wait('#art-viewer[open]');
        assert(await q('#av-all').isHidden());
        await p.goBack();
        await hidden();
        assert.equal(p.url(),start+'#works');
        // An incoming artwork URL must not insert a synthetic catalogue visit.
        await p.goto(new URL('?art=lebedi',base).href,{waitUntil:'domcontentloaded'});
        await wait('#art-viewer[open]');
        await p.goBack({waitUntil:'domcontentloaded'});
        assert.equal(p.url(),start+'#works');
      }
      const direct=new URL('?art=tsvetochnaya-kolybel',base);
      await p.goto(direct.href,{waitUntil:'domcontentloaded'});
      await wait('#av-all');
      await q('#av-move img').evaluate(img=>img.decode());
      await p.evaluate(()=>document.fonts.ready);
      await q('#art-viewer.av-enter').waitFor({state:'detached'});
      await checkNote('av');
      assert(await q('#av-all').evaluate(el=>{
        const r=el.getBoundingClientRect();
        return document.elementFromPoint(r.x+r.width/2,r.y+r.height/2)?.closest('a')===el;
      }));
      await snap('viewer');
      assert.deepEqual(await p.locator('.av-actions > button').allTextContents(),['Примерить на своей стене','Визуалы']);
      await press('#av-move > .pic');
      await wait('#scale.only-upload[open] .cam-open');
      assert.equal(await q('#scale [data-mode=wall]').getAttribute('aria-pressed'),'true');
      assert(await q('#room .upload .link').isVisible());
      await press('#scale [data-mode=room]');
      await q('#room .photo').evaluate(img=>img.decode());
      assert.equal(await q('#sc-cta').textContent(),'Купить');
      assert.match(await q('#sc-cta').getAttribute('href'),/^https:\/\/t\.me\/majewska_art\?/);
      await checkControls('room');
      if(width===1168 || width===390)await downloadPreview();
      await press('#scale [data-mode=wall]');
      await wait('#scale.only-upload .upload');
      await press('#scale [data-mode=room]');
      await wait('#room .photo');
      await press('#scale [data-mode=wall]');
      await q('.upload input').setInputFiles(scene);
      await wait('#room .wallimg');
      await q('#room .wallimg').evaluate(img=>img.decode());
      assert(await q('#sc-scale-hint').isVisible());
      await checkControls('wall');
      if(width===1168 || width===390)await downloadPreview();
      if(!touch){
        assert(await q('#sc-ry').isHidden());
        await press('#sc-persp summary');
        await checkControls('expanded');
        await q('#sc-ry').press('ArrowRight');
        assert.equal(await q('#sc-ry').inputValue(),'1');
        await press('#sc-persp summary');
        assert(await q('#sc-ry').isHidden());
        await press('#sc-persp summary');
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
