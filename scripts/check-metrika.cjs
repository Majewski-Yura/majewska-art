// Simulate the production origin entirely offline. No requests reach Yandex or Telegram.
const {chromium,webkit}=require('playwright');
const assert=require('node:assert/strict');
const path=require('node:path');
const fs=require('node:fs');
const root=path.resolve(__dirname,'..');
const host='https://majewska-art.by';
const ios=process.env.WEBKIT==='1';
const counter=115357610;
const key='majewska-analytics-v2';
const html=fs.readFileSync(process.env.TEST_HTML || path.join(root,'index.html'),'utf8');
const wall=path.join(root,'interiors/bed-wall.jpg');
const actions={art_view:'Просмотр',art_try:'Примерка',art_buy:'Купить',art_order:'Заказать'};

(async()=>{
  const browser=ios ? await webkit.launch({executablePath:webkit.executablePath()}) :
    await chromium.launch({executablePath:process.env.CHROME_PATH||undefined,
      args:['--use-fake-device-for-media-stream','--use-fake-ui-for-media-stream']});
  try {
    const errors=[], tags=[];
    let blockTag=false;
    const ctx=await browser.newContext({viewport:{width:390,height:844},isMobile:true,
      hasTouch:true,reducedMotion:'reduce',serviceWorkers:'block'});
    await ctx.route(/^https?:/,route=>{
      const url=new URL(route.request().url());
      if (url.hostname==='mc.yandex.ru') {
        tags.push(url.href);
        if (blockTag) return route.abort();
        // Keep the standard async queue for inspection, regardless of load timing.
        return route.fulfill({contentType:'application/javascript',body:'window.tagReady=true;'});
      }
      if (url.origin!==host) return route.abort();
      if (url.pathname==='/') return route.fulfill({contentType:'text/html; charset=utf-8',body:html});
      const file=path.join(root,url.pathname);
      if (/^\/(media|interiors)\/[\w.-]+$/.test(url.pathname)&&fs.existsSync(file))
        return route.fulfill({path:file});
      return route.abort();
    });
    const p=await ctx.newPage();
    p.on('pageerror',e=>errors.push(e.message));
    p.setDefaultTimeout(9000);
    const go=async suffix=>{
      await p.goto(host+'/'+suffix,{waitUntil:'domcontentloaded'});
      await p.locator('#site-preloader').waitFor({state:'detached'});
      await p.evaluate(()=>document.addEventListener('click', e=>{
        if(e.target.closest('a[data-order-index]'))e.preventDefault();
      }));
    };
    const openSettings=async()=>{
      await p.goto(host+'/#stats-settings',{waitUntil:'domcontentloaded'});
      await p.locator('#stats-notice').waitFor({state:'visible'});
      assert.equal(new URL(p.url()).hash,'');
    };
    const click=s=>p.locator(s).first().click();
    const decode=s=>p.locator(s).first().evaluate(el=>el.decode());
    const calls=()=>p.evaluate(()=>Array.from(window.ym?.a||[],args=>Array.from(args)));
    const goals=async()=> (await calls()).filter(a=>a[1]==='reachGoal');
    const count=async n=>p.waitForFunction(n=>window.ym?.a?.filter(a=>a[1]==='reachGoal').length>=n,n);
    const last=async(n,name,source,slug)=>{
      await count(n);
      const a=await goals();
      assert.equal(a.length,n,JSON.stringify(a));
      assert.equal(a.at(-1)[2],name);
      const item=a.at(-1)[3];
      assert.equal(item['Раздел'],source);
      if(slug) assert.equal(item['Код картины'],slug);
      return item['Код картины'];
    };
    const current=()=>new URL(p.url()).searchParams.get('art');
    const capture=async name=>{
      if(process.env.CAPTURES) await p.screenshot({path:path.join(process.env.CAPTURES,name+'.jpg')});
    };
    const slug='tsvetochnaya-kolybel';
    await go('?art='+slug);
    await decode('#av-move img');
    for(const [width,height] of [[320,568],[844,390],[1366,768],[390,844]]){
      await p.setViewportSize({width,height});
      await p.waitForTimeout(120);
      await capture('consent-view-'+width);
      for(const id of ['#stats-no','#stats-yes','#av-buy','#av-room','#av-close','#av-stage']){
        const r=await p.locator(id).boundingBox();
        assert(r&&r.width>30&&r.height>28&&r.x>=-1&&r.x+r.width<=width+1&&r.y>=-1&&r.y+r.height<=height+1,
          JSON.stringify({width,id,r}));
      }
    }
    assert.equal(tags.length,0);
    await click('#stats-no');
    await click('#av-next');
    assert.deepEqual(await calls(),[]);
    await go('');
    assert(await p.locator('#stats-notice').isHidden());
    assert.equal(await p.locator('footer #stats-settings').count(),0);
    assert(await p.locator('footer.site a[href="/?info=privacy"]').isVisible());
    assert.match(await p.locator('footer.site #ig-note').textContent(),/Instagram.*Meta.*России/);
    assert.equal(await p.locator('#contact a[data-href="instagram"]').getAttribute('aria-describedby'),'ig-note');
    assert.equal(tags.length,0);
    await openSettings();
    await click('#stats-yes');
    await p.waitForFunction(()=>window.tagReady);
    assert.deepEqual(tags,['https://mc.yandex.ru/metrika/tag.js?id='+counter]);
    assert.equal((await calls()).length,1);
    assert.equal((await calls())[0][1],'init');
    assert.equal((await calls())[0][2].webvisor,false);
    await click('.work .art-title-link');
    await last(1,'art_view','Крупный просмотр',slug);
    await click('#av-buy');
    await last(2,'art_buy','Крупный просмотр',slug);
    await click('#av-next');
    const next=await last(3,'art_view','Крупный просмотр',current());
    assert.notEqual(next,slug);
    await click('#av-room');
    await last(4,'art_try','В интерьере',next);
    await p.locator('#sc-tones-row button').last().evaluate(el=>el.click());
    await decode('#room .photo');
    await click('#sc-cta');
    await last(5,'art_buy','В интерьере',next);
    await click('#room .sw-next');
    await last(6,'art_try','В интерьере',current());
    await click('#scale [data-mode=wall]');
    await p.locator('.upload input').setInputFiles({name:'broken.jpg',mimeType:'image/jpeg',buffer:Buffer.from('invalid')});
    await p.locator('#wall-upload-error:not(:empty)').waitFor({state:'attached'});
    if(!ios){
      await p.evaluate(()=>{
        const devices=navigator.mediaDevices;
        const get=devices.getUserMedia.bind(devices);
        devices.getUserMedia=()=>{
          devices.getUserMedia=get;
          return Promise.reject(new DOMException('Denied','NotAllowedError'));
        };
      });
      await click('.cam-open:visible');
      await p.locator('#cam-retry').waitFor();
      await click('#cam-close');
    }
    assert.equal((await goals()).length,6);
    await p.locator('.upload input').setInputFiles(wall);
    await decode('#room .wallimg');
    await last(7,'art_try','Фото стены',current());
    await click('#sc-cta');
    await last(8,'art_buy','На своей стене',current());
    if(!ios){
      await click('#sc-camera');
      await p.locator('#cam-shoot:enabled').waitFor();
      await last(9,'art_try','Камера',current());
      await click('#cam-next');
      const other=await last(10,'art_try','Камера');
      await click('#cam-shoot');
      await p.waitForFunction(slug=>new URL(location).searchParams.get('art')===slug,other);
      await decode('#room .wallimg');
      assert.equal((await goals()).length,10,'snapshot was counted twice');
    }
    const sent=await calls();
    assert(!JSON.stringify(sent).match(/blob:|data:image|bed-wall|t\.me|https?:\/\//));
    assert.equal(sent.length,1+(await goals()).length*2);
    for(let i=1;i<sent.length;i+=2){
      const [id,type,action,item]=sent[i+1];
      assert.equal(id,counter);
      assert.equal(type,'reachGoal');
      const payload={Картины:{[actions[action]]:{[item.Картина]:{[item.Раздел]:{[item['Код картины']]:1}}}}};
      assert.deepEqual(sent[i],[counter,'params',payload]);
    }
    await go('');
    await p.evaluate(()=>{
      for(const a of document.querySelectorAll('figure a[data-order-index]'))a.click();
    });
    const works=await p.evaluate(()=>JSON.parse(document.querySelector('#site-data').textContent).works);
    const all=await goals();
    assert.equal(all.length,works.length);
    assert.equal(new Set(all.map(a=>a[3].Картина)).size,works.length);
    for(const w of works){
      const e=all.find(a=>a[3]['Код картины']===w.slug);
      assert.equal(e[2],w.status==='archive'?'art_order':'art_buy');
      assert.equal(e[3].Раздел,w.status==='archive'?'Архив':'Каталог');
    }
    await openSettings();
    await click('#stats-no');
    assert.equal((await calls()).at(-1)[1],'destruct');
    await p.locator('figure a[data-order-index]').first().evaluate(el=>el.click());
    assert.equal((await goals()).length,works.length);
    await p.evaluate(key=>localStorage.removeItem(key),key);
    await go('?art=schastlivyy-polet');
    await click('#stats-yes');
    await last(1,'art_view','Крупный просмотр','schastlivyy-polet');
    await click('#av-buy');
    await last(2,'art_order','Крупный просмотр','schastlivyy-polet');
    await click('#av-room');
    await last(3,'art_try','В интерьере','schastlivyy-polet');
    await click('#sc-cta');
    await last(4,'art_order','В интерьере','schastlivyy-polet');
    const loads=tags.length;
    await go('#edit');
    assert.equal(tags.length,loads);
    assert.deepEqual(await calls(),[]);
    await p.evaluate(()=>localStorage.clear());
    await go('');
    tags.length=0;
    // A first visit and an old opt-in must not start the new consent period.
    assert.equal(await p.locator('#stats-notice a').getAttribute('href'),'/?info=privacy#analytics');
    assert.equal(await p.locator('#stats-notice a').getAttribute('target'),'_blank');
    await p.evaluate(()=>localStorage.setItem('majewska-analytics-v1','yes'));
    await go('');
    assert(await p.locator('#stats-notice').isVisible());
    assert.equal(tags.length,0);
    await p.evaluate(()=>localStorage.setItem('majewska-analytics-v1','no'));
    await go('');
    assert(await p.locator('#stats-notice').isHidden());
    const choice=()=>p.evaluate(key=>JSON.parse(localStorage.getItem(key)),key);
    const refusal=await choice();
    assert.equal(refusal.choice,'no');
    assert(Number.isSafeInteger(refusal.time)&&refusal.version);
    for(const raw of ['yes','{',JSON.stringify({...refusal,choice:'yes',version:'unknown'}),
      JSON.stringify({...refusal,choice:'yes',time:Date.now()-180*86400000}),
      JSON.stringify({...refusal,choice:'yes',time:Date.now()+86400000})]){
      await p.evaluate(([key,value])=>localStorage.setItem(key,value),[key,raw]);
      await go('');
      assert(await p.locator('#stats-notice').isVisible());
      assert.equal(tags.length,0);
    }
    await click('#stats-no');
    await go('#stats-settings');
    await p.locator('#stats-notice').waitFor({state:'visible'});
    await click('#stats-yes');
    await p.waitForFunction(()=>window.tagReady);
    assert.equal((await choice()).choice,'yes');
    await p.evaluate(()=>{
      localStorage.setItem('majewska-test-unrelated','keep');
      localStorage.setItem('_ym_uid','12345');
      document.cookie='_ym_uid=12345; Max-Age=3600; Path=/; Secure';
    });
    const otherTab=await ctx.newPage();
    await otherTab.goto(host+'/#stats-settings',{waitUntil:'domcontentloaded'});
    await otherTab.locator('#stats-no').click();
    await p.waitForFunction(()=>window.ym?.a?.[window.ym.a.length-1]?.[1]==='destruct');
    await otherTab.close();
    assert.equal((await choice()).choice,'no');
    assert(await p.evaluate(()=>localStorage.getItem('majewska-test-unrelated')==='keep'&&
      !localStorage.getItem('_ym_uid')&&!document.cookie.includes('_ym_uid=')));

    await openSettings();
    await click('#stats-yes');
    blockTag=true;
    await go('?art='+slug);
    await click('#av-next');
    await click('#av-room');
    await decode('#room .art img');
    assert.deepEqual(errors,[]);
    console.log(ios?'WebKit':'Chromium',works.length,'works, all order links, viewer, room, photo,',
      ios?'':'camera,','consent, opt-out, editor and blocked script OK');
  } finally { await browser.close(); }
})().catch(e=>{console.error(e);process.exitCode=1;});
