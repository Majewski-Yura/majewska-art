"""Check public metadata without running JavaScript, locally or via the live site."""
import argparse
import base64
import hashlib
from concurrent.futures import ThreadPoolExecutor
from decimal import Decimal, ROUND_HALF_UP
from html import unescape
from html.parser import HTMLParser
import json
from pathlib import Path
import re
import subprocess
from urllib.parse import unquote
from xml.etree import ElementTree as ET

HOME = 'https://majewska-art.by/'
PAGE = Path('index.html').read_text(encoding='utf-8')
DATA = json.loads(PAGE.split('id="site-data">')[1].split('</script>')[0])
PREVIEWS = json.loads(PAGE.split('id="art-previews">')[1].split('</script>')[0])
WORKS = DATA['works']
GALLERIES = DATA['galleries']
ARTICLES = DATA['articles']


class Head(HTMLParser):
    def __init__(self, html):
        super().__init__()
        self.values = {}
        self.feed(html.split('</head>')[0])

    def handle_starttag(self, tag, attrs):
        attr = dict(attrs)
        if tag == 'meta':
            key = attr.get('property', attr.get('name'))
            self.values.setdefault(key, []).append(attr.get('content'))
        if tag == 'link' and attr.get('rel') == 'canonical':
            self.values.setdefault('canonical', []).append(attr['href'])
        if tag == 'link' and attr.get('rel') == 'preload' and attr.get('as') == 'image':
            self.values.setdefault('image-preload', []).append(attr['href'])


def page_currency(page):
    marker = re.search(r'data-currency="([A-Z]{3})"', page.split('<head>')[0])
    return marker[1] if marker else 'BYN'


def amount(value, currency):
    byn = Decimal(str(value).replace(',', '.'))
    if currency == 'BYN':
        return float(byn)
    if currency == 'USD':
        return int((byn / Decimal('3.0367')).quantize(1, rounding=ROUND_HALF_UP))
    units = byn * 100 / Decimal('3.6565') / 500
    return int(units.quantize(1, rounding=ROUND_HALF_UP) * 500)


def label(value, currency):
    if currency == 'BYN':
        return str(value) + ' BYN'
    suffix = ' ₽' if currency == 'RUB' else ' USD'
    return format(amount(value, currency), ',').replace(',', ' ') + suffix


def check_fallback_prices(html, currency):
    russian = currency == 'RUB'
    static = html.split('<main class="static wrap"', 1)[1].split('</main>', 1)[0]
    assert not re.search('Беларус|Минск|Могил|ЕРИП|Европочт|BYN' if russian else 'Росси|₽', unquote(static))
    assert ('Доставка по России' if russian else 'Доставка по Беларуси') in static
    slugs = re.findall(r'class="art-title-link" href="\?art=([a-z0-9-]+)"', static)
    works = {w['slug']: w for w in WORKS}
    prices = [label(works[s]['price'], currency) for s in slugs]
    assert len(prices) == len(WORKS)
    assert '≈' not in unquote(static)
    pattern = {'RUB': r'[0-9 ]+ ₽', 'USD': r'[0-9 ]+ USD', 'BYN': r'[0-9.,]+ BYN'}[currency]
    for foreign in {'₽', 'BYN', 'USD'} - {'₽' if russian else currency}:
        assert foreign not in unquote(static)
    assert re.findall('('+pattern+r')</p></figcaption>', static) == prices
    assert re.findall('('+pattern+r')\)', unquote(static)) == prices


