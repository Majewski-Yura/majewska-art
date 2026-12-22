// Render the gallery's actual crop, masks and colour filters in the public link card.
// Run from the repository root with Playwright, optionally passing just the new slugs.
const { chromium } = require("playwright");
const fs = require("node:fs");
const path = require("node:path");
const { createHash } = require("node:crypto");
const assert = require("node:assert/strict");
const html = fs.readFileSync("index.html", "utf8");
const raw = html.split('id="site-data">')[1].split("</script>")[0];
const { works } = JSON.parse(raw);
const selected = new Set(process.argv.slice(2));
const urls = new Set(works.map(w => w.slug));
assert(urls.size === works.length && works.every(w => /^[a-z0-9-]+$/.test(w.slug)));
for (const slug of selected) assert(urls.has(slug), "Unknown slug: " + slug);

(async () => {
  const browser = await chromium.launch({executablePath: process.env.CHROME_PATH || undefined});
  let updated = raw;
  try {
    const page = await browser.newPage({viewport:{width:1200,height:630}, reducedMotion:"reduce"});
    await page.route("**/*", route => {
      const u = new URL(route.request().url());
      if (u.hostname !== "localhost") return route.abort();
      if (u.pathname === "/") return route.fulfill({contentType:"text/html;charset=utf-8",body:html});
      if (/^\/media\/[a-z]+-[0-9a-f]+\.(jpg|png|webp)$/.test(u.pathname))
        return route.fulfill({path:path.join(process.cwd(),u.pathname)});
      return route.abort();
    });
    for (const w of works) {
      if (selected.size && !selected.has(w.slug)) continue;
      await page.goto("http://localhost/?art=" + w.slug, {waitUntil:"domcontentloaded"});
      await page.addStyleTag({content:`
        #art-viewer.desktop {display:grid;grid-template-rows:1fr; padding:15px 46px 20px;
          background:radial-gradient(ellipse at 50% 12%,#fffcf7,#f5f2ee 68%,#eee9e2)}
        #art-viewer > :not(#av-stage), #av-stage > :not(#av-move) { display:none!important }
        #av-move .pic {box-shadow:0 13px 33px -11px rgba(47,35,22,.38),0 2px 5px rgba(47,35,22,.09)}
      `});
      const pic = page.locator("#av-move > .pic > img");
      assert.equal(await pic.getAttribute("src"), w.wallImg || w.img);
      await pic.evaluate(async im => {
        await im.decode();
        // The swan's reflected light is an SVG background.
        const light = getComputedStyle(im.parentElement, "::after").backgroundImage;
        if (light.startsWith("url(")) {
          const ref = new Image();
          ref.src = light.slice(5, -2);
          await ref.decode();
        }
        await new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r)));
      });
      const box = await page.locator("#av-move").boundingBox();
      assert(box.x>0 && box.y>0 && box.x+box.width<=1200 && box.y+box.height<=630);
      const jpeg = await page.screenshot({type:"jpeg",quality:94});
      const hash = createHash("sha256").update(jpeg).digest("hex").slice(0,20);
      const file = "media/share-" + hash + ".jpg";
      fs.writeFileSync(file, jpeg);
      const key = '"slug":"' + w.slug + '"';
      assert.equal(raw.split(key).length, 2);
      updated = updated.replace(new RegExp(key + '(,"shareImage":"[^"]+")?'),key + ',"shareImage":"' + file + '"');
      console.log(w.slug, file, jpeg.length);
    }
  } finally { await browser.close(); }
  assert.equal(fs.readFileSync("index.html","utf8"), html, "Page changed during capture");
  fs.writeFileSync("index.html", html.replace(raw, () => updated));
})().catch(err => { console.error(err); process.exitCode = 1; });
