"""Generate the Hostfly sitemap from the same catalogue that serves the gallery."""
import argparse
import json
import re
from datetime import date
from pathlib import Path
import subprocess
from xml.etree import ElementTree as ET

from catalogue import DATA, HOME, pages


def git(*args):
    return subprocess.check_output(['git', *args], cwd=Path(__file__).resolve().parents[1],
                                   encoding='utf-8', stderr=subprocess.DEVNULL)


def modified(current, historical=False):
    """Find the last content change per URL. Never use the build time as a crawl hint."""
    try:
        history = git('log', '--first-parent', '--format=%H %cs', '--', 'index.html')
    except (FileNotFoundError, subprocess.CalledProcessError):
        return {}  # A source archive may have no Git history.
    pending = set(current)
    dates = {}
    newer = None
    for line in history.splitlines():
        revision, when = line.split()
        html = git('show', revision + ':index.html')
        if DATA not in html:
            break
        snapshot = pages(html)
        if historical and newer is None and snapshot != current:
            continue  # Recovery check of a previously deployed catalogue.
        for url in list(pending):
            if snapshot.get(url) != current[url]:
                if newer:
                    dates[url] = newer
                pending.remove(url)
        if not pending:
            break
        newer = when
    return dates


def sitemap(page, historical=False):
    current = pages(page)
    dates = modified(current, historical)
    images = {}
    for url, item in current.items():
        if url.startswith(HOME + '?art='):
            images[url] = [item['img']]
        elif url.startswith(HOME + '?gallery='):
            images[url] = [work['img'] for work in item['works']]
    issue = current[HOME].get('journal', {}).get('source', '')
    if re.fullmatch(r'media/issue-[a-f0-9]{20}\.bin', issue):
        path = Path(__file__).resolve().parents[1] / issue
        for key, post in json.loads(path.read_text(encoding='utf-8')).items():
            room = post['room']
            files = []
            for part in post['body']:
                if part == '@room':
                    files.extend(room.get('renders', []))
                elif part.startswith('@compare '):
                    files.extend(room['variants'][part[9:]].get('renders', []))
            images[HOME + '?article=' + key] = list(dict.fromkeys(files))
    root = ET.Element('urlset', {'xmlns': 'http://www.sitemaps.org/schemas/sitemap/0.9',
                                 'xmlns:image': 'http://www.google.com/schemas/sitemap-image/1.1'})
    for url, item in current.items():
        node = ET.SubElement(root, 'url')
        ET.SubElement(node, 'loc').text = url
        if url in dates:
            ET.SubElement(node, 'lastmod').text = date.fromisoformat(dates[url]).isoformat()
        for image in images.get(url, []):
            ET.SubElement(ET.SubElement(node, 'image:image'), 'image:loc').text = HOME + image
    ET.indent(root, space='  ')
    return ET.tostring(root, encoding='utf-8', xml_declaration=True) + b'\n'


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--page', type=Path, default=Path('index.html'))
    parser.add_argument('--out', type=Path, default=Path('sitemap.xml'))
    args = parser.parse_args()
    args.out.write_bytes(sitemap(args.page.read_text(encoding='utf-8'), args.page != Path('index.html')))
