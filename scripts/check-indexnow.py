"""Test change detection and the public-only payload without making network requests."""
from copy import deepcopy
import json
from pathlib import Path
import runpy
import unittest
from unittest.mock import patch

from catalogue import HOME, pages
import indexnow

PAGE = Path('index.html').read_text(encoding='utf-8')
CURRENT = pages(PAGE)
ART, OTHER = list(CURRENT)[1:3]
SITEMAP = runpy.run_path('scripts/build-sitemap.py')


def edit(work):
    data = deepcopy(CURRENT[HOME])
    work(data['works'])
    return PAGE.split('id="site-data">', 1)[0] + 'id="site-data">' + json.dumps(data) + '</script>'


class Notifications(unittest.TestCase):
    def test_selection(self):
        self.assertEqual(indexnow.changed(CURRENT, {}), list(CURRENT))
        self.assertEqual(indexnow.changed(CURRENT, pages(PAGE + '<style></style>')), [])
        galleries = [url for url, page in CURRENT.items() if '?gallery=' in url and
                     CURRENT[ART]['slug'] in page['gallery']['slugs']]
        self.assertTrue(galleries)
        articles = [url for url, page in CURRENT.items() if '?article=' in url and
                    CURRENT[ART]['slug'] in page['illustrations']]
        self.assertTrue(articles)
        for field in ('price', 'story', 'status', 'title', 'shareImage'):
            revised = edit(lambda works: works[0].update({field: 'changed'}))
            expected = [HOME, ART, *galleries]
            if field != 'price':
                expected.extend(articles)
            self.assertEqual(indexnow.changed(pages(revised), CURRENT), expected)
        new = edit(lambda works: works.append(dict(works[0], slug='new-art')))
        self.assertEqual(indexnow.changed(pages(new), CURRENT), [HOME, HOME + '?art=new-art'])
        removed = edit(lambda works: works.pop(0))
        self.assertEqual(indexnow.changed(pages(removed), CURRENT), [HOME, *galleries, *articles])

    def test_editorial_update(self):
        url = next(url for url in CURRENT if '?article=' in url)
        revised = PAGE.replace(CURRENT[url]['article']['intro'], 'Updated text')
        self.assertEqual(indexnow.changed(pages(revised), CURRENT), [HOME, url])

    def test_journal_update(self):
        slug, (revision, _) = next(iter(CURRENT[HOME]['journal']['posts'].items()))
        revised = PAGE.replace(revision, 'a' * 20)
        self.assertEqual(indexnow.changed(pages(revised), CURRENT),
                         [HOME, HOME + '?article=' + slug, HOME + '?journal'])

    def test_lastmod(self):
        revised = edit(lambda works: works[0].update(price='changed'))
        older = edit(lambda works: works.clear() or works.append(dict(CURRENT[ART], slug='old-art')))
        with patch('subprocess.check_output', side_effect=[
                'new 2026-12-24\nold 2026-12-23\nbase 2026-12-22', revised, PAGE, older]):
            dates = SITEMAP['modified'](pages(revised))
        self.assertEqual(dates[HOME], '2026-12-24')
        self.assertEqual(dates[ART], '2026-12-24')
        self.assertEqual(dates[OTHER], '2026-12-23')

    @patch('subprocess.check_output')
    def test_guards(self, request):
        indexnow.submit(CURRENT, [])
        for url in (HOME + '?collection=two', HOME + '?gallery=unknown', HOME + '?utm_source=ig', 'https://example.org/'):
            with self.assertRaises(ValueError):
                indexnow.submit(CURRENT, [url])
        request.assert_not_called()
        request.return_value = b'wrong verification file'
        with self.assertRaises(ValueError):
            indexnow.submit(CURRENT, [HOME])
        self.assertEqual(request.call_count, 1)
        request.side_effect = [indexnow.key_file().read_bytes(), edit(lambda w: w.pop()).encode()]
        with self.assertRaises(ValueError):
            indexnow.submit(CURRENT, [HOME])
        self.assertEqual(request.call_count, 3)

    @patch('subprocess.check_output')
    def test_batch(self, request):
        key = indexnow.key_file()
        for status in (b'200', b'202', b'403'):
            request.reset_mock()
            request.side_effect = [key.read_bytes(), PAGE.encode(), status]
            if status == b'403':
                with self.assertRaises(RuntimeError):
                    indexnow.submit(CURRENT, [HOME, ART])
            else:
                indexnow.submit(CURRENT, [HOME, ART])
            self.assertEqual(request.call_count, 3)
            self.assertEqual(request.call_args.args[0][-1], indexnow.ENDPOINT)
            self.assertEqual(json.loads(request.call_args.kwargs['input']),
                             {'host': 'majewska-art.by', 'urlList': [HOME, ART], 'key': key.stem})


if __name__ == '__main__':
    with patch('builtins.print'):
        unittest.main()
