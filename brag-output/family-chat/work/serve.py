#!/usr/bin/env python3
"""Локальный сервер для сборки ролика «Семейный чат»: сайт из dist/ в корне (шрифты, планировки),
файлы композиции — по /__brag/, кадры клипов — общие с роликом про дом (brag-output/work/fg)."""
import http.server, os, sys, functools
WORK = os.path.dirname(os.path.abspath(__file__))
DIST = os.path.abspath(os.path.join(WORK, '..', '..', '..', 'dist'))
FG = os.path.abspath(os.path.join(WORK, '..', '..', 'work', 'fg'))

class H(http.server.SimpleHTTPRequestHandler):
    def translate_path(self, path):
        p = path.split('?', 1)[0].split('#', 1)[0]
        parts = lambda rest: [s for s in rest.split('/') if s and s not in ('.', '..')]
        if p.startswith('/__brag/fg/'): return os.path.join(FG, *parts(p[len('/__brag/fg/'):]))
        if p.startswith('/__brag/'): return os.path.join(WORK, *parts(p[len('/__brag/'):]))
        return super().translate_path(path)
    def log_message(self, *a): pass

if __name__ == '__main__':
    port = int(sys.argv[1]) if len(sys.argv) > 1 else 4622
    http.server.ThreadingHTTPServer(('127.0.0.1', port), functools.partial(H, directory=DIST)).serve_forever()
