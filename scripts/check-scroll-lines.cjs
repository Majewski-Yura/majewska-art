// Run against a local site. A single wheel step should move both lines
// gradually in opposite directions, then settle at the original scroll target.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const url = process.argv[2] || 'http://localhost:8000/';

(async () => {
  const browser = await chromium.launch({executablePath:process.env.CHROME_PATH || undefined});
  try {
    for (const width of [390, 1366]) {
      const page = await browser.newPage({
        viewport:{width, height:844}, isMobile:width===390, reducedMotion:'no-preference'
      });
      await page.goto(url,{waitUntil:'domcontentloaded'});
      await page.waitForSelector('#site-preloader',{state:'detached'});
      await page.evaluate(()=>document.fonts.ready);
      const box = page.locator('.bigline');
      await box.evaluate(el=>scrollBy(0,el.getBoundingClientRect().top-innerHeight/2));
      const settled = () => page.waitForFunction(()=>{
        const r = document.querySelector('.bigline').getBoundingClientRect();
        const target = (innerHeight-r.top)/(innerHeight+r.height)*30-20;
        return [...document.querySelectorAll('[data-drift]')].every(line=>{
          const bounds = line.getBoundingClientRect();
          return Math.abs(bounds.left-line.dataset.drift*target*bounds.width/100)<.2;
        });
      },null,{timeout:5000});
      await settled();
      for (const distance of [120,-120]) {
        const samples = await box.evaluate(async (el,dy)=>{
          const read = () => [...el.children].map(line=>line.getBoundingClientRect().left);
          const frames = [read()];
          scrollBy({top:dy,behavior:'instant'});
          for (let i=0;i<20;i++) {
            await new Promise(requestAnimationFrame);
            frames.push(read());
          }
          return frames;
        },distance);
        for (const line of [0,1]) {
          const x = samples.map(pair=>pair[line]);
          const steps = x.slice(1).map((n,i)=>n-x[i]);
          const delta = x.at(-1)-x[0];
          assert(delta*distance*(line ? 1 : -1)>0,'wrong direction');
          assert(steps.every(step=>step/delta>=-.001 && step/delta<.5),'jump or reversal');
        }
        await settled();
      }
      await page.close();
    }
    console.log('Mobile and desktop lines move smoothly in both directions and settle in place.');
  } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