def check_regional_pages():
    # Exercise the actual PHP lookup and both no-JS prices and order URLs.
    for address, country, currency in [
            ('77.88.8.8', '', 'RUB'), ('::ffff:77.88.8.8', '', 'RUB'), ('2a02:6b8::feed:ff', '', 'RUB'),
            ('93.125.99.1', '', 'BYN'), ('2001:67c:57c::1', '', 'BYN'), ('::ffff:93.125.99.1', '', 'BYN'),
            ('8.8.8.8', '', 'USD'), ('2606:4700:4700::1111', '', 'USD'), ('1.1.1.1', '', 'USD'),
            ('77.88.8.8', 'de', 'USD'), ('8.8.8.8', 'BY', 'BYN'), ('8.8.8.8', 'RU', 'RUB'),
            ('', '', 'BYN'), ('invalid', '', 'BYN'), ('127.0.0.1', '', 'BYN')]:
        russian = currency == 'RUB'
        php = ('$_SERVER = ["REMOTE_ADDR"=>$argv[1], "GEOIP_COUNTRY_CODE"=>$argv[3], "HTTP_X_FORWARDED_FOR"=>"77.88.8.8"];'
               'parse_str($argv[2], $_GET); include "index.php";')
        for query in ('', 'art=' + WORKS[0]['slug'], 'info=privacy', 'info=terms'):
            html = subprocess.check_output(['php', '-n', '-r', php, address, query, country]).decode('utf-8')
            privacy = query == 'info=privacy'
            if query == 'info=terms':
                assert ('Дистанционная покупка в России' in html) == russian
                assert ('Готовая работа в Беларуси' in html) != russian
                assert ('ЕРИП' in html) == (currency == 'BYN')
                assert ('долларах США' in html) == (currency == 'USD')
                continue
            if privacy:
                assert ('id="russia"' in html) == russian
                assert ('api.nbrb.by' in html) == (currency != 'BYN')
            else:
                check_search(html, WORKS[0] if query else None)
            assert 'instagram.com/' in html, (address, query)
            # On catalogue pages the fallback and interactive template each need a notice.
            counts = (html.count('id="ig-note"'), html.count('aria-describedby="ig-note"'), html.count('class="ig-mark"'))
            expected = (1, 1, 2) if privacy else (2, 3, 7)
            assert counts == (expected if russian else (0, 0, 0)), (address, query, counts)
            assert ('Instagram принадлежит компании Meta' in html) == russian, (address, query)
            if not privacy:
                assert page_currency(html) == currency, (address, country)
            if not query:
                check_fallback_prices(html, currency)


def check_sitemap():
    # A staged PHP entry is checked before the production sitemap is switched.
    if args.url and args.url.endswith('/'):
        raw = subprocess.check_output(['curl', '-fsSL', '--compressed', '--max-time', '25',
                                       '--retry', '2', args.url + 'sitemap.xml'])
    else:
        raw = Path('sitemap.xml').read_bytes()
    root = ET.fromstring(raw)
    ns = {'s': 'http://www.sitemaps.org/schemas/sitemap/0.9',
          'i': 'http://www.google.com/schemas/sitemap-image/1.1'}
    images = {w['slug']: HOME + w['img'] for w in WORKS}
    expected = {HOME: [], HOME + '?journal': []}
    expected.update({HOME + '?art=' + key: [image] for key, image in images.items()})
    expected.update({HOME + '?gallery=' + key: [images[k] for k in g['slugs']] for key, g in GALLERIES.items()})
    expected.update({HOME + '?article=' + key: [] for key in ARTICLES})
    for key, post in json.loads(Path(DATA['journal']['source']).read_bytes()).items():
        room = post['room']
        files = {HOME + f for r in (room, *room.get('variants', {}).values()) for f in r.get('renders', [])}
        expected[HOME + '?article=' + key] = sorted(files)
    pairs = [(node.findtext('s:loc', namespaces=ns), sorted(x.text for x in node.findall('i:image/i:loc', ns)))
             for node in root.findall('s:url', ns)]
    assert len(pairs) == len(expected) and dict(pairs) == {k: sorted(v) for k, v in expected.items()}, 'Incorrect sitemap links'


