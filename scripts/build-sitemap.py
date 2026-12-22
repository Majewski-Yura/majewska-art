"""Generate the Hostfly sitemap from the same catalogue that serves the gallery."""
import argparse
import json
from pathlib import Path
import re
from xml.etree import ElementTree as ET

HOME = 'https://majewska-art.by/'

def sitemap(page):
    data = json.loads(page.split('id="site-data">', 1)[1].split('</script>', 1)[0])
    root = ET.Element('urlset', {'xmlns': 'http://www.sitemaps.org/schemas/sitemap/0.9',
                                 'xmlns:image': 'http://www.google.com/schemas/sitemap-image/1.1'})
    ET.SubElement(ET.SubElement(root, 'url'), 'loc').text = HOME
    slugs = set()
    for work in data['works']:
        slug, image = work['slug'], work['img']
        if not re.fullmatch('[a-z0-9-]+', slug) or slug in slugs:
            raise ValueError(f'Invalid or duplicate artwork slug: {slug}')
        if not re.fullmatch(r'media/work-[0-9a-f]{20}\.(webp|jpg|png)', image):
            raise ValueError(f'Invalid painting image: {slug}')
        slugs.add(slug)
        node = ET.SubElement(root, 'url')
        ET.SubElement(node, 'loc').text = HOME + '?art=' + slug
        ET.SubElement(ET.SubElement(node, 'image:image'), 'image:loc').text = HOME + image
    if not slugs:
        raise ValueError('Empty catalogue')
    ET.indent(root, space='  ')
    return ET.tostring(root, encoding='utf-8', xml_declaration=True) + b'\n'

if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--page', type=Path, default=Path('index.html'))
    parser.add_argument('--out', type=Path, default=Path('sitemap.xml'))
    args = parser.parse_args()
    args.out.write_bytes(sitemap(args.page.read_text(encoding='utf-8')))
