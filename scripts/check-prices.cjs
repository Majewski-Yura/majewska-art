// End-to-end price checks using a controlled NBRB response. No orders are sent.
const {chromium,webkit}=require('playwright');
const assert=require('node:assert/strict');
const base=process.argv[2]||'http://localhost:8000/';
(async()=>{
  const browser=process.env.WEBKIT?await webkit.launch({executablePath:webkit.executablePath()}):await chromium.launch({executablePath:process.env.CHROME_PATH||undefined});
  try{
    const p=await browser.newPage({viewport:{width:390,height:844},hasTouch:true,isMobile:true,reducedMotion:'reduce'});
    p.setDefaultTimeout(8000);
    const errors=[],requests=[];
    p.on('pageerror',e=>errors.push(e.message));
    await p.addInitScript(()=>{
      Date.now=()=>Date.parse(sessionStorage.testClock||'2026-12-28T20:59:59Z');
    });
    let release;
    const delayed=new Promise(resolve=>{release=resolve});
    await p.route('https://api.nbrb.by/**',async route=>{
      const api=new URL(route.request().url());
      const date=api.searchParams.get('ondate');
      assert.equal(api.pathname,'/exrates/rates/'+currency);
      requests.push(date);
      if(date==='2027-01-05')return route.abort();
      await delayed;
      await route.fulfill({json:{Cur_Abbreviation:currency,Cur_Scale:ru?100:1,Cur_OfficialRate:4,Date:date+'T00:00:00'}});
    });
    const loc=s=>p.locator(s).first();
    async function open(time){
      if(time)await p.evaluate(value=>sessionStorage.testClock=value,time);
      await p.goto(new URL('?art=tsvetochnaya-kolybel',base).href,{waitUntil:'domcontentloaded'});
      await loc('#av-buy').waitFor();
    }
    async function check(price){
      const shown=await loc('#av-price').textContent();
      assert.equal(shown,price);
      const message=new URL(await loc('#av-buy').getAttribute('href')).searchParams.get('text');
      assert(message.includes(price));
    }
    await open();
    const currency=await loc('html').getAttribute('data-currency')||'BYN';
    const ru=currency==='RUB', foreign=currency!=='BYN';
    const localPrice=(byn,rub,rate=4)=>ru?rub+' ₽':foreign?Math.round(Number(byn)/rate)+' USD':byn+' BYN';
    await check(localPrice(900,'24 500',3.0367));
    assert.equal(requests.length,0);
    await open('2026-12-28T21:00:00Z'); // Midnight in Minsk, Tuesday.
    await check(localPrice(900,'24 500',3.0367));
    await loc('#av-room').tap();
    await loc('#sc-spec').waitFor();
    release();
    await p.waitForFunction(value=>document.querySelector('#sc-spec').textContent.includes(value),localPrice(900,'22 500'));
    assert.equal(await p.locator('#rate-note, [data-byn][title]').count(),0);
    assert.doesNotMatch(await loc('#details').textContent(),/цены в российских рублях|по курсу Нацбанка/i);
    // A direct artwork link builds the covered catalogue after the viewer.
    await loc('#works-list .work').waitFor({state:'attached'});
    const rows=await p.evaluate(()=>{
      const prices=Array.from(document.querySelectorAll('[data-art-index]'),card=>{
        const cost=card.querySelector('.price');
        const msg=new URL(card.querySelector('a[data-order-index]').href).searchParams.get('text');
        return [cost.dataset.byn||cost.textContent.split(' ')[0],cost.textContent,msg];
      });
      return prices;
    });
    assert.equal(rows.length,25);
    for(const [byn,value,message] of rows){
      const rub=Math.round(Number(byn)*25/500)*500;
      assert.equal(value,localPrice(byn,rub.toLocaleString('ru-RU')));
      assert(message.includes(value));
    }
    await open('2027-01-04T20:59:59Z');
    await check(localPrice(900,'22 500'));
    assert.deepEqual(requests,foreign?['2026-12-29']:[]);
    await open('2027-01-04T21:00:00Z');
    await check(localPrice(900,'22 500'));
    assert.deepEqual(requests,foreign?['2026-12-29','2027-01-05']:[]);
    if(foreign)assert.equal(await p.evaluate(code=>JSON.parse(localStorage.getItem('majewska-'+code+'-week')).date,currency.toLowerCase()),'2026-12-29');
    await loc('#works-list .work').waitFor({state:'attached'});
    for(const selector of ['#details-cols','#faq','#legal','#about-body']){
      const copy=(await loc(selector).textContent()).replace(/\s+/g,' ');
      assert.match(copy,ru?/по России/i:/по Беларуси/i);
      assert.doesNotMatch(copy,ru?/Беларус|Могил|ЕРИП|BYN|Европочт/:/росси|₽/i);
    }
    assert.deepEqual(errors,[]);
    console.log(currency,'Weekly Minsk rate, delayed update, 25 prices and links, cache, offline fallback and delivery passed.');
  }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
