#!/usr/bin/env python3
"""Build current WordPress install ZIPs without site data or deployment."""
import hashlib
import argparse
import json
from pathlib import Path
import re
import zipfile

ROOT = Path(__file__).resolve().parents[1]
COMPONENTS = [
    ('themes/crolord', 'style.css', 'crolord'),
    ('plugins/crolord-comment-tools', 'crolord-comment-tools.php', 'crolord-comment-tools'),
    ('plugins/crolord-chatgpt', 'crolord-chatgpt.php', 'crolord-chatgpt'),
    ('plugins/crolord-keepsakes', 'crolord-keepsakes.php', 'crolord-keepsakes'),
    ('plugins/crolord-map', 'crolord-map.php', 'crolord-map'),
    ('plugins/crolord-publisher', 'crolord-publisher.php', 'crolord-publisher'),
    ('plugins/roliyal-mcp', 'roliyal-mcp.php', 'roliyal-mcp'),
    ('plugins/crolord-seo', 'crolord-seo.php', 'crolord-seo'),
]


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--output', choices=('dist', 'packages'), default='dist')
    output = ROOT / parser.parse_args().output
    output.mkdir(exist_ok=True)
    receipts = {}
    for relative, entry, slug in COMPONENTS:
        folder = ROOT / relative
        match = re.search(r'^\s*(?:\*\s*)?Version:\s*([^\s]+)', (folder / entry).read_text(), re.M)
        if not match:
            raise ValueError('Missing component version: ' + relative)
        target = output / (slug + '-' + match[1] + '.zip')
        with zipfile.ZipFile(target, 'w', zipfile.ZIP_DEFLATED, compresslevel=9) as archive:
            for path in sorted(folder.rglob('*')):
                if path.is_symlink():
                    raise ValueError('Unexpected symlink: ' + str(path))
                if not path.is_file() or any(part in ('__pycache__', 'node_modules', '.git') for part in path.relative_to(folder).parts) or path.suffix == '.pyc':
                    continue
                relative_path = path.relative_to(folder).as_posix()
                if path.suffix == '.sealed' or path.name in ('api.token', 'master.key', 'wp-config.php'):
                    raise ValueError('Private runtime data must not be packaged: ' + relative_path)
                if slug == 'crolord-publisher' and relative_path.startswith(('protocol/static/douyin/', 'protocol/platforms/douyin/web/')):
                    raise ValueError('Removed device dependency must not be packaged: ' + relative_path)
                info = zipfile.ZipInfo(slug + '/' + relative_path, date_time=(1980, 1, 1, 0, 0, 0))
                info.compress_type = zipfile.ZIP_DEFLATED
                info.create_system = 3
                info.external_attr = (0o100755 if path.suffix == '.sh' else 0o100644) << 16
                archive.writestr(info, path.read_bytes(), compresslevel=9)
        receipts[target.name] = hashlib.sha256(target.read_bytes()).hexdigest()
        print(target.name)
    (output / 'SHA256SUMS.json').write_text(json.dumps(receipts, indent=2) + '\n')


if __name__ == '__main__':
    main()
