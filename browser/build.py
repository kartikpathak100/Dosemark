from pathlib import Path
import base64
import gzip
import hashlib
import json
import mimetypes
import re
import runpy
import subprocess
from runtime import SOURCE, VERSION, get_runtime

root = Path('..')
assets = root / 'public/assets'
dist = Path('dist')
dist.mkdir(parents=True, exist_ok=True)
mimetypes.add_type('font/woff2', '.woff2')
mimetypes.add_type('image/webp', '.webp')
runtime = get_runtime()
Path('runtime.gz').write_bytes(gzip.compress(runtime.read_bytes(), compresslevel=9, mtime=0))
runpy.run_path('prepare.py')

app = json.loads(Path('app.json').read_text())
got_it_btn = '<button type="button" class="btn primary full" data-close>Got it</button>'
account_note = 'Without an account, your guest visit is temporary.'
assert got_it_btn in app['views/layout.php'], 'Missing Got it button in views/layout.php'
assert account_note in app['views/account.php'], 'Missing guest note in views/account.php'
app['views/layout.php'] = app['views/layout.php'].replace(
    got_it_btn,
    '<a data-credits download href="#credits" class="link separated">Credits and licenses</a>\n    ' + got_it_btn,
)
app['views/account.php'] = app['views/account.php'].replace(
    account_note,
    'Clearing site data removes all practice workspaces. Use fictional details only.',
)
assert 'data-credits' in app['views/layout.php']
Path('app.json').write_text(json.dumps(app))

subprocess.run(['node', 'bundle.mjs'], check=True, stdout=subprocess.DEVNULL)

def b64(b):
    return base64.b64encode(b).decode('ascii')

def uri(p):
    return 'data:' + mimetypes.guess_type(str(p))[0] + ';base64,' + b64(p.read_bytes())

def literal(obj):
    return json.dumps(obj, ensure_ascii=True).replace('<', '\\u003c')

def gz(b):
    return gzip.compress(b, compresslevel=7, mtime=0)

def read(p):
    return (assets / p).read_text()

icons = read('icons.svg').replace('id="', 'id="symbol-').replace('<svg ', '<svg hidden aria-hidden="true" width="0" height="0" ', 1)
art = {str(p.relative_to(assets)): uri(p) for p in [assets / 'logo.svg', *sorted((assets / 'images').glob('*'))]}
css = read('style.css')
css = re.sub(r'url\((fonts/[^)]+)\)', lambda m: 'url(' + uri(assets / m.group(1)) + ')', css)
css += """
body{font-size:16px}
footer.wrap{flex-wrap:wrap}
.offline{display:inline-flex;align-items:center;gap:7px;min-height:44px;padding:4px 8px;border-radius:8px;color:var(--deep);font-size:14px;font-weight:650}
.offline:hover{text-decoration:underline}
#main[tabindex="-1"]:focus{outline:none}
.launch{min-height:92vh;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;gap:14px;padding:24px}
.launch p{max-width:38ch;color:#62657b}
.launch .wait{width:166px;height:4px;overflow:hidden;border-radius:8px;background:#e0dafa}
.launch .wait:after{content:'';display:block;width:50%;height:100%;background:var(--purple);border-radius:inherit}
@media(prefers-reduced-motion:no-preference){.launch .wait:after{animation:load 1100ms infinite alternate ease-in-out}}
@keyframes load{to{transform:translateX(100%)}}
"""

licenses = [
    *(root / 'docs/licenses').glob('*'),
    *(assets / 'reader').glob('*.txt'),
    Path('node_modules/@php-wasm/universal/LICENSE'),
    Path('node_modules/ini/LICENSE'),
]
credits = f"""Dosemark browser demo
A local adaptation of the PHP/MySQL classroom project using SQLite and an in-browser runtime.
All practices, medicines, pharmacies and notices are simulated.
PHP {VERSION} uses the Asyncify web build from WordPress Playground pull request 4986.
This pre-release browser build is pinned to the following source and verified by SHA-256.
{SOURCE}
PHP source https://github.com/php/php-src/tree/php-{VERSION}
WordPress Playground runtime and @php-wasm/universal, util, logger, progress and stream-compression 3.1.71
Copyright WordPress contributors. GPL-2.0-or-later.
https://www.npmjs.com/package/@php-wasm/universal/v/3.1.71
The original PHP license is available at https://www.php.net/license/3_01.txt
The following open-source notices cover the included runtime, fonts, icons, label reader and runtime dependencies.
"""
for p in sorted(licenses):
    credits += '\n\n' + str(p).removeprefix('../') + '\n\n' + p.read_text()

# Tesseract 6.0.1's loader reads {code,data} but its initialize action
# expects language codes. Use the language code for that action only.
reader_adapter = """self.addEventListener('message', ({data})=>{
  if (data?.action==='initialize' && Array.isArray(data.payload?.langs)) {
    data.payload.langs=data.payload.langs.map(lang=>typeof lang==='string'?lang:lang.code);
  }
});
"""
data = {
    'engine': gz(Path('engine.js').read_bytes()),
    'runtime': Path('runtime.gz').read_bytes(),
    'reader': gz((reader_adapter + read('reader/tesseract-core-lstm.wasm.js') + '\n;\n' + read('reader/worker.min.js')).encode()),
    'client': gz((assets / 'reader/tesseract.min.js').read_bytes()),
    'english': (assets / 'reader/eng.traineddata.gz').read_bytes(),
}
for name, content in data.items():
    (dist / (name + '.bin')).write_bytes(content)

