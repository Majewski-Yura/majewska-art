"""Build the local currency lookup from the public sapics user-country data (PDDL 1.0).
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
                if not re.fullmatch('[A-Z]{2}', code) or code in ('XX', 'ZZ'):
                    continue
                currency = {'RU': b'RUB', 'BY': b'BYN'}.get(code, b'USD')
                first, last = packed(start), packed(end)
                # Merge adjacent ranges with the same currency, never cross a gap.
                if (pairs and pairs[-1][2] == currency and
                        int.from_bytes(first, 'big') == int.from_bytes(pairs[-1][1], 'big') + 1):
                    pairs[-1] = (pairs[-1][0], last, currency)
                else:
                    pairs.append((first, last, currency))
        if len(pairs) == previous:
            raise ValueError(f'No IPv{version} ranges')
    pairs.sort()
    last = b''
    for start, end, currency in pairs:
        if start <= last or end < start:
            raise ValueError('Invalid or overlapping country data')
        last = end
    return b''.join(start + end + currency for start, end, currency in pairs)

if __name__ == '__main__':
    data = table(Path(sys.argv[1]))
    key = hashlib.sha256(data).hexdigest()[:20]
    name = f'media/markets-{key}.bin'
    php = Path('index.php')
    updated, changes = re.subn(r'media/markets-[0-9a-f]{20}\.bin', name, php.read_text())
    if changes != 1:
        raise ValueError('Missing or ambiguous country table reference')
    Path(name).write_bytes(data)
    php.write_text(updated)
    print(name, len(data)//35, 'ranges')
