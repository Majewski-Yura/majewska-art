// Run against the local site. Click each tone once and visit every room and painting.
const {chromium,webkit}=require('playwright');
const assert=require('node:assert/strict');
const url=process.argv[2] || 'http://localhost:8000/';
const ios=process.env.WEBKIT==='1';

(async()=>{
  const browser=ios ? await webkit.launch({executablePath:webkit.executablePath()}) :
    await chromium.launch({executablePath:process.env.CHROME_PATH || undefined});
  try {
    const p=await browser.newPage({viewport:{width:ios?390:1366,height:844},isMobile:ios,hasTouch:ios,reducedMotion:'reduce'});
    const errors=[];
    p.on('pageerror',e=>errors.push(e.message));
    p.setDefaultTimeout(12000);
    await p.goto(new URL('?art=tsvetochnaya-kolybel',url).href,{waitUntil:'domcontentloaded'});
    await p.locator('#av-room').click();
    await p.locator('#room .photo').waitFor();
    const result=await p.evaluate(async()=>{
      const q=s=>document.querySelector(s);
      const catalogue=JSON.parse(q('#site-data').textContent).works;
      const works=catalogue.slice().sort((a,b)=>(a.status==='archive')-(b.status==='archive'));
      // A direct link to the first available work must wrap to the last archive
      // work and back, just like the enlarged view.
      q('#room .sw-prev').click();
      if(q('#sc-title').textContent!==works.at(-1).title) throw new Error('Previous work did not wrap');
      q('#room .sw-next').click();
      const names=['Светлый беж','Шалфей','Терракота','Графит','Голубой','Пудровый'];
      const rooms=['Диван','Кресло','Спальня','Камин','Консоль','Обеденный стол'];
      const images=new Set();
      let checks=0;
      for(const tone of names) {
        q('#sc-tones-row [aria-label="'+tone+'"]').click();
        for(const room of rooms) {
          Array.from(q('#sc-ints-row').children).find(b=>b.textContent===room).click();
          const src=q('#room .photo').src;
          await q('#room .photo').decode();
          images.add(src);
          for(const w of works) {
            const art=q('#room .art'), photo=q('#room .photo');
            const x=parseFloat(art.style.left), y=parseFloat(art.style.top);
            const width=parseFloat(art.style.width),height=parseFloat(art.style.height);
            const btns=Array.from(q('#sc-tones-row').children);
            // WebKit throttles replaceState during this 900-click stress test.
            // Check the address for one full cycle and the order link on every step.
            if(q('#sc-title').textContent!==w.title || catalogue[q('#sc-cta').dataset.orderIndex]!==w ||
               (checks<works.length && new URL(location).searchParams.get('art')!==w.slug) ||
               btns.map(b=>b.title).join()!==names.join() ||
               btns.filter(b=>b.getAttribute('aria-pressed')==='true').map(b=>b.title).join()!==tone ||
               q('#sc-ints-row [aria-pressed=true]').textContent!==room || photo.src!==src ||
               !(x>0 && y>4 && x+width<100 && y+height<100) ||
               Math.abs(width*1264/(height*848)-w.w/w.h)>.001)
              throw new Error([w.title,room,tone,x,y,width,height].join(' '));
            checks++;
            q('#room .sw-next').click();
          }
        }
      }
      return {checks,images:images.size,total:works.length*rooms.length*names.length};
    });
    assert.equal(result.checks,result.total);
    assert.equal(result.images,36);
    await p.locator('#sc-close').click();
    await p.locator('.work .ph').first().click();
    await p.locator('#av-room').click();
    assert.equal(await p.locator('#sc-tones-row [aria-pressed=true]').getAttribute('aria-label'),'Пудровый');
    assert.deepEqual(errors,[]);
    console.log(ios?'WebKit':'Chromium',result.checks,'combinations passed,',result.images,'photos loaded, colour retained after reopening');
  } finally {await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