def check_search(page, work):
    currency = page_currency(page)
    foreign = {'BYN', 'USD', '₽'} - {'₽' if currency == 'RUB' else currency}
    schema = json.loads(page.split('<script type="application/ld+json">', 1)[1].split('</script>', 1)[0])
    if not work:
        links = re.findall(r'<a class="art-title-link" href="[?]art=([a-z0-9-]+)">([^<]+)</a>', page)
        assert sorted((slug, unescape(name)) for slug, name in links) == sorted(
            (w['slug'], w['title']) for w in WORKS), 'Incorrect no-script links'
        website = next(item for item in schema['@graph'] if item['@type'] == 'WebSite')
        assert {part['url']: part['name'] for part in website['hasPart']} == {
            HOME + '?gallery=' + key: gallery['title'] for key, gallery in GALLERIES.items()}
        collection = next(item for item in schema['@graph'] if item['@type'] == 'CollectionPage')
        entries = collection['mainEntity']['itemListElement']
        assert len(entries) == len(WORKS)
        by_url = {entry['url']: entry for entry in entries}
    else:
        by_url = {schema['url']: schema}
        size = 'Ø ' + str(work['w']) if work['shape'] == 'round' else f"{work['w']} × {work['h']}"
        title = unescape(page.split('<title>', 1)[1].split('</title>', 1)[0])
        assert work['title'] in title and size + ' см' in title, title
        assert size + ' см' in schema['description'], title
        section = page.split('<main class="static wrap"', 1)[1].split('<section id="about">', 1)[0]
        assert section.count('<figure class="work">') == 1, title
        text = unescape(re.sub('<[^>]+>', ' ', section))
        status = 'В наличии' if work['status'] == 'in' else 'Повтор на заказ'
        for value in (work['title'], work['story'], status, work['material'], size + ' см'):
            assert value in text, (title, value)
        if work['price']:
            assert label(work['price'], currency) in text and all(f not in text for f in foreign), title
        meta = Head(page).values
        for tag in ('description', 'og:description', 'twitter:description'):
            assert meta[tag] == [schema['description']], (title, tag)
    for w in ([work] if work else WORKS):
        url = HOME + '?art=' + w['slug']
        art = by_url[url]
        product = work is not None and w['status'] == 'in' and float(w['price'] or 0) > 0
        expected_type = ['Product', 'VisualArtwork'] if product else 'VisualArtwork'
        assert art['@type'] == expected_type and art['name'] == w['title'], url
        if product:
            assert art['material'] == w['material'] and art['category'] == DATA['productCategory']
            assert meta['og:type'] == ['product']
            assert meta['product:price:currency'] == [currency]
            assert float(meta['product:price:amount'][0]) == amount(w['price'], currency)
            assert meta['product:availability'] == ['in stock']
        elif work:
            assert meta['og:type'] == ['website'] and not any(k and k.startswith('product:') for k in meta)
        assert w['story'] in art['description'], url
        assert art['@id'] == url + '#artwork' and art['image'] == HOME + w['img'], url
        assert (art['width']['value'], art['height']['value']) == (w['w'], w['h']), url
        if w['status'] == 'in' and w['price']:
            offer = art['offers']
            assert offer['url'] == url and offer['availability'] == 'https://schema.org/InStock', url
            assert offer['priceCurrency'] == currency and float(offer['price']) == amount(w['price'], currency), url
        else:
            assert 'offers' not in art, url


def fetch(query):
    if args.url:
        cmd = ['curl', '-fsSL', '--compressed', '--max-time', '25', '--retry', '2',
               '-A', 'MajewskaArt-PreviewCheck/1.0', args.url + ('?' + query if query else '')]
    else:
        cmd = ['php', '-n', '-r', 'parse_str($argv[1], $_GET); include "index.php";', query]
    return subprocess.check_output(cmd).decode('utf-8')


def check_information():
    # These pages must remain readable and free of tracking without JS.
    for name, sections in [('terms', ('order', 'delivery', 'returns', 'damage')),
                           ('privacy', ('orders', 'analytics', 'rights'))]:
        assert f'href="/?info={name}"' in PAGE.split('id="site-data">')[0], name
        html = fetch('info=' + name)
        assert html.count('<h1>') == 1 and 'id="site-data"' not in html, name
        for section in sections:
            assert f'id="{section}"' in html, (name, section)
        assert 'href="tel:' in html and 'href="https://t.me/' in html, name
        assert 'mc.yandex.ru' not in html and 'fonts.googleapis.com' not in html, name
        if name == 'privacy':
            assert 'href="/#stats-settings"' in html, name
    print('Checked order terms, returns and privacy pages.')


