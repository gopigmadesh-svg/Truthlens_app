import urllib.request
import re

import urllib.request
import json

req = urllib.request.Request('https://api.github.com/repos/abetlen/llama-cpp-python/releases', headers={'User-Agent': 'Mozilla/5.0'})
try:
    resp = urllib.request.urlopen(req, timeout=10)
    releases = json.loads(resp.read().decode('utf-8'))
    for r in releases:
        assets = [a['name'] for a in r.get('assets', []) if 'cp311' in a['name'] and 'win' in a['name']]
        if assets:
            print(r['tag_name'], assets)
except Exception as e:
    print('Error:', e)
