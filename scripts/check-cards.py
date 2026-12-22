"""Check public metadata without running JavaScript, locally or via the live site."""
import argparse
from concurrent.futures import ThreadPoolExecutor
from decimal import Decimal, ROUND_HALF_UP
from html.parser import HTMLParser
import json
from pathlib import Path
import re
import subprocess
from urllib.parse import unquote

HOME = 'https://majewska-art.by/'
PAGE = Path('index.html').read_text(encoding='utf-8')
WORKS = json.loads(PAGE.split('id="site-data">')[1].split('</script>')[0])['works']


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


def check_fallback_prices(html, russian):
    visible = re.findall(r'≈ ([0-9 ]+) ₽ · ([0-9.,]+) BYN</p></figcaption>' if russian else
                         r'([0-9.,]+) BYN ≈ ([0-9 ]+) ₽</p></figcaption>', html)
    orders = re.findall(r'≈ ([0-9 ]+) ₽ · ([0-9.,]+) BYN\)' if russian else
                        r'([0-9.,]+) BYN ≈ ([0-9 ]+) ₽\)', unquote(html))
    assert len(visible) == len(WORKS) and orders == visible, (orders, visible)
    for pair in visible:
        byn, rub = reversed(pair) if russian else pair
        units = Decimal(byn.replace(',', '.')) * 100 / Decimal('3.6565') / 500
        assert int(rub.replace(' ', '')) == units.quantize(1, rounding=ROUND_HALF_UP) * 500, pair


def check_currency_order():
    # Exercise the actual PHP lookup and both no-JS prices and order URLs.
    for address, russian in [('77.88.8.8', True), ('::ffff:77.88.8.8', True),
                             ('2a02:6b8::feed:ff', True), ('93.125.99.1', False),
                             ('2a02:2208:1::1', False), ('', False)]:
        php = '$_SERVER = ["REMOTE_ADDR"=>$argv[1]]; include "index.php";'
        html = subprocess.check_output(['php', '-n', '-r', php, address]).decode('utf-8')
        assert ('<html lang="ru" data-rub-first>' in html) == russian, address
        check_fallback_prices(html, russian)


def check(query, work):
    if args.url:
        cmd = ['curl', '-fsSL', '--compressed', '--max-time', '25', '--retry', '2',
               '-A', 'MajewskaArt-PreviewCheck/1.0', args.url + ('?' + query if query else '')]
    else:
        cmd = ['php', '-n', '-r', 'parse_str($argv[1], $_GET); include "index.php";', query]
    page = subprocess.check_output(cmd).decode('utf-8')
    portrait_link = query == 'share=angelina'
    if not args.url and not work and not portrait_link:
        assert page == PAGE, query
    if not query:
        check_fallback_prices(page, '<html lang="ru" data-rub-first>' in page)
    head = Head(page).values
    url = HOME + ('?art=' + work['slug'] if work else '')
    image = HOME + (work['shareImage'] if work else 'angelina-majewska-40fdf445.jpg')
    expected = {'og:url': HOME + '?share=angelina' if portrait_link else url, 'canonical': url,
                'og:image': image, 'og:image:secure_url': image, 'twitter:image': image}
    if work:
        expected.update({'og:title': work['title'], 'twitter:title': work['title'],
                         'og:image:width': '1200', 'og:image:height': '630'})
    for key, value in expected.items():
        assert head.get(key) == [value], (query, key, head.get(key), value)


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--url')
    parser.add_argument('--sample', action='store_true')
    args = parser.parse_args()
    if not args.url:
        check_currency_order()
    for field in ('slug', 'shareImage'):
        assert len({w[field] for w in WORKS}) == len(WORKS), field
    for w in WORKS:
        assert Path(w['shareImage']).is_file(), w['slug']
    cases = [('', None), ('share=angelina', None)] + [('art=' + w['slug'], w) for w in (WORKS[:1] if args.sample else WORKS)]
    if not args.sample:
        cases.extend([('utm_source=ig&art=' + WORKS[-1]['slug'], WORKS[-1]),
                      ('share=angelina&art=' + WORKS[0]['slug'], WORKS[0]),
                      ('share=other', None), ('art=unknown-artwork', None), ('art%5B%5D=invalid', None)])
    with ThreadPoolExecutor(max_workers=3) as pool:
        list(pool.map(lambda case: check(*case), cases))
    print(f'Checked {len(cases)} pages including the homepage portrait and artwork previews.')
