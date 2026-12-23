// Run from the repository root after adding or replacing an artwork.
// Use the viewer's source (including cut-outs), never the catalogue crop.
const fs = require('node:fs');
const {createHash} = require('node:crypto');
const sharp = require('sharp');
const {works} = JSON.parse(fs.readFileSync('index.html', 'utf8')
  .split('id="site-data">')[1].split('</script>')[0]);

async function build() {
  const entries = [];
  for (const src of new Set(works.map(w => w.wallImg || w.img))) {
    if (!/^media\/(work|wall)-[a-f0-9]{20}\.(webp|jpg|png)$/.test(src)) throw Error(src);
    const bytes = await sharp(src).autoOrient()
      .resize({width:360, height:360, fit:'inside', withoutEnlargement:true})
      .webp({quality:68, alphaQuality:80, effort:5}).toBuffer();
    const digest = createHash('sha256').update(bytes).digest('hex').slice(0,20);
    const path = 'media/quick-' + digest + '.webp';
    fs.writeFileSync(path, bytes);
    entries.push("        '" + src + "' => '" + path + "',");
    console.log(src, bytes.length);
  }
  const php = fs.readFileSync('index.php','utf8');
  const block = /(\/\/ artwork-previews:start\n)[\s\S]*?(    \/\/ artwork-previews:end)/;
  if (!block.test(php)) throw Error('Missing preview map in index.php');
  fs.writeFileSync('index.php', php.replace(block, '$1' + entries.sort().join('\n') + '\n$2'));
}
build().catch(error => { console.error(error); process.exitCode = 1; });
