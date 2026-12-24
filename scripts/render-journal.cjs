// Capture the actual journal component at build time. WebKit's software
// compositor can flatten nested perspective and blend layers on a phone.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const crypto = require('node:crypto');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const sharp = require('sharp');

// Check the browser projection against a pinhole camera. Reconstruct both
// ends of the furniture in cm, then project each corner of the canvas.
function checkProjection(room, set, works, offset, corners) {
  const {l, r, cm, plane: p} = room;
  const horizon = p.leftY + (p.vx-l)*(p.rightY-p.leftY)/(r-l);
  const yaw = Math.atan(p.focal/(p.vx-384));
  const z0 = cm*Math.sin(yaw)*(p.vx-r)/(r-l);
  const x0 = (l-384)*z0/p.focal;
  const y0 = (p.leftY-horizon)*z0/p.focal;
  const span = set.reduce((n,id) => n+works[id].w, (set.length-1)*10);
  let start = (cm-span)/2 + p.offset;
  for (const [i, id] of set.entries()) {
    const {w,h} = works[id];
    const ends = [[0,h],[w,h],[w,0],[0,0]];
    for (const [j,[u,v]] of ends.entries()) {
      const z = z0 + (start+u)*Math.sin(yaw);
      const x = 384 + p.focal*(x0 + (start+u)*Math.cos(yaw))/z;
      const y = horizon + p.focal*(y0 - p.gap - offset - v)/z;
      const [a,b] = corners[i][j];
      assert.ok(z > 0 && Math.hypot(a-x,b-y) < 0.5, id+' projected corner '+j);
    }
    start += w+10;
  }
}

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
  const {rooms, css, works} = JSON.parse(input);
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
      for (const [index,set] of room.options.entries()) {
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
        if (room.plane) {
          const corners = await plate.evaluate(el => {
            const b = el.getBoundingClientRect();
            return [...el.querySelectorAll('.canvas')].map(canvas => {
              const marker = document.createElement('span');
              marker.style.cssText = 'position:absolute;width:0;height:0';
              canvas.append(marker);
              const points = [[0,0],[100,0],[100,100],[0,100]].map(([x,y]) => {
                marker.style.left = x+'%';
                marker.style.top = y+'%';
                const r = marker.getBoundingClientRect();
                return [r.x-b.x, r.y-b.y];
              });
              marker.remove();
              return points;
            });
          });
          checkProjection(room, set, works, room.offsets?.[index] ?? 0, corners);
        }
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
