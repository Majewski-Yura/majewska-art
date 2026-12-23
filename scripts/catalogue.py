"""Public page identities shared by the sitemap and IndexNow."""
import json
import re

HOME = 'https://majewska-art.by/'
DATA = 'id="site-data">'


def pages(html):
    data = json.loads(html.split(DATA, 1)[1].split('</script>', 1)[0])
    result = {HOME: data}
    for work in data['works']:
        slug = work['slug']
        if not re.fullmatch('[a-z0-9-]+', slug) or HOME + '?art=' + slug in result:
            raise ValueError(f'Invalid or duplicate artwork slug: {slug}')
        if not re.fullmatch(r'media/work-[0-9a-f]{20}\.(webp|jpg|png)', work['img']):
            raise ValueError(f'Invalid painting image: {slug}')
        result[HOME + '?art=' + slug] = work
    if len(result) < 2:
        raise ValueError('Empty catalogue')
    return result
