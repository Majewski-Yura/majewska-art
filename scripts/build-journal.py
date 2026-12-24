"""Build the public article data separately so the catalogue stays small."""
from pathlib import Path
import hashlib
import re
import json
import sys
import subprocess

def pack(value):
    return json.dumps(value, ensure_ascii=False, separators=(',', ':'))

def digest(raw):
    return hashlib.sha256(raw).hexdigest()[:20]

def render_scenes(rooms, works, previous, *, prerender=False):
    # Mobile WebKit can flatten the light layer outside an arch or a circle.
    # Compose shaped canvases and perspective views once, at build time.
    php = Path('index.php').read_text()
    css = php.split('/* Journal scene styles */')[1].split('/* End journal scene styles */')[0]
    if prerender:
        # Back the canvas edges so fractional pixels cannot expose the bright light layer.
        css += ' .canvas { background-color:#554435 }'
    drawing = php[php.index('function wallPosition('):php.index('function journalExample(')]
    revision = digest((css + drawing + Path('scripts/render-journal.cjs').read_text()).encode())
    pending = {}
    for slug, room in rooms.items():
        assert room['cm'] > 0 and 0 <= room['l'] < room['r'] <= 768
        assert room['light']['exposure'] > 0 and len(room['light']['shadow']) == 2
        assert 0 < room['light'].get('fill', .55) < 1, slug
        if 'plane' in room:
            plane = room['plane']
            assert (plane['vx'] < 0 or plane['vx'] > 768) and plane['focal'] > 0 and plane['gap'] >= 0
            # A second parallel edge in the photograph must lead to the same
            # vanishing point as the reference, within the tracing accuracy.
            x1, y1, x2, y2 = plane['guide']
            vx = plane['vx']
            vy = plane['leftY'] + (vx-room['l'])*(plane['rightY']-plane['leftY'])/(room['r']-room['l'])
            expected = y1 + (x2-x1)*(vy-y1)/(vx-x1)
            assert abs(y2-expected) < 4, f'{slug}: check the wall perspective'
        elif not prerender and all(works[s]['shape'] == 'rect' for opt in room['options'] for s in opt):
            continue
        assets = [[works[w].get(k) for k in ('w', 'h', 'img', 'wallImg', 'shape')]
                  for option in room['options'] for w in option]
        key = digest(pack([room, assets, revision]).encode())
        room['renderKey'] = key
        old = previous.get(slug, {})
        if old.get('renderKey') == key and all(Path(f).is_file() for f in old['renders']):
            room['renders'] = old['renders']
        else:
            pending[slug] = room
    if pending:
        assert '--check' not in sys.argv, 'Run scripts/build-journal.py to refresh journal scenes'
        request = pack(dict(rooms=pending, works=works, css=css)).encode()
        output = json.loads(subprocess.check_output(['node', 'scripts/render-journal.cjs'], input=request))
        for slug, room in pending.items():
            room['renders'] = output[slug]
    for room in rooms.values():
        if 'renderKey' in room:
            assert len(room['renders']) == len(room['options'])
            for file in room['renders']:
                assert file == 'media/render-' + digest(Path(file).read_bytes()) + '.webp'


