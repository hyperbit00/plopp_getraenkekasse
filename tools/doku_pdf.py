#!/usr/bin/env python3
"""Baut aus den drei Anleitungsteilen (docs/01..03) ein PDF.
Aufruf: python3 tools/doku_pdf.py [Ausgabe.pdf]
Braucht pandoc und Google Chrome/Chromium (headless)."""
import os, re, shutil, subprocess, sys, tempfile

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
DOCS = os.path.join(ROOT, 'docs')
TEILE = ['01-Getraenkekasse-installieren.md', '01a-Getraenkekasse-Bildanleitung.md', '02-Terminal-bauen.md', '03-Terminal-installieren.md']
CSS = """
body{font-family:'Segoe UI',Arial,sans-serif;font-size:11pt;line-height:1.45;color:#222;max-width:none}
h1{font-size:20pt;margin-top:0;page-break-before:always} h1:first-of-type{page-break-before:avoid}
h2{font-size:15pt;margin-top:1.4em;border-bottom:1px solid #ccc} h3{font-size:12.5pt}
table{border-collapse:collapse;width:100%;margin:.6em 0;font-size:10pt} th,td{border:1px solid #bbb;padding:4px 6px;vertical-align:top} th{background:#eef}
img{max-width:100%;max-height:300px;height:auto} img[width]{max-height:none;width:30%;margin:0 1%} code{background:#f0f0f4;padding:0 3px;border-radius:3px}
.titel{text-align:center;margin-top:30vh} .titel h1{font-size:30pt;page-break-before:avoid;border:0}
@page{size:A4;margin:16mm}
"""

def chrome():
    for n in ('google-chrome', 'chromium', 'chromium-browser', 'chrome'):
        p = shutil.which(n)
        if p: return p
    sys.exit('Chrome/Chromium nicht gefunden')

GITHUB = 'https://github.com/hyperbit00/plopp_getraenkekasse/blob/main/'

def links_umbiegen(t):
    """Links zwischen den Teilen werden zu Sprüngen im PDF, alle anderen relativen Links (Handbuch, Verkabelung ...) zu GitHub-Adressen.
    Sonst zeigen sie auf Pfade des Build-Rechners und der PDF-Betrachter meldet eine Sicherheitswarnung."""
    h1 = re.findall(r'<h1 id="([^"]+)"', t)          # erste ist der Titel, danach je Teil eine
    ids = {name: h1[i + 1] for i, name in enumerate(TEILE) if i + 1 < len(h1)}
    def fix(m):
        url = m.group(1)
        if re.match(r'(https?:|mailto:|#)', url): return m.group(0)
        datei, _, anker = url.partition('#')
        datei = os.path.basename(datei)
        if datei in ids: return 'href="#%s"' % (anker or ids[datei])
        if anker and datei in ('HANDBUCH.md',): return 'href="%sdocs/%s#%s"' % (GITHUB, datei, anker)
        pfad = os.path.normpath(os.path.join('docs', url.split('#')[0])).replace(os.sep, '/')
        return 'href="%s%s"' % (GITHUB, pfad)
    return re.sub(r'href="([^"]*)"', fix, t)

def main():
    out = os.path.abspath(sys.argv[1] if len(sys.argv) > 1 else os.path.join(ROOT, 'Plopp-Anleitung.pdf'))
    tmp = tempfile.mkdtemp()
    css = os.path.join(tmp, 'a.css'); open(css, 'w', encoding='utf-8').write(CSS)
    titel = os.path.join(tmp, '00.md')
    open(titel, 'w', encoding='utf-8').write('<div class="titel">\n\n# Plopp: Getränkekasse und Terminal\n\nBauanleitung und Installation\n\n</div>\n')
    quellen = [titel] + [os.path.join(DOCS, t) for t in TEILE]
    html = os.path.join(DOCS, '_anleitung_tmp.html')   # im docs-Ordner, damit die Bildpfade (img/...) stimmen
    try:
        subprocess.check_call(['pandoc', '-f', 'gfm', '-t', 'html5', '-s', '--metadata', 'title=Plopp-Anleitung',
                               '--metadata', 'lang=de', '-c', css, '-o', html] + quellen)
        t = open(html, encoding='utf-8').read()
        t = re.sub(r'<header id="title-block-header">.*?</header>', '', t, flags=re.S)
        t = links_umbiegen(t)
        open(html, 'w', encoding='utf-8').write(t)
        subprocess.check_call([chrome(), '--headless=new', '--no-sandbox', '--disable-gpu', '--allow-file-access-from-files',
                               '--no-pdf-header-footer', '--print-to-pdf=' + out, 'file://' + html])
    finally:
        if os.path.exists(html): os.remove(html)
        shutil.rmtree(tmp, ignore_errors=True)
    print('PDF:', out, os.path.getsize(out), 'Bytes')

if __name__ == '__main__':
    main()
