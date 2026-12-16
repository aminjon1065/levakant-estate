#!/usr/bin/env python3
"""Кадры ролика «Семейный чат».
  python3 shoot.py still 0 100 250 …   — отдельные кадры в stills/
  python3 shoot.py render              — все кадры в frames/0000.jpg … 0647.jpg
"""
import os, subprocess, sys, time
from playwright.sync_api import sync_playwright
W = os.path.dirname(os.path.abspath(__file__)); PORT = 4622
mode = sys.argv[1]; frames = [int(x) for x in sys.argv[2:]]
srv = subprocess.Popen([sys.executable, os.path.join(W, 'serve.py'), str(PORT)]); time.sleep(1)
RAF = "() => new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r)))"
try:
    with sync_playwright() as pw:
        b = pw.chromium.launch()
        p = b.new_context(viewport={'width': 1080, 'height': 1920}, device_scale_factor=1, locale='ru-RU').new_page(); errs = []
        p.on('pageerror', lambda e: errs.append(str(e)[:200])); p.on('console', lambda m: m.type == 'error' and errs.append(m.text[:200]))
        p.on('requestfailed', lambda r: errs.append('нет файла: ' + r.url[-40:])); p.on('response', lambda r: r.status >= 400 and errs.append(f'{r.status}: ' + r.url[-40:]))
        p.goto(f'http://127.0.0.1:{PORT}/__brag/comp.html'); p.evaluate("() => B.prepare()")
        if mode == 'render': frames = list(range(p.evaluate("() => B.N")))
        out = os.path.join(W, 'frames' if mode == 'render' else 'stills'); os.makedirs(out, exist_ok=True); t0 = time.time()
        for f in frames:
            p.evaluate(f"async () => {{ B.seek({f}); await B.settle(); }}"); p.evaluate(RAF)
            p.screenshot(path=os.path.join(out, f'{f:04d}.jpg'), type='jpeg', quality=93)
            if mode == 'render' and f % 80 == 0: print(f, round(time.time() - t0, 1), 'с', flush=True)
        print('кадров', len(frames), round(time.time() - t0, 1), 'с; ошибки:', errs[:5])
        b.close()
finally:
    srv.terminate()
