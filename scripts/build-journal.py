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

def render_angles(rooms, works, previous):
    # Only the angled scenes need a pre-rendered version. Reuse it for text edits.
    php = Path('index.php').read_text()
    css = php.split('/* Journal scene styles */')[1].split('/* End journal scene styles */')[0]
    drawing = php[php.index('function wallPosition('):php.index('function journalExample(')]
    revision = digest((css + drawing + Path('scripts/render-journal.cjs').read_text()).encode())
    pending = {}
    for slug, room in rooms.items():
        assert room['cm'] > 0 and 0 <= room['l'] < room['r'] <= 768
        assert room['light']['exposure'] > 0 and len(room['light']['shadow']) == 2
        if 'plane' not in room:
            continue
        plane = room['plane']
        assert (plane['vx'] < 0 or plane['vx'] > 768) and plane['focal'] > 0 and plane['gap'] >= 0
        assets = [[works[w].get(k) for k in ('w', 'h', 'img', 'wallImg', 'shape')]
                  for option in room['options'] for w in option]
        key = digest(pack([room, assets, revision]).encode())
        room['renderKey'] = key
        old = previous.get(slug, {}).get('room', {})
        if old.get('renderKey') == key and all(Path(f).is_file() for f in old['renders']):
            room['renders'] = old['renders']
        else:
            pending[slug] = room
    if pending:
        assert '--check' not in sys.argv, 'Run scripts/build-journal.py to refresh perspective views'
        request = pack(dict(rooms=pending, works=works, css=css)).encode()
        output = json.loads(subprocess.check_output(['node', 'scripts/render-journal.cjs'], input=request))
        for slug, room in pending.items():
            room['renders'] = output[slug]
    for room in rooms.values():
        if 'plane' in room:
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
    render_angles(rooms, works, json.loads(source.read_bytes()) if source and source.exists() else {})
    articles, manifest = {}, {}
    for section in re.split(r'^# ', Path('journal/articles.md').read_text(), flags=re.M)[1:]:
        header, description, intro, *body = [p.strip() for p in section.strip().split('\n') if p.strip()]
        slug, tag, title = header.split('|')
        room = rooms[slug]
        assert slug not in articles and slug not in site['articles']
        assert title.count('*') == 2 and body.count('@room') == 1
        assert body.count('@plan') == int('diagram' in room)
        assert len(room['options']) == len(room.get('labels', [None]))
        assert Path(room['background']).is_file()
        assert all((link in rooms or link in site["articles"]) and link != slug for link in room['related'])
        slugs = {s for opt in room['options'] for s in opt}
        slugs.update(re.findall(r'\[([a-z0-9-]+)\]', section))
        assert slugs <= works.keys(), slugs - works.keys()
        post = dict(name=title.replace('*',''), em=title.split('*')[1], tag=tag,
                    date=room.get('date','2026-12-24'), description=description,
                    intro=intro, body=body, room=room)
        articles[slug] = post
        manifest[slug] = [digest(pack(post).encode()), sorted(slugs)]
    assert rooms.keys() == articles.keys()
    payload = pack(articles).encode()
    file = Path('media/issue-'+digest(payload)+'.bin')
    # The deployment manifest is discovered from index.html, including the tile sheets.
    header = dict(source=str(file), posts=manifest,
                  rooms=sorted({room['background'] for room in rooms.values()}))
    header['renders'] = sorted({file for room in rooms.values() for file in room.get('renders', [])})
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