def check_selection():
    first, second = WORKS[-1], WORKS[0]
    slugs = [first['slug'], second['slug']]
    page = fetch('collection=' + ','.join([slugs[0], 'unknown', *slugs]) + '&utm_source=test')
    head = Head(page).values
    assert 'art-preview' not in head
    assert head['og:url'] == [HOME + '?collection=' + ','.join(slugs)]
    assert head['og:image'] == head['twitter:image'] == [HOME + first['shareImage']]
    assert head['robots'] == ['noindex,follow'] and head['canonical'] == [HOME]
    assert 'Подборка' in head['og:title'][0]
    assert all(w['title'] in head['og:description'][0] for w in (first, second))
    assert re.findall(r'<a class="art-title-link" href="[?]art=([a-z0-9-]+)">', page) == slugs


def check_gallery(key):
    gallery = GALLERIES[key]
    slugs = gallery['slugs']
    works = {w['slug']: w for w in WORKS}
    assert len(slugs) == len(set(slugs)) > 1 and set(slugs) <= works.keys()
    url = HOME + '?gallery=' + key
    page = fetch('gallery=' + key + '&utm_source=check')
    meta = Head(page).values
    assert 'art-preview' not in meta
    assert meta['canonical'] == meta['og:url'] == [url]
    assert meta['robots'][0].startswith('index,follow')
    assert meta['og:image'] == [HOME + works[slugs[0]]['shareImage']]
    assert meta['og:title'] == [gallery['title'] + ' — ' + DATA['brand']]
    assert meta['description'] == [gallery['description']]
    assert not any(k and k.startswith('product:') for k in meta)
    schema = json.loads(page.split('<script type="application/ld+json">')[1].split('</script>')[0])
    assert schema['@type'] == 'CollectionPage' and schema['url'] == url
    assert schema['mainEntity']['numberOfItems'] == len(slugs)
    assert [item['url'] for item in schema['mainEntity']['itemListElement']] == [
        HOME + '?art=' + slug for slug in slugs]
    section = page.split('<main class="static wrap"', 1)[1].split('<section id="about">', 1)[0]
    assert gallery['title'] in section and gallery['description'] in section
    assert re.findall(r'href="[?]art=([a-z0-9-]+)"', section) == slugs


def check_cover_text(key, page, slugs):
    copy = page.split('<section class="copy">', 1)[1].split('</section>', 1)[0]
    paragraphs = re.findall(r'<p>(.*?)</p>', copy, re.S)
    mentions = re.findall(r'href="/\?art=([a-z0-9-]+)"', ''.join(paragraphs))
    assert mentions[:len(slugs)] == slugs, (key, 'describe the cover first', slugs)


