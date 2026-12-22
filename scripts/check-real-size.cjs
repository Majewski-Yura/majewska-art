// Run with a local server. Simulate platform capabilities and XR poses, while
// exercising the actual USDZ generator, camera UI, WebGL renderer and controls.
const {chromium} = require('playwright');
const assert = require('node:assert/strict');
const path = require('node:path');
const url = new URL(process.argv[2] || 'http://localhost:8000/');
url.searchParams.set('art','zolotoy-moment-lebedya');

(async () => {
  const browser = await chromium.launch({
    executablePath:process.env.CHROME_PATH || undefined, args:['--enable-unsafe-swiftshader']
  });
  try {
    const p = await browser.newPage({
      viewport:{width:390,height:844},isMobile:true,hasTouch:true,reducedMotion:'reduce'
    });
    const errors = [];
    p.on('pageerror',e => errors.push(e.message));
    p.setDefaultTimeout(8500);
    await p.addInitScript(() => {
      Object.defineProperty(navigator,'userAgent',{get:()=>window.android ? 'Android' : window.iosUA || 'iPhone YaBrowser'});
      document.addEventListener('click',e=>{
        const link=e.target.closest('a');
        if (link && link.rel==='ar') {
          // Intercept at the native viewer boundary, without downloading a file.
          window.launchCount=(window.launchCount||0)+1;
          window.quickLook={href:link.href, name:link.download, trusted:e.isTrusted};
          e.preventDefault();
        }
        if (link && link.href.startsWith('x-safari-')) {
          window.requested=link.href;
          e.preventDefault();
        }
      });
      const original = DOMTokenList.prototype.supports;
      DOMTokenList.prototype.supports = function(name) {
        return name==='ar' ? !!window.hasAR : original.call(this,name);
      };
    });
    await p.goto(url.href,{waitUntil:'domcontentloaded'});
    const l = selector => p.locator(selector);
    const tap = selector => l(selector).tap();
    await tap('#av-wall');
    await tap('#room .cam-open');
    await l('#life-copy').waitFor();
    assert(await l('#camera-preview').isHidden());
    const requested=await p.evaluate(()=>window.requested);
    assert.equal(requested,'x-safari-https://majewska-art.by/?art=zolotoy-moment-lebedya&ar=1&quicklook=1');
    assert.match(await l('#life-instructions').textContent(),/Safari/);
    await tap('#life-back');
    await p.evaluate(()=>window.hasAR=true);
    await tap('.life-open');
    await l('#life-apple').waitFor();
    assert.equal(await p.evaluate(()=>window.quickLook),undefined);
    const model = await l('#life-apple').evaluate(async a => {
      const blob = await (await fetch(a.href)).blob();
      const raw = await blob.arrayBuffer();
      const zip = new DataView(raw);
      const start = 30+zip.getUint16(26,true)+zip.getUint16(28,true);
      const length = zip.getUint32(18,true);
      const layer = new TextDecoder().decode(raw.slice(start,start+length));
      return {start,layer,href:a.href,type:blob.type,rel:a.rel,child:a.firstElementChild.tagName};
    });
    assert.equal(model.child,'IMG');
    assert.equal(model.rel,'ar');
    assert.equal(model.type,'model/vnd.usdz+zip');
    assert.equal(model.start%64,0);
    assert(model.href.endsWith('#allowsContentScaling=0'));
    assert.match(model.layer,/metersPerUnit = 1/);
    assert.match(model.layer,/planeAnchoring:alignment = "vertical"/);
    // A facing wall maps the anchor's local (X,Y,Z) to world (X,-Z,Y).
    // Check the displayed canvas, including the orientation of the JPEG.
    function tuples(field) {
      const row = model.layer.split('\n').find(line => line.includes(field+' = ['));
      return [...row.matchAll(/\(([^)]+)\)/g)].map(m=>m[1].split(',').map(Number));
    }
    const wall = tuples('points').map(([x,y,z])=>[x,-z,y]);
    const uv = tuples('primvars:st');
    assert.equal(wall.length,8);
    assert.equal(uv.length,wall.length);
    assert.deepEqual(wall.slice(0,4),[
      [-.35,-.35,.016],[.35,-.35,.016],[.35,.35,.016],[-.35,.35,.016]
    ]);
    assert.deepEqual(wall.slice(4),wall.slice(0,4).map(([x,y])=>[x,y,0]));
    assert.deepEqual(uv.slice(0,4),[[0,0],[1,0],[1,1],[0,1]]);
    await tap('#life-back');

    // Reload so Android gets its own controls, not the previous iPhone link.
    await p.goto(url.href,{waitUntil:'domcontentloaded'});
    await p.evaluate(() => {
      window.android=true;
      const identity = new Float32Array([1,0,0,0, 0,1,0,0, 0,0,1,0, 0,0,0,1]);
      window.wall = false;
      window.eyeZ = 0;
      const mockFrame = {
        getViewerPose:()=>({
          transform:{position:{x:0,y:0,z:window.eyeZ}},
          views:[{projectionMatrix:identity,transform:{inverse:{matrix:identity}}}]
        }),
        getHitTestResults:()=>[{getPose:()=>{
          const m = identity.slice();
          if (window.wall) {m[5]=0;m[6]=1;m[9]=-1;m[10]=0;}
          m[14]=-2;
          return {transform:{matrix:m}};
        }}]
      };
      class Session extends EventTarget {
        domOverlayState = {type:'screen'};
        updateRenderState() {}
        async requestReferenceSpace() {return {};}
        async requestHitTestSource() {return {cancel:()=>window.cancelled=true};}
        requestAnimationFrame(fn) {return requestAnimationFrame(t=>fn(t,mockFrame));}
        async end() {this.dispatchEvent(new Event('end'));}
      }
      Object.defineProperty(navigator,'xr',{value:{
        isSessionSupported:async ()=>true, requestSession:async ()=>new Session()
      }});
      window.XRWebGLLayer = class {
        framebuffer = null;
        getViewport() {return {x:0,y:0,width:300,height:150};}
      };
      const gl = WebGLRenderingContext.prototype;
      gl.makeXRCompatible = async ()=>{};
      const uniform = gl.uniformMatrix4fv;
      gl.uniformMatrix4fv = function(loc,transpose,m) {
        if (m[14]<-1.9) window.model = Array.from(m);
        return uniform.call(this,loc,transpose,m);
      };
    });
    await tap('#av-wall');
    await tap('.life-open');
    await tap('#life-xr');
    await l('#xr-lock').waitFor();
    assert(await l('#xr-lock').isDisabled(),'floor is rejected');
    await p.evaluate(()=>window.wall=true);
    await p.waitForFunction(()=>window.model && !document.querySelector('#xr-lock').disabled);
    const m = await p.evaluate(()=>window.model);
    assert(Math.abs(m[0]-.7)<1e-6 && Math.abs(m[5]-.7)<1e-6);
    assert.match(await l('#xr-hint').textContent(),/2,0 м/);
    await l('#xr-lock').evaluate(b=>b.click());
    await p.evaluate(()=>{window.wall=false;window.eyeZ=.5;});
    await p.waitForFunction(()=>document.querySelector('#xr-hint').textContent.includes('2,5 м'));
    await l('#xr-close').evaluate(b=>b.click());
    assert(await p.evaluate(()=>window.cancelled));
    await tap('#life-back');

    await l('.upload input').setInputFiles(path.join(__dirname,'../interiors/bed-wall.jpg'));
    await l('#sc-light').waitFor();
    assert(await l('#sc-persp').isHidden());
    const position = await l('#room .art').evaluate(a=>a.style.transform);
    await tap('#sc-light');
    assert(await l('#room .lamp').isVisible());
    assert.equal(await l('#sc-shadow,#sc-sd').count(),0);
    const shadow=await l('#room .art').evaluate(el=>getComputedStyle(el).boxShadow);
    const [dx,dy,blur]=shadow.match(/-?[\d.]+px/g).map(parseFloat);
    assert(Math.hypot(dx,dy)<=1.1 && blur<=3.1, shadow);
    assert.equal(await l('#room .art').evaluate(a=>a.style.transform),position);
    await tap('#sc-light');
    assert(await l('#room .lamp').isHidden());
    assert.equal(await l('#sc-shadow,#sc-sd').count(),0);
    await p.evaluate(()=>{window.android=false;});
    url.searchParams.set('ar','1');
    await p.goto(url.href,{waitUntil:'domcontentloaded'});
    await l('#life-copy').waitFor();
    assert.match(await l('#life-title').textContent(),/Золотой момент лебедя/);
    assert.equal(await p.evaluate(()=>window.requested),undefined);
    await tap('#life-back');
    assert(await l('#art-viewer').isVisible());
    assert.equal(new URL(p.url()).searchParams.get('art'),'zolotoy-moment-lebedya');
    await p.evaluate(()=>{window.iosUA='iPhone Version/18.0 Mobile Safari/605.1';window.hasAR=true;});
    await tap('#av-wall');
    async function checkAppleTap(selector,slug) {
      const a=l(selector+'[rel="ar"]');
      await a.waitFor();
      assert(await a.evaluate(el=>el.childNodes.length===1 && el.firstChild.tagName==='IMG'));
      const href=await a.getAttribute('href');
      assert.match(href,/^blob:.*#allowsContentScaling=0$/);
      await a.tap();
      assert.deepEqual(await p.evaluate(()=>window.quickLook),{href,name:slug+'.usdz',trusted:true});
      assert(await l('#life-size').isHidden());
      assert(await l('#camera-preview').isHidden());
    }
    await checkAppleTap('#room .cam-open','zolotoy-moment-lebedya');
    assert(await l('button.wall-secondary').isVisible());
    await l('.upload input').setInputFiles(path.join(__dirname,'../interiors/sofa-2.jpg'));
    await checkAppleTap('#sc-ar','zolotoy-moment-lebedya');
    await tap('#room .sw-next');
    await checkAppleTap('#sc-ar','shepot-listev');
    // Follow the actual app link in a fresh simulated Safari page. Intercept
    // the Quick Look request, just as if the native sheet had been dismissed.
    await p.addInitScript(()=>{
      window.iosUA='iPhone Version/18.0 Mobile Safari/605.1';
      window.hasAR=true;
    });
    const handoff=new URL(url);
    handoff.search=new URL(requested.slice('x-safari-'.length)).search;
    handoff.searchParams.set('utm_source','test');
    await p.goto(handoff.href,{waitUntil:'domcontentloaded'});
    await l('#life-apple').waitFor();
    const href=await l('#life-apple').getAttribute('href');
    assert(href.endsWith('#allowsContentScaling=0'));
    assert.deepEqual(await p.evaluate(()=>window.quickLook),{href,name:'zolotoy-moment-lebedya.usdz',trusted:false});
    assert.equal(new URL(p.url()).search,'?art=zolotoy-moment-lebedya&utm_source=test');
    await p.evaluate(()=>{
      document.dispatchEvent(new Event('visibilitychange'));
      window.dispatchEvent(new Event('pageshow'));
    });
    assert.equal(await p.evaluate(()=>window.launchCount),1);
    await tap('#life-apple');
    assert.equal(await p.evaluate(()=>window.quickLook.trusted),true);
    await p.reload({waitUntil:'domcontentloaded'});
    await l('#art-viewer').waitFor();
    assert(await l('#life-size').isHidden());
    assert.equal(await p.evaluate(()=>window.quickLook),undefined);
    await p.goto(url.href,{waitUntil:'domcontentloaded'});
    await l('#life-apple').waitFor();
    assert.equal(await p.evaluate(()=>window.quickLook),undefined,'copied links stay manual');
    assert.deepEqual(errors,[]);
    console.log('Quick Look file, one-shot Safari handoff, manual fallback, unsupported browser, simulated WebXR wall, metric size and lighting passed.');
  } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
