#!/usr/bin/env python3
"""Локальный сервер для сборки ролика: сайт из dist/ в корне, файлы композиции — по /__brag/."""
import http.server, os, sys, functools
WORK = os.path.dirname(os.path.abspath(__file__))
DIST = os.path.abspath(os.path.join(WORK, '..', '..', '..', 'dist'))

class H(http.server.SimpleHTTPRequestHandler):
    def translate_path(self, path):
        p = path.split('?', 1)[0].split('#', 1)[0]
        if p.startswith('/__brag/'):
            return os.path.join(WORK, *[s for s in p[len('/__brag/'):].split('/') if s and s not in ('.', '..')])
        return super().translate_path(path)
    def end_headers(self):
        if self.path.startswith('/__brag/'): self.send_header('Cache-Control', 'no-store')
        super().end_headers()
    def log_message(self, *a): pass

if __name__ == '__main__':
    port = int(sys.argv[1]) if len(sys.argv) > 1 else 4620
    http.server.ThreadingHTTPServer(('127.0.0.1', port), functools.partial(H, directory=DIST)).serve_forever()