ui = read('app.js').replace(
    "import { readLabel } from './label.js';",
    read('label.js').replace('export function', 'function'),
)
pwa_start = '// Register the lightweight shell service worker'
pwa_end = "for (const section of all('[data-collection]'))"
assert pwa_start in ui and pwa_end in ui, 'Missing PWA block markers in app.js'
ui = ui[:ui.index(pwa_start)] + ui[ui.index(pwa_end):]

pageshow_block = """    window.addEventListener('pageshow', event => {
        if (event.persisted) refreshFormKey();
    });\n"""
assert pageshow_block in ui, 'Missing pageshow block in app.js'
ui = ui.replace(pageshow_block, '')

ui = ui.replace("document.addEventListener('click'", "document.body.addEventListener('click'")
ui = ui.replace("document.addEventListener('keydown'", "document.body.addEventListener('keydown'")
ui = ui.replace(
    'if (!window.Tesseract) {',
    'const files=await readerFiles();\n            if (!window.Tesseract) {',
).replace("lib.src = '/assets/reader/tesseract.min.js';", 'lib.src = files.lib;')
ui = (
    ui[:ui.index('            const path = location.origin')]
    + """            const reader = await Tesseract.createWorker([{code:'eng',data:files.lang}], 1, {
                workerPath:files.worker, workerBlobURL:false, gzip:false,
"""
    + ui[ui.index("                cacheMethod: 'none',"):]
)
ui = ui.replace('nav a[href="/?page=alerts"]', 'nav a[href="#?page=alerts"]').replace(
    '            link.href = href;',
    "            link.setAttribute('href',href.startsWith('/')?'#'+href.slice(1):href);",
)
offline_check = """        if (navigator.onLine === false) {
            announce('You appear to be offline. Reconnect to check for alerts.', location.href);
            return;
        }\n"""
assert offline_check in ui, 'Missing navigator.onLine guard in app.js'
ui = ui.replace(offline_check, '')
ui = (
    ui[:ui.index('            const response = await fetch')]
    + """            const response=await call({token});
            if(response.status!==200) throw new Error();
            const data=JSON.parse(response.html);
"""
    + ui[ui.index('            if (data.changedSession)'):]
)
ui = (
    ui[:ui.index('    setInterval(checkUpdates, 15000);')]
    + """    const timer=setInterval(checkUpdates,15000);
    document.addEventListener('visibilitychange',checkUpdates);
    cleanup=()=>{
        clearInterval(timer);
        document.removeEventListener('visibilitychange',checkUpdates);
        for(const modal of document.querySelectorAll('dialog[open]'))modal.close();
    };
}
"""
)

js = (
    Path('shell.js')
    .read_text()
    .replace('__ORIGINALUI__', ui)
    .replace('__ART__', literal(art))
    .replace('__ICONS__', literal(icons))
    .replace('__KIT__', literal(b64((assets / 'classroom-kit.pdf').read_bytes())))
    .replace('__CREDITS__', literal(credits))
)
assert '</script' not in js.lower()
assert "fetch('/updates.php" not in js
assert '/sw.js' not in js
Path('demo-check.js').write_text(js)
subprocess.run(['node', '--check', 'demo-check.js'], check=True)
sha = b64(hashlib.sha256(js.encode()).digest())
blocks = '\n'.join(
    f'<script type="application/octet-stream" data-resource id="{k}">@{k}.bin@</script>'
    for k in data
)
html = f"""<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<meta name="referrer" content="no-referrer">
<meta name="theme-color" content="#ffffff">
<meta http-equiv="Content-Security-Policy" content="default-src 'none'; img-src data: blob:; script-src 'sha256-{sha}' blob: 'wasm-unsafe-eval'; style-src 'unsafe-inline'; font-src data:; connect-src 'self' blob: data:; worker-src blob:; base-uri 'none'; form-action 'none'; object-src 'none'">
<title>Dosemark · Classroom demo</title>
<meta name="description" content="Two packets of the same medicine. Which batch was recalled? Try a fictional recall, scan a sample label and find the hand-drawn mark.">
<meta property="og:title" content="Dosemark · Which packet was recalled?">
<meta property="og:description" content="Try a fictional medicine recall in your browser. Compare two batches, scan a sample label and find the right packet. No sign-in required.">
<meta property="og:type" content="website">
<link rel="icon" href="{art['logo.svg']}">
<style>{css}</style>
</head>
<body>
<main class="launch"><img alt="" src="{art['logo.svg']}" width="53" height="53"><h1>Dosemark</h1><div class="wait" aria-hidden="true"></div><p role="status">Opening your practice workspace…</p><noscript>Open this file in a web browser with JavaScript enabled.</noscript></main>
{blocks}
<script>{js}</script>
</body>
</html>
"""
(dist / 'index.html').write_text(html)
for key, content in data.items():
    html = html.replace('@' + key + '.bin@', b64(content))
assert not re.search(r'@[a-z]+\.bin@', html)
Path('Dosemark.html').write_text(html)
print({p.name: p.stat().st_size for p in [*dist.glob('*'), Path('Dosemark.html')]})
