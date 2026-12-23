// Run against the local PHP site. Both system sharing and clipboard writes are mocked.
const { chromium, webkit } = require('playwright');
const assert = require('node:assert/strict');
const base = process.argv[2] || 'http://localhost:8000/';
const key = 'majewska-favorites-v1';
const first = 'tsvetochnaya-kolybel', second = 'garmoniya', third = 'shtorm';
const url = slugs => 'https://majewska-art.by/?collection=' + slugs.join(',');

(async()=>{
  const browser = process.env.WEBKIT === '1' ? await webkit.launch({executablePath:webkit.executablePath()}) :
    await chromium.launch({executablePath:process.env.CHROME_PATH || undefined});
  const errors=[];
  async function visit(query, favorites, mobile) {
    const p = await browser.newPage({viewport:mobile ? {width:320,height:568} : {width:1280,height:800},
      isMobile:mobile, hasTouch:mobile, reducedMotion:'reduce'});
    p.setDefaultTimeout(9000);
    p.on('pageerror',e=>errors.push(e.message));
    await p.addInitScript(({key,favorites,mobile})=>{
      localStorage.setItem(key,JSON.stringify(favorites));
      if (mobile) localStorage.setItem('majewska-theme','dark');
      Object.defineProperties(navigator,{
        canShare:{value:()=>true},
        share:{value:mobile ? async data=>{window.shared=data;} : undefined},
        clipboard:{value:{writeText:async text=>{window.copied=text;}}}
      });
    },{key,favorites,mobile});
    await p.goto(base+query,{waitUntil:'domcontentloaded'});
    await p.locator('#site-preloader').waitFor({state:'detached'});
    return p;
  }
  const items = p=>p.locator('#fav-list .favorite-button').evaluateAll(nodes=>nodes.map(n=>n.dataset.favorite));
  const stored = p=>p.evaluate(key=>JSON.parse(localStorage.getItem(key)),key);
  try {
    const sender = await visit('?utm_source=example#works',[first,second,third],true);
    await sender.tap('#fav-open');
    await sender.tap('#fav-share');
    assert.equal((await sender.evaluate(()=>window.shared)).url,url([first,second,third]));
    await sender.tap('#fav-list input[value="0"]');
    await sender.tap('#fav-list input[value="12"]');
    await sender.tap('#fav-share');
    const data = await sender.evaluate(()=>window.shared);
    assert.deepEqual(Object.keys(data).sort(),['title','url']);
    assert.equal(data.url,url([first,third]));
    const query = new URL(data.url).search;
    const recipient = await visit(query+'&utm_source=example',[second],false);
    assert.deepEqual(await items(recipient),[first,third]);
    assert.deepEqual(await stored(recipient),[second]);
    assert.equal(await recipient.textContent('#fav-count'),'1');
    await recipient.click('#fav-share');
    assert(await recipient.locator('#share-options a').isHidden());
    assert.equal(await recipient.locator('#share-picks .fav-thumb').count(),2);
    await recipient.click('#share-copy');
    assert.equal(await recipient.evaluate(()=>window.copied),data.url);
    await recipient.click('#share-options .share-close');
    await recipient.locator('.fav-view').first().click();
    await recipient.waitForURL(u=>u.searchParams.get('art')===first && !u.searchParams.has('collection'));
    await recipient.click('#av-next');
    assert.equal(await recipient.textContent('#av-title'),'Шторм');
    await recipient.click('#av-share');
    assert(await recipient.locator('#share-options a').isVisible());
    await recipient.click('#share-copy');
    assert.equal(await recipient.evaluate(()=>window.copied),'https://majewska-art.by/?art='+third);
    await recipient.click('#share-options .share-close');
    await recipient.click('#av-room');
    assert.equal(await recipient.locator('#compare-strip button').count(),2);
    await recipient.click('#room .sw-next');
    assert.equal(await recipient.textContent('#sc-title'),'Цветочная колыбель');
    await recipient.click('#sc-close');
    await recipient.waitForURL(u=>u.searchParams.has('collection'));
    await recipient.locator('#fav-list .favorite-button').first().click();
    assert.deepEqual(await stored(recipient),[second,first]);
    assert.deepEqual(await items(recipient),[first,third]);
    await recipient.click('#favorites .share-close');
    await recipient.waitForURL(base+'?utm_source=example');
    await recipient.click('#fav-open');
    assert.deepEqual(await items(recipient),[second,first]);
    assert.deepEqual(await stored(sender),[first,second,third]);

    const other = await visit('?collection=lebedi,removed,lebedi,garmoniya',[],true);
    assert.deepEqual(await items(other),['lebedi',second]);
    await other.tap('#fav-room');
    await other.waitForSelector('#scale[open]');
    await other.goBack();
    await other.waitForSelector('#scale[open]',{state:'hidden'});
    assert.deepEqual(await items(other),['lebedi',second]);
    await other.tap('#favorites .share-close');
    await other.waitForURL(base);
    await other.tap('#fav-open');
    assert(await other.locator('#fav-empty').isVisible());
    assert(await other.locator('#fav-share').isHidden());
    await other.goto(base+'?collection=missing',{waitUntil:'domcontentloaded'});
    await other.waitForSelector('#fav-open');
    assert(await other.locator('#favorites').isHidden());
    const keyName='kartiny-s-ptitsami';
    const galleries=await sender.locator('#site-data').evaluate(el=>JSON.parse(el.textContent).galleries);
    const gallery=galleries[keyName], entry='?gallery='+keyName;
    const themed=await visit(entry+'&utm_source=example',[first],true);
    assert.equal(await themed.textContent('#fav-title'),gallery.title);
    assert.deepEqual(await items(themed),gallery.slugs);
    assert.deepEqual(await stored(themed),[first]);
    assert.deepEqual(await themed.locator('#fav-list a').evaluateAll(nodes=>nodes.map(n=>n.search)),
      gallery.slugs.map(slug=>'?art='+slug));
    await themed.tap('#fav-share');
    assert.equal((await themed.evaluate(()=>window.shared)).url,'https://majewska-art.by/'+entry);
    await themed.locator('#fav-list input').first().tap();
    await themed.tap('#fav-share');
    assert.equal((await themed.evaluate(()=>window.shared)).url,url(gallery.slugs.slice(0,1)));
    await themed.locator('#fav-list .fav-view').first().tap();
    await themed.waitForURL(u=>u.searchParams.get('art')===gallery.slugs[0] && !u.searchParams.has('gallery'));
    const pin=themed.locator('#av-move .pic img').first();
    assert.equal(await pin.getAttribute('data-pin-url'),'https://majewska-art.by/?art='+gallery.slugs[0]);
    assert.match(await pin.getAttribute('data-pin-media'),/^https:\/\/majewska-art\.by\/media\/share-[a-f0-9]{20}\.jpg$/);
    await themed.tap('#av-share');
    assert.equal((await themed.evaluate(()=>window.shared)).url,await pin.getAttribute('data-pin-url'));
    await themed.goBack();
    await themed.waitForSelector('#art-viewer[open]',{state:'hidden'});
    assert.equal(themed.url(),base+entry+'&utm_source=example');
    assert((await themed.title()).includes(gallery.title));
    await themed.tap('#favorites .share-close');
    await themed.waitForURL(base+'?utm_source=example');
    await themed.tap('#fav-open');
    assert.deepEqual(await items(themed),[first]);
    assert.deepEqual(errors,[]);
    console.log('Selection links, local favorites, sharing, copy, comparison, back and stale links OK');
  } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