def build():
    path = Path('index.html')
    html = path.read_text()
    data = html.split('id="site-data">')[1].split('</script>')[0]
    site = json.loads(data)
    works = {w['slug']: w for w in site['works']}
    rooms = json.loads(Path('journal/scenes.json').read_text())
    old = site.get('journal')
    source = Path(old['source']) if old else None
    previous = json.loads(source.read_bytes()) if source and source.exists() else {}
    old_rooms = {k: v['room'] for k, v in previous.items()}
    comparisons, old_comparisons, covers = {}, {}, {}
    for slug, room in rooms.items():
        variants = room.pop('variants', {})
        if 'cover' in room:
            covers[slug] = room.pop('cover')
            assert covers[slug] in variants
        if not variants:
            continue
        # Keep the centre at the same eye level for each artwork on this wall.
        assert 'plane' not in room and all(opt == room['options'][0] for opt in room['options'])
        original, = room['options'][0]
        scale = (room['r'] - room['l']) / room['cm']
        for target, caption in variants.items():
            assert re.fullmatch('[a-z0-9-]+', target) and target != original
            bottom = room['bottom'] + (works[target]['h'] - works[original]['h']) * scale / 2
            key = f'{slug}/{target}'
            comparisons[key] = dict(room, bottom=bottom, caption=caption,
                                    options=[[target] for _ in room['options']])
            old_comparisons[key] = old_rooms.get(slug, {}).get('variants', {}).get(target, {})
    render_scenes(rooms, works, old_rooms)
    render_scenes(comparisons, works, old_comparisons, prerender=True)
    for key, variant in comparisons.items():
        slug, target = key.split('/')
        rooms[slug].setdefault('variants', {})[target] = variant
    articles, manifest = {}, {}
    for section in re.split(r'^# ', Path('journal/articles.md').read_text(), flags=re.M)[1:]:
        header, description, intro, *body = [p.strip() for p in section.strip().split('\n') if p.strip()]
        slug, tag, title = header.split('|')
        room = rooms[slug]
        assert slug not in articles and slug not in site['articles']
        assert title.count('*') == 2 and body.count('@room') == 1
        examples = [p[9:] for p in body if p.startswith('@compare ')]
        assert len(examples) == len(set(examples))
        assert set(examples) == set(room.get('variants', {})), f'{slug}: include each variant in the article'
        first = next(p for p in body if p == '@room' or p.startswith('@compare '))
        expected = '@compare ' + covers[slug] if slug in covers else '@room'
        assert first == expected, f'{slug}: start with the cover scene {expected}'
        cover_works = [covers[slug]] if slug in covers else room['options'][0]
        prose = '\n'.join(p for p in body if not p.startswith(('@', '## ')))
        mentions = re.findall(r'\[([a-z0-9-]+)\]', prose)
        assert mentions[:len(cover_works)] == cover_works, f'{slug}: describe the cover artwork first'
        assert body.count('@plan') == int('diagram' in room)
        assert len(room['options']) == len(room.get('labels', [None]))
        assert Path(room['background']).is_file()
        assert all((link in rooms or link in site["articles"]) and link != slug for link in room['related'])
        slugs = {s for opt in room['options'] for s in opt}
        slugs.update(room.get('variants', {}))
        slugs.update(re.findall(r'\[([a-z0-9-]+)\]', section))
        assert slugs <= works.keys(), slugs - works.keys()
        post = dict(name=title.replace('*',''), em=title.split('*')[1], tag=tag,
                    date=room.get('date','2026-12-24'), description=description,
                    intro=intro, body=body, room=room)
        if slug in covers:
            post['cover'] = dict(slug=covers[slug])
        articles[slug] = post
        manifest[slug] = [digest(pack(post).encode()), sorted(slugs)]
    assert rooms.keys() == articles.keys()
    payload = pack(articles).encode()
    file = Path('media/issue-'+digest(payload)+'.bin')
    # The deployment manifest is discovered from index.html, including the tile sheets.
    header = dict(source=str(file), posts=manifest,
                  rooms=sorted({room['background'] for room in rooms.values()}))
    header['renders'] = sorted({file for room in (*rooms.values(), *comparisons.values())
                                for file in room.get('renders', [])})
    if '--check' in sys.argv:
        assert header == old and file.read_bytes() == payload, 'Run scripts/build-journal.py'
    else:
        file.write_bytes(payload)
        new = data.replace('"journal":'+pack(old), '"journal":'+pack(header)) if old else data[:-1]+',"journal":'+pack(header)+'}'
        assert json.loads(new)['journal'] == header
        path.write_text(html.replace(data,new))
    print(len(articles), 'articles in', file)

if __name__ == '__main__':
    build()