def check_article(key, article):
    url = HOME + '?article=' + key
    assert PAGE.count(f'href="/?article={key}"') == 2
    page = fetch('article=' + key + '&utm_source=check')
    meta = Head(page).values
    assert meta['canonical'] == meta['og:url'] == [url]
    assert meta['robots'][0].startswith('index,follow') and meta['og:type'] == ['article']
    assert meta['description'] == [article['description']]
    assert 'Черновик' not in page and 'id="site-data"' not in page and page.count('<h1>') == 1
    schema = json.loads(page.split('<script type="application/ld+json">')[1].split('</script>')[0])
    assert schema['@type'] == 'Article' and schema['headline'] == article['name'] and schema['url'] == url
    assert schema['author']['name'] == DATA['brand'] and meta['og:image'] == [schema['image']]
    assert article['intro'] in unescape(page)
    assert f'href="/?gallery={article["gallery"]}"' in page and article['gallery'] in GALLERIES
    by_slug = {w['slug']: w for w in WORKS}
    cover_photo = article['cover']['photo']
    assert next(text for tag, text in article['body'] if tag == 'photo') == cover_photo, key
    assert article['photos'][cover_photo]['slug'] == article['cover']['slug'], key
    cover = by_slug[article['cover']['slug']]
    assert article['options'][0][0] == article['options'][article['default']][0] == cover['slug'], key
    assert re.search(r'<figure class="room-photo" id="([^"]+)">', page)[1] == cover['slug'], key
    check_cover_text(key, page, [cover['slug']])
    assert schema['image'] == HOME + cover['shareImage']
    assert meta['og:image:alt'] == [cover['story']]
    assert page.count('name="view"') == len(article['options']) >= 2, key
    diagrams = [kind for tag, kind in article['body'] if tag == 'diagram']
    assert page.count('<svg viewBox=') == len(diagrams)
    assert page.count('name="plan"') == (len(article['options']) if 'sofa' in diagrams else 0)
    if 'sofa' in diagrams:
        assert f'name="plan" value="{cover["slug"]}" id="plan0" checked' in page, key
    assert page.count('class="room-wall"') == len(article.get('photos', {}))
    for photo in article.get('photos', {}).values():
        work = by_slug[photo['slug']]
        figure = page.split(f'<figure class="room-photo" id="{work["slug"]}">', 1)[1].split('</figure>', 1)[0]
        assert f'class="room-wall" href="/?art={work["slug"]}"' in figure
        assert photo['bg'] in figure and photo['alt'] in unescape(figure)
        assert Path(photo['bg']).is_file()
        factor = (photo['r'] - photo['l']) / photo['ref']
        assert 0 < factor and (work['h'] + photo['gap']) * factor < photo['top'] < photo['height']
        assert work['w'] * factor < photo['width']
        assert f'width:{100*work["w"]*factor/photo["width"]:.4f}%' in figure
        assert f'height:{100*work["h"]*factor/photo["height"]:.4f}%' in figure
        assert f'src="{work.get("wallImg") or work["img"]}"' in figure
    assert f'id="opt{article["default"]}" checked' in page
    assert not re.search(r'\[[a-z0-9-]+\]', page.split('<section class="copy">')[1].split('</section>')[0])
    for slug, room, label in article['options']:
        work = by_slug[slug]
        assert f'href="/?art={slug}"' in page and label in page, key
        assert f'src="{work.get("wallImg") or work["img"]}"' in page
        assert f'src="interiors/sofa-{room}.jpg"' in page


def check_journal():
    index = DATA['journal']
    raw = Path(index['source']).read_bytes()
    assert index['source'] == 'media/issue-' + hashlib.sha256(raw).hexdigest()[:20] + '.bin'
    posts = json.loads(raw)
    assert list(index['posts']) == list(posts)
    assert set(index['rooms']) == {post['room']['background'] for post in posts.values()}
    assert all(Path(bg).is_file() and bg in PAGE for bg in index['rooms'])
    renders = {f for post in posts.values() for room in (post['room'], *post['room'].get('variants', {}).values())
               for f in room.get('renders', [])}
    assert sorted(renders) == index['renders']
    for file in renders:
        assert file in PAGE and file == 'media/render-' + hashlib.sha256(Path(file).read_bytes()).hexdigest()[:20] + '.webp'
    listing = fetch('journal')
    meta = Head(listing).values
    assert meta['canonical'] == meta['og:url'] == [HOME + '?journal']
    schema = json.loads(listing.split('<script type="application/ld+json">')[1].split('</script>')[0])
    assert schema['@type'] == 'CollectionPage'
    keys = [*posts, *ARTICLES]
    assert [row['url'] for row in schema['mainEntity']['itemListElement']] == [HOME + '?article=' + key for key in keys]
    assert listing.count('<a class="entry') == len(keys)
    assert all(listing.count(f'href="/?article={key}"') == 1 for key in keys)
    for slug, post in posts.items():
        room = post['room']
        if 'cover' in post:
            room = room['variants'][post['cover']['slug']]
        card = listing.split(f'href="/?article={slug}"', 1)[1].split('</a>', 1)[0]
        if 'renders' in room:
            assert f'src="{room["renders"][0]}"' in card, slug
        else:
            assert room['background'] in card
            for work_slug in room['options'][0]:
                work = next(w for w in WORKS if w['slug'] == work_slug)
                src = work.get('wallImg') or work['img']
                assert f'src="{PREVIEWS.get(src, src)}"' in card, slug
    for slug, post in ARTICLES.items():
        cover = post['cover']
        w = next(w for w in WORKS if w['slug'] == cover['slug'])
        src = w.get('wallImg') or w['img']
        card = listing.split(f'href="/?article={slug}"', 1)[1].split('</a>', 1)[0]
        assert post['photos'][cover['photo']]['bg'] in card, slug
        assert f'src="{PREVIEWS.get(src, src)}"' in card and 'class="diffuse"' in card, slug
    assert PAGE.count('href="/?journal"') >= 3
    with ThreadPoolExecutor(max_workers=3) as pool:
        list(pool.map(check_story, posts.items()))
    print(f'Checked journal with {len(keys)} articles.')


