"""Build the local RUB-first lookup from the public sapics user-country data (PDDL 1.0).
Run from the repository root with the directory containing both CSVs and their .sha256 files.
"""
import csv
import hashlib
import ipaddress
from pathlib import Path
import re
import sys

def packed(address):
    ip = ipaddress.ip_address(address)
    if ip.version == 4:
        return ipaddress.IPv6Address('::ffff:' + address).packed
    return ip.packed

def table(directory):
    pairs = []
    for version in [4, 6]:
        path = directory / f'user-country-ipv{version}.csv'
        expected = path.with_suffix('.csv.sha256').read_text().split()[0]
        if hashlib.sha256(path.read_bytes()).hexdigest() != expected:
            raise ValueError(f'Invalid checksum for {path}')
        previous = len(pairs)
        with path.open(newline='', encoding='utf-8') as rows:
            for start, end, code in csv.reader(rows):
                if code == 'RU':
                    pairs.append((packed(start), packed(end)))
        if len(pairs) == previous:
            raise ValueError(f'No IPv{version} ranges')
    pairs.sort()
    last = b''
    for start, end in pairs:
        if start <= last or end < start:
            raise ValueError('Invalid or overlapping country data')
        last = end
    return b''.join(start + end for start, end in pairs)

if __name__ == '__main__':
    data = table(Path(sys.argv[1]))
    key = hashlib.sha256(data).hexdigest()[:20]
    name = f'media/russia-{key}.bin'
    php = Path('index.php')
    updated, changes = re.subn(r'media/russia-[0-9a-f]{20}\.bin', name, php.read_text())
    if changes != 1:
        raise ValueError('Missing or ambiguous country table reference')
    Path(name).write_bytes(data)
    php.write_text(updated)
    print(name, len(data)//32, 'ranges')
