#!/usr/bin/env python3
"""Кадры 3D-части. python3 shoot3d.py still 30 150 240 …  |  python3 shoot3d.py render [от] [до]"""
import os, subprocess, sys, time, json
from playwright.sync_api import sync_playwright
W = os.path.dirname(os.path.abspath(__file__)); PORT = 4630
mode = sys.argv[1]; args = [int(x) for x in sys.argv[2:]]
TOD = os.environ.get('TOD', 'dusk'); N = 396
srv = subprocess.Popen([sys.executable, os.path.join(W, 'serve.py'), str(PORT)]); time.sleep(1)
try:
    with sync_playwright() as pw:
        b = pw.chromium.launch(args=['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist'])
        p = b.new_context(viewport={'width': 1080, 'height': 1920}, device_scale_factor=1).new_page(); errs = []
        p.on('pageerror', lambda e: errs.append(str(e)[:200])); p.on('console', lambda m: m.type == 'error' and errs.append(m.text[:200]))
        p.goto(f'http://127.0.0.1:{PORT}/__brag/h3d.html'); t0 = time.time()
        info = p.evaluate(f"() => C.prepare('{TOD}')"); print('prepare', round(time.time() - t0, 1), 'с', json.dumps(info)[:700])
        for k in ('LIT', 'GLOW'):
            if os.environ.get(k): p.evaluate(f"() => {{ C.{k.lower()} = {float(os.environ[k])}; }}")
        if mode == 'render':
            frames = list(range(args[0] if args else 0, args[1] if len(args) > 1 else N)); out = os.path.join(W, 'frames')
        else: frames = args; out = os.path.join(W, 'stills')
        os.makedirs(out, exist_ok=True); t0 = time.time()
        if frames[0] > 0: p.evaluate(f"() => C.preroll({frames[0]})"); print('прогон до', frames[0], round(time.time() - t0, 1), 'с', flush=True)
        for f in frames:
            p.evaluate(f"() => C.frame({f})"); p.evaluate("() => new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r)))")
            p.screenshot(path=os.path.join(out, f'{f:04d}.jpg'), type='jpeg', quality=95)
            if f == 300 and mode == 'render': json.dump(p.evaluate('() => C.anchors()'), open(os.path.join(W, 'anchors.json'), 'w'))
            if mode == 'render' and f % 30 == 0: print(f, round(time.time() - t0, 1), 'с', flush=True)
        print('кадров', len(frames), round(time.time() - t0, 1), 'с; ошибки:', errs[:4]); b.close()
finally: srv.terminate()
