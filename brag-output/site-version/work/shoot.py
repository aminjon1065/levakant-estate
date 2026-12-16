#!/usr/bin/env python3
"""Кадры ролика /brag.
  python3 shoot.py still 10 70 130 …   — отдельные кадры в stills/ и общий лист stills/sheet.jpg
  python3 shoot.py render              — все кадры в frames/%04d.jpg
"""
import os, subprocess, sys, time, json
from playwright.sync_api import sync_playwright
W = os.path.dirname(os.path.abspath(__file__)); PORT = 4620
mode = sys.argv[1]; frames = [int(x) for x in sys.argv[2:]]
srv = subprocess.Popen([sys.executable, os.path.join(W, 'serve.py'), str(PORT)]); time.sleep(1)
RAF = "() => new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r)))"
try:
    with sync_playwright() as pw:
        b = pw.chromium.launch(args=['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist'])
        ctx = b.new_context(viewport={'width': 390, 'height': 694}, device_scale_factor=1080 / 390, is_mobile=True, has_touch=True, reduced_motion='reduce', locale='ru-RU')
        p = ctx.new_page(); errs = []
        p.on('pageerror', lambda e: errs.append(str(e)[:200])); p.on('console', lambda m: m.type == 'error' and errs.append(m.text[:200]))
        p.goto(f'http://127.0.0.1:{PORT}/__brag/comp.html'); t0 = time.time()
        info = p.evaluate("() => B.prepare()"); print('prepare', round(time.time() - t0, 1), 'с', json.dumps(info, ensure_ascii=False)[:600])
        slow = set(p.evaluate("() => B.SLOW")); N = p.evaluate("() => B.N")
        if mode == 'render':
            out = os.path.join(W, 'frames'); os.makedirs(out, exist_ok=True); frames = list(range(N))
        else:
            out = os.path.join(W, 'stills'); os.makedirs(out, exist_ok=True)
        t0 = time.time(); last = -1
        for f in frames:
            # кадры с загрузкой картинок проходим по одному и ждём, даже если сам кадр не снимаем
            for g in sorted(x for x in slow if last < x < f): p.evaluate(f"() => B.seek({g})"); p.evaluate("() => B.settle()"); p.wait_for_timeout(350)
            p.evaluate(f"() => B.seek({f})"); p.evaluate("() => B.settle()"); p.evaluate(RAF)
            if f in slow: p.wait_for_timeout(350)
            p.screenshot(path=os.path.join(out, f'{f:04d}.jpg'), type='jpeg', quality=92); last = f
            if mode == 'render' and f % 40 == 0: print(f, round(time.time() - t0, 1), 'с', flush=True)
        print('кадров', len(frames), round(time.time() - t0, 1), 'с; журнал:', p.evaluate("() => B.log"), 'ошибки:', errs[:4])
        b.close()
finally:
    srv.terminate()
if mode != 'render':
    from PIL import Image
    ims = [Image.open(os.path.join(out, f'{f:04d}.jpg')) for f in frames]; w, h = 270, 480
    sheet = Image.new('RGB', (len(ims) * (w + 6), h), (255, 255, 255))
    for i, im in enumerate(ims): sheet.paste(im.resize((w, h)), (i * (w + 6), 0))
    sheet.save(os.path.join(out, 'sheet.jpg'), quality=85); print(ims[0].size, sheet.size)
