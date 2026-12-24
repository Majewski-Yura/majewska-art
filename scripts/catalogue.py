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
        item = work
        if data.get('productCategory') and work.get('status') == 'in' and work.get('price'):
            item = dict(work, productCategory=data['productCategory'])
        result[HOME + '?art=' + slug] = item
    if len(result) < 2:
        raise ValueError('Empty catalogue')
    # Only editorial lists have public URLs. Visitor selections never enter this map.
    by_slug = {w['slug']: w for w in data['works']}
    for key, gallery in data.get('galleries', {}).items():
        if not re.fullmatch('[a-z0-9-]+', key):
            raise ValueError(f'Invalid gallery slug: {key}')
        members = [by_slug[s] for s in gallery['slugs'] if s in by_slug]
        if members:
            result[HOME + '?gallery=' + key] = {'gallery': gallery, 'works': members}
    fields = ('title', 'w', 'h', 'shape', 'img', 'wallImg', 'story', 'status', 'shareImage')
    for key, article in data.get('articles', {}).items():
        if not re.fullmatch('[a-z0-9-]+', key):
            raise ValueError(f'Invalid article slug: {key}')
        slugs = {opt[0] for opt in article['options']}
        if 'cover' in article:
            slugs.add(article['cover']['slug'])
        slugs.update(photo['slug'] for photo in article.get('photos', {}).values())
        slugs.update(slug for _, text in article['body'] for slug in re.findall(r'\[([a-z0-9-]+)\]', text))
        result[HOME + '?article=' + key] = {
            'article': article,
            'illustrations': {s: {k: by_slug[s].get(k) for k in fields} for s in slugs if s in by_slug},
        }
    if data.get('journal'):
        posts = data['journal']['posts']
        for key, (revision, slugs) in posts.items():
            url = HOME + '?article=' + key
            if not re.fullmatch('[a-z0-9-]+', key) or url in result:
                raise ValueError(f'Invalid or duplicate article slug: {key}')
            result[url] = {
                'revision': revision,
                'illustrations': {s: {k: by_slug[s].get(k) for k in fields} for s in slugs if s in by_slug},
            }
        result[HOME + '?journal'] = {'posts': posts, 'legacy': list(data.get('articles', {}))}
    return result
