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

def render_scenes(rooms, works, previous):
    # Mobile WebKit can flatten the light layer outside an arch or a circle.
    # Compose shaped canvases and perspective views once, at build time.
    php = Path('index.php').read_text()
    css = php.split('/* Journal scene styles */')[1].split('/* End journal scene styles */')[0]
    drawing = php[php.index('function wallPosition('):php.index('function journalExample(')]
    revision = digest((css + drawing + Path('scripts/render-journal.cjs').read_text()).encode())
    pending = {}
    for slug, room in rooms.items():
        assert room['cm'] > 0 and 0 <= room['l'] < room['r'] <= 768
        assert room['light']['exposure'] > 0 and len(room['light']['shadow']) == 2
        if 'plane' in room:
            plane = room['plane']
            assert (plane['vx'] < 0 or plane['vx'] > 768) and plane['focal'] > 0 and plane['gap'] >= 0
        elif all(works[s]['shape'] == 'rect' for opt in room['options'] for s in opt):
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
    comparisons, covers = {}, {}
    for slug, room in rooms.items():
        if 'compare' not in room:
            continue
        # Keep the centre at the same eye level when replacing a canvas.
        compare = room.pop('compare')
        target = compare['slug']
        if compare.get('cover'):
            covers[slug] = dict(slug=target, compare=True)
        assert 'plane' not in room and all(opt == room['options'][0] for opt in room['options'])
        original, = room['options'][0]
        scale = (room['r'] - room['l']) / room['cm']
        bottom = room['bottom'] + (works[target]['h'] - works[original]['h']) * scale / 2
        comparisons[slug] = dict(room, bottom=bottom, caption=compare['caption'],
                                 options=[[target] for _ in room['options']])
    render_scenes(rooms, works, old_rooms)
    render_scenes(comparisons, works, {k: v.get('compare', {}) for k, v in old_rooms.items()})
    articles, manifest = {}, {}
    for section in re.split(r'^# ', Path('journal/articles.md').read_text(), flags=re.M)[1:]:
        header, description, intro, *body = [p.strip() for p in section.strip().split('\n') if p.strip()]
        slug, tag, title = header.split('|')
        room = rooms[slug]
        assert slug not in articles and slug not in site['articles']
        assert title.count('*') == 2 and body.count('@room') == 1
        assert body.count('@compare') == int(slug in comparisons)
        assert body.count('@plan') == int('diagram' in room)
        assert len(room['options']) == len(room.get('labels', [None]))
        assert Path(room['background']).is_file()
        assert all((link in rooms or link in site["articles"]) and link != slug for link in room['related'])
        slugs = {s for opt in room['options'] for s in opt}
        if slug in comparisons:
            room['compare'] = comparisons[slug]
            slugs.add(comparisons[slug]['options'][0][0])
        slugs.update(re.findall(r'\[([a-z0-9-]+)\]', section))
        assert slugs <= works.keys(), slugs - works.keys()
        post = dict(name=title.replace('*',''), em=title.split('*')[1], tag=tag,
                    date=room.get('date','2026-12-24'), description=description,
                    intro=intro, body=body, room=room)
        if slug in covers:
            post['cover'] = covers[slug]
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
