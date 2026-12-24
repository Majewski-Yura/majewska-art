// Capture the actual journal component at build time. WebKit's software
// compositor can flatten nested perspective and blend layers on a phone.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const crypto = require('node:crypto');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const sharp = require('sharp');

async function render() {
  const input = fs.readFileSync(0);
  const plates = execFileSync('php', ['-n', '-r', `
    ob_start();
    require 'index.php';
    ob_end_clean();
    $data = json_decode(stream_get_contents(STDIN), true);
    foreach ($data['rooms'] as $room) {
        foreach ($room['options'] as $i => $slugs) journalWall($room, $data['works'], $i);
    }
  `], {input, encoding:'utf8'});
  const {rooms, css} = JSON.parse(input);
  const browser = await chromium.launch({executablePath:process.env.CHROME_PATH || undefined});
  try {
    const page = await browser.newPage({viewport:{width:768,height:512},deviceScaleFactor:1.5});
    const html = '<!doctype html><style>'+css+'body{margin:0}.plate{border-radius:0}</style>'+plates;
    await page.route('**/*', route => {
      const src = new URL(route.request().url()).pathname;
      if (src === '/') return route.fulfill({contentType:'text/html',body:html});
      if (!/^\/media\/[a-z]+-[a-f0-9]{20}\.(webp|jpg|png)$/.test(src)) return route.abort();
      return route.fulfill({path:path.resolve(src.slice(1))});
    });
    await page.goto('http://journal.test/');
    await page.evaluate(async () => {
      for (const img of document.images) img.loading='eager';
      await Promise.all([...document.images].map(img => img.decode()));
    });
    const output = {};
    let n = 0;
    for (const [slug, room] of Object.entries(rooms)) {
      output[slug] = [];
      for (const set of room.options) {
        const plate = page.locator('.plate').nth(n++);
        const geometry = await plate.evaluate((el, angled) => {
          const b = el.getBoundingClientRect();
          return [...el.querySelectorAll('.canvas')].map(canvas => {
            const r = canvas.getBoundingClientRect();
            return r.width > 0 && r.height > 0 && r.top > b.top && r.bottom < b.bottom &&
              r.left > b.left && r.right < b.right &&
              getComputedStyle(canvas).transform.startsWith('matrix3d(') === angled &&
              (canvas.classList.contains('rect') || getComputedStyle(canvas.querySelector('.surface')).clipPath !== 'none') &&
              getComputedStyle(canvas.querySelector('.diffuse')).mixBlendMode === 'multiply';
          });
        }, !!room.plane);
        assert.deepEqual(geometry, set.map(() => true), slug);
        const shot = await plate.screenshot({animations:'disabled'});
        const bytes = await sharp(shot).webp({quality:92,effort:5}).toBuffer();
        const name = 'media/render-'+crypto.createHash('sha256').update(bytes).digest('hex').slice(0,20)+'.webp';
        fs.writeFileSync(name, bytes);
        output[slug].push(name);
      }
    }
    process.stdout.write(JSON.stringify(output));
  } finally {
    await browser.close();
  }
}
render().catch(error => {console.error(error);process.exitCode = 1});