def check_story(item):
    key, post = item
    page = fetch('article=' + key)
    assert not re.search('Warning:|Fatal error:|Notice:', page)
    url = HOME + '?article=' + key
    meta = Head(page).values
    assert meta['canonical'] == meta['og:url'] == [url], key
    assert meta['robots'][0].startswith('index,follow') and meta['og:type'] == ['article']
    assert meta['description'] == [post['description']]
    schema = json.loads(page.split('<script type="application/ld+json">')[1].split('</script>')[0])
    assert schema['@type'] == 'Article' and schema['headline'] == post['name'] and schema['url'] == url
    assert schema['author']['name'] == DATA['brand'] and schema['isPartOf']['url'] == HOME + '?journal'
    assert page.count('<h1>') == 1 and post['intro'] in unescape(page)
    room = post['room']
    assert page.count('<figure class="plan">') == int('diagram' in room)
    assert all(f'href="/?article={s}"' in page for s in room['related']) and len(room['related']) == 2
    by_slug = {w['slug']: w for w in WORKS}
    cover_works = [post['cover']['slug']] if 'cover' in post else room['options'][0]
    check_cover_text(key, page, cover_works)
    cover = by_slug[cover_works[0]]
    assert meta['og:image'] == [schema['image']] == [HOME + cover['shareImage']], key
    assert not re.search(r'\[[a-z0-9-]+\]', page.split('<section class="copy">')[1].split('</section>')[0])
    examples = re.findall(r'<figure class="example"[^>]*>(.*?)</figure>', page, re.S)
    scenes = [room if part == '@room' else room['variants'][part[9:]]
              for part in post['body'] if part == '@room' or part.startswith('@compare ')]
    assert scenes and scenes[0]['options'][0] == cover_works, (key, 'show the cover scene first')
    assert len(examples) == len(scenes) and '@compare' not in page
    for scene, example in zip(scenes, examples):
        check_example(scene, example, by_slug)

    def center(scene):
        work = by_slug[scene['options'][0][0]]
        return scene['bottom'] - work['h'] * (scene['r'] - scene['l']) / scene['cm'] / 2

    for target, variant in room.get('variants', {}).items():
        assert variant['options'] == [[target] for _ in room['options']]
        assert abs(center(variant) - center(room)) < .01
        assert variant.get('offsets') == room.get('offsets')


def check_example(room, example, by_slug):
    assert example.count('<a class="sample v') == len(room['options'])
    shaped = any(by_slug[s]['shape'] != 'rect' for group in room['options'] for s in group)
    if 'plane' in room or shaped:
        assert 'renders' in room
    if 'renders' in room:
        assert len(room['renders']) == len(room['options'])
        assert re.findall(r'class="bg render" [^>]*src="([^"]+)"', example) == room['renders']
    else:
        assert f'src="{room["background"]}"' in example
    for selected in room['options']:
        for slug in selected:
            w = by_slug[slug]
            assert f'href="/?art={slug}"' in example
            if 'renders' in room:
                assert w['story'] in unescape(example)
                continue
            assert f'src="{w.get("wallImg") or w["img"]}"' in example and 'class="diffuse"' in example
            scale = (room['r'] - room['l']) / room['cm']
            assert f'width:{100*w["w"]*scale/768:.4f}%;height:{100*w["h"]*scale/room.get("height",512):.4f}%' in example


