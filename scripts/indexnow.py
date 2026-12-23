"""Notify participating search engines about the verified public catalogue."""
import argparse
import json
from pathlib import Path
import re
import subprocess
from urllib.parse import urlsplit

from catalogue import HOME, pages

ENDPOINT = 'https://api.indexnow.org/indexnow'
ROOT = Path(__file__).resolve().parents[1]


def key_file():
    # IndexNow uses a public, domain-specific verification file, not a login token.
    files = [p for p in ROOT.glob('*.txt') if re.fullmatch('[a-f0-9]{32}', p.stem)]
    if len(files) != 1 or files[0].read_bytes() != files[0].stem.encode('ascii'):
        raise ValueError('Expected one IndexNow key file containing exactly its key')
    return files[0]


def changed(current, previous):
    return [url for url, item in current.items() if item != previous.get(url)]


def public_file(url):
    return subprocess.check_output(['curl', '--silent', '--show-error', '--fail', '--compressed',
                                    '--retry', '2', '--max-time', '25', url])


def submit(current, urls):
    if not urls:
        print('No catalogue changes. Skipping IndexNow.')
        return
    if len(urls) > 10000 or not set(urls) <= current.keys():
        raise ValueError('Only current public catalogue URLs may be submitted')
    key = key_file()
    if public_file(HOME + key.name) != key.read_bytes():
        raise ValueError('Published key differs from the local key')
    if pages(public_file(HOME).decode()) != current:
        raise ValueError('Published catalogue differs from this revision')
    payload = {'host': urlsplit(HOME).hostname, 'key': key.stem, 'urlList': urls}
    # One batch to the shared endpoint. Never automatically repeat a timed-out POST.
    code = subprocess.check_output([
        'curl', '--silent', '--show-error', '--max-time', '45', '--output', '/dev/null',
        '--write-out', '%{http_code}', '--header', 'Content-Type: application/json; charset=utf-8',
        '--data-binary', '@-', ENDPOINT
    ], input=json.dumps(payload).encode()).decode()
    print(f'IndexNow HTTP {code} for {len(urls)} URLs')
    if code == '202':
        print('URLs received. Key validation is pending.')
    elif code != '200':
        raise RuntimeError(f'IndexNow submission failed with HTTP {code}')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    source = parser.add_mutually_exclusive_group(required=True)
    source.add_argument('--key-file', action='store_true')
    source.add_argument('--previous', type=Path, help='Previously published index.html')
    source.add_argument('--all', action='store_true', help='First submission only')
    source.add_argument('--only', nargs='+', help='Retry specific public URLs')
    parser.add_argument('--submit', action='store_true', help='Verify the live site and send the batch')
    args = parser.parse_args()
    if args.key_file:
        print(key_file().name)
        return
    current = pages((ROOT / 'index.html').read_text(encoding='utf-8'))
    if args.only:
        urls = list(dict.fromkeys(args.only))
        if not set(urls) <= current.keys():
            parser.error('Unknown URL')
    else:
        previous = pages(args.previous.read_text(encoding='utf-8')) if args.previous else {}
        urls = changed(current, previous)
    for url in urls:
        print(url, flush=True)
    if args.submit:
        submit(current, urls)
    else:
        print(f'Dry run. {len(urls)} URLs. Nothing sent.')


if __name__ == '__main__':
    main()
