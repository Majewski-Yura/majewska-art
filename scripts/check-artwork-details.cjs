// Pass a site URL as the first argument. Only inspect the purchase link, never open Telegram.
const {chromium,webkit}=require('playwright');
const assert=require('node:assert/strict');
const base=process.argv[2] || 'http://localhost:8000/';
const ios=process.env.WEBKIT==='1';
(async()=>{
  const browser=ios?await webkit.launch({executablePath:webkit.executablePath()}):
    await chromium.launch({executablePath:process.env.CHROME_PATH||undefined});
  try {
    for(const width of ios?[390]:[1366,320,390]){
      const mobile=width<=760;
      const p=await browser.newPage({viewport:{width,height:width===320?568:844},isMobile:mobile,hasTouch:mobile,reducedMotion:'reduce'});
      // Use a fixed official quote so these assertions do not depend on the calendar.
      await p.addInitScript(()=>{Date.now=()=>Date.parse('2026-12-22T09:00:00Z');});
      const errors=[];
      p.on('pageerror',e=>errors.push(e.message));
      p.setDefaultTimeout(12000);
      const loc=s=>p.locator(s);
      const press=s=>mobile?loc(s).tap():loc(s).click();
      // Only lightweight mobile neighbours may accompany the requested original.
      // Closing early must restore a usable catalogue.
      const requests = [];
      let release;
      const waiting = new Promise(resolve=>{release=resolve;});
      const hold = async route=>{
        const request=route.request();
        if (['image','media'].includes(request.resourceType())) {
          requests.push(request.url());
          if (!request.url().includes('/media/quick-')) await waiting;
        }
        await route.continue();
      };
      const pattern='**/media/*';
      await p.route(pattern,hold);
      try {
        await p.goto(new URL('?art=zolotoy-moment-lebedya',base).href,{waitUntil:'domcontentloaded'});
        await loc('#av-all').waitFor();
        await p.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
        const original=await p.evaluate(()=>{
          const work=JSON.parse(document.querySelector('#site-data').textContent).works
            .find(w=>w.slug===new URL(location.href).searchParams.get('art'));
          return new URL(work.wallImg||work.img,document.baseURI).href;
        });
        assert.equal(await loc('#av-move img').first().evaluate(img=>img.src),original);
        if (await loc('link[data-art-preload]').count()) {
          const preview=loc('#av-move .av-preview');
          await preview.evaluate(img=>img.decode());
          assert(await preview.evaluate(img=>{
            const full=img.previousElementSibling;
            return img.naturalWidth>0 && img.naturalWidth<=360 && !full.complete &&
              getComputedStyle(full).opacity==='0' && getComputedStyle(img).opacity==='1' &&
              img.offsetWidth===full.offsetWidth && img.offsetHeight===full.offsetHeight;
          }));
        }
        assert.deepEqual(requests.filter(url=>!url.includes('/media/quick-')),[original]);
        if (await loc('link[data-art-preload]').count()) {
          const nearby=await p.evaluate(()=>{
            const works=JSON.parse(document.querySelector('#site-data').textContent).works;
            const previews=JSON.parse(document.querySelector('#art-previews').textContent);
            const order=works.filter(w=>w.status!=='archive').concat(works.filter(w=>w.status==='archive'));
            const index=order.findIndex(w=>w.slug===new URL(location.href).searchParams.get('art'));
            return [-1,1].map(dir=>{
              const w=order[(index+dir+order.length)%order.length];
              return new URL(previews[w.wallImg||w.img],document.baseURI).href;
            });
          });
          assert.deepEqual(requests.filter(url=>url.includes('/media/quick-')).sort(),mobile?[...nearby].sort():[]);
          if (mobile) {
            const stage=loc('#av-stage');
            const pointer=(type,x)=>stage.dispatchEvent(type,{pointerType:'touch',pointerId:2,clientX:x,clientY:280});
            await pointer('pointerdown',280);
            await pointer('pointermove',96);
            const incoming=loc('#av-move .av-side .av-preview');
            await incoming.evaluate(img=>img.decode());
            assert.equal(await incoming.evaluate(img=>img.src),nearby[1]);
            const layer=await incoming.elementHandle();
            await pointer('pointerup',72);
            assert(await layer.evaluate(img=>img===document.querySelector('#av-move > .pic > .av-preview') &&
              img.naturalWidth>0 && !img.previousElementSibling.naturalWidth));
            await p.waitForFunction(()=>document.querySelector('#av-move > .pic > img').hasAttribute('src'));
            assert(await layer.evaluate(img=>!img.previousElementSibling.complete));
          }
        }
        await press('#av-all');
        await loc('#works-list .work').first().waitFor();
        assert.equal(new URL(p.url()).hash,'#works');
      } finally {
        release();
        await p.unrouteAll({behavior:"wait"});
      }
      await p.waitForFunction(()=>document.querySelector('#works-list img')?.naturalWidth>0);
      await p.goto(new URL('?art=hraniteli-doma',base).href,{waitUntil:'domcontentloaded'});
      await loc('#av-buy').waitFor();
      await loc('#av-move img').first().evaluate(img=>img.decode());
      await loc('#av-move .av-preview').waitFor({state:'detached'});
      assert.equal(await loc('#av-move img').evaluate(img=>getComputedStyle(img).opacity),'1');
      assert.equal(await loc('#av-link').count(),0);
      const previews=await loc('#art-viewer').getAttribute('data-previews')==='on';
      if(previews){
        assert.equal(await loc('#av-media .av-film').count(),1);
        await press('#av-media .av-film');
        await p.waitForFunction(()=>{
          const video=document.querySelector('#av-move video');
          return video && video.muted && video.currentTime>0;
        });
        await loc('#av-move video').evaluate(v=>v.currentTime=v.duration-.2);
        await loc('#av-move>.pic').waitFor();
        await press('#av-media button:nth-child(2)');
        assert(await loc('#av-move>.av-fragment').isVisible());
      }else{
        assert(await loc('#av-media').isHidden());
        assert.equal(await loc('#av-media button').count(),0);
      }
      await press('#av-wall');
      assert.equal(await loc('#sc-title').textContent(),'Хранители дома');
      assert.equal(await loc('#sc-cta').textContent(),'Заказать');
      await press('#sc-close');
      await loc('#scale').waitFor({state:'hidden'});
      await p.goto(new URL('?art=tsvetochnaya-kolybel',base).href,{waitUntil:'domcontentloaded'});
      await loc('#av-buy').waitFor();
      await p.evaluate(()=>document.fonts.ready);
      const result=await p.evaluate(previews=>{
        const q=s=>document.querySelector(s), rect=s=>q(s).getBoundingClientRect();
        const works=JSON.parse(q('#site-data').textContent).works;
        const currency=document.documentElement.dataset.currency;
        const controls=()=>['#av-fav','#av-share','#av-close'].map(s=>[rect(s).x,rect(s).y]);
        const rows=[];
        const placement=()=>{
          const art=rect('#av-move'), rail=rect('#av-media'), next=rect('#av-next');
          if(!previews) return !rail.width && !rail.height && !q('#av-media button') &&
            Math.abs(art.x+art.width/2-innerWidth/2)<1;
          const icons=Array.from(document.querySelectorAll('#av-media button'),b=>b.getBoundingClientRect());
          if(!q('#art-viewer').classList.contains('desktop')) return rail.top>=art.bottom &&
            icons.every(r=>r.width===46 && r.top===icons[0].top);
          return rail.left>art.right && rail.right<next.left && rail.top>=0 &&
            rail.bottom<rect('#av-buy').top && Math.abs(rail.top+rail.height/2-art.top-art.height/2)<1 &&
            icons.every((r,i)=>r.width>46 && Math.abs(r.width-r.height)<1 &&
              r.left===icons[0].left && (!i || r.top>icons[i-1].bottom));
        };
        for(const work of [...works.filter(w=>w.status!=='archive'),...works.filter(w=>w.status==='archive')]){
          const link=new URL(q('#av-buy').href);
          const size=work.shape==='round'?'Ø '+work.w+' см':work.w+' × '+work.h+' см';
          const rub=Math.round(Number(work.price)*100/3.6565/500)*500;
          const estimate=rub.toLocaleString('ru-RU')+' ₽';
          const cost=currency==='RUB'?estimate:currency==='USD'?Math.round(Number(work.price)/3.0367)+' USD':work.price+' BYN';
          const text=link.searchParams.get('text');
          const row={slug:work.slug,title:q('#av-title').textContent===work.title,
            size:q('#av-size').textContent===size,price:q('#av-price').textContent===cost,
            priceFits:rect('#av-price').right<rect(q('#art-viewer').classList.contains('desktop')?'#av-wall':'#av-fav').left &&
              q('#av-price').scrollWidth<=q('#av-price').clientWidth+1,
            buy:q('#av-buy').textContent===(work.status==='archive'?'Заказать':'Купить'),
            message:link.hostname==='t.me' && [work.title,size,cost].every(part=>text.includes(part)),
            whole:!previews || q('#av-media button').getAttribute('aria-pressed')==='true',
            gallery:placement(),
            inside:rect('#av-buy').right<=innerWidth && rect('#av-buy').bottom<=innerHeight &&
              rect('#av-wall').right<=rect('#av-room').left && rect('#av-room').right<=rect('#av-buy').left,
            controls:controls()};
          rows.push(row);
          if(q('#art-viewer').classList.contains('desktop')){
            const t=q('#av-title');
            row.singleLine=t.scrollWidth<=t.clientWidth+1 && t.clientHeight<=parseFloat(getComputedStyle(t).lineHeight)+1;
            row.footer=['#av-title','#av-size','#av-price','#av-wall','#av-room','#av-buy'].map(s=>[rect(s).x,rect(s).y]);
          }
          if(previews){
            q('#av-media button:nth-child(3)').click();
            row.detail=!!q('#av-move>.av-fragment');
            row.detailGallery=placement();
            row.detailControls=controls();
          }
          q('#av-next').click();
        }
        return rows;
      },previews);
      for(const {controls,detailControls,footer,slug,...flags} of result){
        for(const [key,value] of Object.entries(flags))assert(value,slug+' '+key+' '+width);
        assert.deepEqual(controls,result[0].controls);
        if(previews) assert.deepEqual(detailControls,controls);
        assert.deepEqual(footer,result[0].footer);
        if(!mobile){
          assert(controls[0][0]<controls[1][0] && controls[1][0]<width/2 && controls[2][0]>width/2);
        } else assert(controls[0][0]<controls[1][0] && controls[1][0]<controls[2][0]);
      }
      assert.deepEqual(errors,[]);
      console.log(width,result.length,'artworks, purchase links and layout passed, previews',previews);
      await p.close();
    }
  } finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
