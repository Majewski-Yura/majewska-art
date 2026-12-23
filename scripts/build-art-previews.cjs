// Run from the repository root after adding or replacing an artwork.
// The catalogue photo and the cut-out in the viewer may have different crops.
const fs = require('node:fs');
const {createHash} = require('node:crypto');
const sharp = require('sharp');
const html = fs.readFileSync('index.html', 'utf8');
const {works} = JSON.parse(html
  .split('id="site-data">')[1].split('</script>')[0]);

async function build() {
  const entries = {};
  for (const src of new Set(works.flatMap(w => [w.img, w.wallImg].filter(Boolean)))) {
    if (!/^media\/(work|wall)-[a-f0-9]{20}\.(webp|jpg|png)$/.test(src)) throw Error(src);
    const bytes = await sharp(src).autoOrient()
      .resize({width:360, height:360, fit:'inside', withoutEnlargement:true})
      .webp({quality:68, alphaQuality:80, effort:5}).toBuffer();
    const digest = createHash('sha256').update(bytes).digest('hex').slice(0,20);
    const path = 'media/quick-' + digest + '.webp';
    fs.writeFileSync(path, bytes);
    entries[src] = path;
    console.log(src, bytes.length);
  }
  const block = /(<script type="application\/json" id="art-previews">)[\s\S]*?(<\/script>)/;
  if (!block.test(html)) throw Error('Missing preview map in index.html');
  fs.writeFileSync('index.html', html.replace(block, '$1' + JSON.stringify(entries, null, 2) + '$2'));
}
build().catch(error => { console.error(error); process.exitCode = 1; });