def check(query, work):
    page = fetch(query)
    portrait_link = query == 'share=angelina'
    if not args.url and not work and not portrait_link:
        assert page == PAGE, query
    if not query:
        check_fallback_prices(page, page_currency(page))
    if not query or work:
        check_search(page, work)
    head = Head(page).values
    url = HOME + ('?art=' + work['slug'] if work else '')
    image = HOME + (work['shareImage'] if work else 'angelina-majewska-40fdf445.jpg')
    expected = {'og:url': HOME + '?share=angelina' if portrait_link else url, 'canonical': url,
                'og:image': image, 'og:image:secure_url': image, 'twitter:image': image}
    if work:
        previews = head.get('art-preview', [])
        assert len(previews) == 1 and previews[0].startswith('data:image/webp;base64,'), query
        preview = base64.b64decode(previews[0].split(',', 1)[1], validate=True)
        assert preview[8:12] == b'WEBP' and len(preview) <= 32768, query
        digest = hashlib.sha256(preview).hexdigest()[:20]
        assert PREVIEWS[work.get('wallImg') or work['img']] == f'media/quick-{digest}.webp', query
        expected.update({'image-preload': work.get('wallImg') or work['img'],
                         'og:title': work['title'], 'twitter:title': work['title'],
                         'og:image:width': '1200', 'og:image:height': '630'})
    else:
        assert 'art-preview' not in head, query
    for key, value in expected.items():
        assert head.get(key) == [value], (query, key, head.get(key), value)


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--url')
    parser.add_argument('--sample', action='store_true')
    args = parser.parse_args()
    if not args.url:
        check_regional_pages()
    for field in ('slug', 'shareImage', 'story'):
        assert len({w[field] for w in WORKS}) == len(WORKS), field
    for w in WORKS:
        assert Path(w['shareImage']).is_file() and Path(w['img']).is_file(), w['slug']
    rooms = json.loads(re.search(r'var INTERIORS = (.*);', PAGE)[1])
    photos = {v['img'] for room in rooms for v in room['variants']}
    assert PREVIEWS.keys() == photos | {src for w in WORKS for src in (w['img'], w.get('wallImg')) if src}
    for path in PREVIEWS.values():
        digest = hashlib.sha256(Path(path).read_bytes()).hexdigest()[:20]
        assert path == f'media/quick-{digest}.webp', path
    check_sitemap()
    check_information()
    check_selection()
    for key in GALLERIES:
        check_gallery(key)
    for key, article in ARTICLES.items():
        check_article(key, article)
    check_journal()
    cases = [('', None), ('share=angelina', None)] + [('art=' + w['slug'], w) for w in (WORKS[:1] if args.sample else WORKS)]
    if not args.sample:
        cases.extend([('utm_source=ig&art=' + WORKS[-1]['slug'], WORKS[-1]),
                      ('share=angelina&art=' + WORKS[0]['slug'], WORKS[0]),
                      ('share=other', None), ('art=unknown-artwork', None), ('art%5B%5D=invalid', None),
                      ('collection=unknown', None), ('collection%5B%5D=invalid', None),
                      ('gallery=missing', None), ('gallery%5B%5D=invalid', None),
                      ('gallery=' + next(iter(GALLERIES)) + '&art=' + WORKS[0]['slug'], WORKS[0]),
                      ('collection=' + WORKS[0]['slug'] + '&art=' + WORKS[-1]['slug'], WORKS[-1])])
    with ThreadPoolExecutor(max_workers=3) as pool:
        list(pool.map(lambda case: check(*case), cases))
    print(f'Checked {len(cases)+1+len(GALLERIES)} pages including artworks, galleries and shared collection.')
