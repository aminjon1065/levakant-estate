#!/usr/bin/env python3
"""Машины для 3D-сцены из набора «PSX Style Cars» (GGBotNet, CC0): public/3d/cars.json + public/3d/cars.png.

Запуск из корня проекта:  python3 scripts/make-cars.py assets-src/psx-style-cars
Нужны: pip install pillow numpy
"""
import json, sys, os, colorsys
import numpy as np
from PIL import Image

SRC = sys.argv[1] if len(sys.argv) > 1 else "assets-src/psx-style-cars"
OUT = sys.argv[2] if len(sys.argv) > 2 else 'public/3d'
# модель, длина в метрах, варианты окраски: файл текстуры или (файл-основа, новый цвет кузова)
CARS = [
    ('wagon', 'Car 01/Car.obj', 4.55, ['Car 01/car_gray.png', 'Car 01/car_blue.png', ('Car 01/car_red.png', (0.90, 0.90, 0.91)), 'Car 01/car.png']),
    ('saloon', 'Car 02/Car2.obj', 4.5, ['Car 02/car2.png', 'Car 02/car2_black.png', ('Car 02/car2_red.png', (0.91, 0.91, 0.92)), ('Car 02/car2_red.png', (0.62, 0.64, 0.66))]),
    ('hatch', 'Car 03/Car3.obj', 3.9, [('Car 03/car3_red.png', (0.90, 0.90, 0.91)), 'Car 03/car3_red.png', 'Car 03/car3.png', ('Car 03/car3_red.png', (0.20, 0.22, 0.25))]),
    ('minivan', 'Car 04/Car4.obj', 4.6, ['Car 04/car4_lightgrey.png', 'Car 04/car4_grey.png', 'Car 04/car4.png']),
    ('sedan', 'Car 05/Car5.obj', 4.75, ['Car 05/car5_grey.png', ('Car 05/car5.png', (0.90, 0.90, 0.91)), 'Car 05/car5_green.png', 'Car 05/car5_taxi.png']),
    ('van', 'Car 08/Car8.obj', 5.5, ['Car 08/Car8.png', 'Car 08/Car8_grey.png']),
]

def parse(path):
    v, vt, tris = [], [], []
    for line in open(path, errors='ignore'):
        p = line.split()
        if not p: continue
        if p[0] == 'v': v.append([float(x) for x in p[1:4]])
        elif p[0] == 'vt': vt.append([float(x) for x in p[1:3]])
        elif p[0] == 'f':
            idx = [tuple(int(a) if a else 0 for a in (q.split('/') + ['', ''])[:2]) for q in p[1:]]
            for i in range(1, len(idx) - 1): tris.append((idx[0], idx[i], idx[i + 1]))
    return np.array(v), np.array(vt), tris

def repaint(im, rgb):
    """Перекрасить кузов: пиксели цвета кузова (самый частый насыщенный оттенок) → новый цвет с той же светотенью."""
    a = np.asarray(im.convert('RGB')).astype(np.float32) / 255
    hsv = np.array([colorsys.rgb_to_hsv(*px) for px in a.reshape(-1, 3)]).reshape(a.shape)
    sat = hsv[..., 1] > 0.28
    hist, edges = np.histogram(hsv[..., 0][sat], bins=36, range=(0, 1)); h0 = (edges[hist.argmax()] + edges[hist.argmax() + 1]) / 2
    dh = np.abs(hsv[..., 0] - h0); dh = np.minimum(dh, 1 - dh)
    paint = sat & (dh < 0.07) & (hsv[..., 2] > 0.12)
    ref = np.median(hsv[..., 2][paint]); shade = np.clip(hsv[..., 2] / ref, 0.25, 1.35)
    out = a.copy(); out[paint] = np.clip(np.array(rgb)[None, :] * shade[paint][:, None], 0, 1)
    return Image.fromarray((out * 255).astype(np.uint8))

tiles, cars = [], []
for name, obj, length, variants in CARS:
    v, vt, tris = parse(os.path.join(SRC, obj))
    v = v - [(v[:, 0].min() + v[:, 0].max()) / 2, v[:, 1].min(), (v[:, 2].min() + v[:, 2].max()) / 2]
    tex0 = variants[0] if isinstance(variants[0], str) else variants[0][0]
    T = np.asarray(Image.open(os.path.join(SRC, tex0)).convert('RGB')).astype(np.float32)
    # где перед: у задних фонарей больше красного. Смотрим цвет текстуры на гранях у обоих торцов.
    def redness(sign):
        zs = v[:, 2] * sign; lim = zs.max() * 0.93; acc = []
        for t in tris:
            if all(zs[i[0] - 1] > lim for i in t):
                uv = np.mean([vt[i[1] - 1] for i in t], axis=0); px = T[int((1 - uv[1]) * (T.shape[0] - 1)) % T.shape[0], int(uv[0] * (T.shape[1] - 1)) % T.shape[1]]
                acc.append(px[0] - (px[1] + px[2]) / 2)
        return np.mean(acc) if acc else 0
    front = 1 if redness(1) < redness(-1) else -1
    s = length / (v[:, 2].max() - v[:, 2].min()); sx = s * min(1.0, 1.92 / ((v[:, 0].max() - v[:, 0].min()) * s))
    pos, uv = [], []
    for t in tris:
        for i in t:  # разворот носом вперёд — это поворот, обход граней не меняется
            x, y, z = v[i[0] - 1]
            # в сцене машина смотрит вдоль +X, ширина по Z
            pos += [round(float(z * front * s), 3), round(float(y * s), 3), round(float(-x * front * sx), 3)]
            uv += [round(float(vt[i[1] - 1][0]), 4), round(float(vt[i[1] - 1][1]), 4)]
    ids = []
    for var in variants:
        im = Image.open(os.path.join(SRC, var)).convert('RGB') if isinstance(var, str) else repaint(Image.open(os.path.join(SRC, var[0])), var[1])
        ids.append(len(tiles)); tiles.append(im.resize((128, 128), Image.NEAREST))
    P = np.array(pos).reshape(-1, 3)
    cars.append({'k': name, 'len': round(float(P[:, 0].max() - P[:, 0].min()), 2), 'wid': round(float(P[:, 2].max() - P[:, 2].min()), 2), 'hgt': round(float(P[:, 1].max()), 2), 'tiles': ids, 'pos': pos, 'uv': uv})
    print(name, 'tris', len(tris), 'front', front, 'L×W×H', cars[-1]['len'], cars[-1]['wid'], cars[-1]['hgt'])

cols = 6; rows = (len(tiles) + cols - 1) // cols
atlas = Image.new('RGB', (cols * 128, rows * 128), (0, 0, 0))
for i, t in enumerate(tiles): atlas.paste(t, ((i % cols) * 128, (i // cols) * 128))
os.makedirs(OUT, exist_ok=True)
atlas.save(os.path.join(OUT, 'cars.png'), optimize=True)
json.dump({'tile': 128, 'cols': cols, 'rows': rows, 'credit': 'PSX Style Cars by GGBotNet, CC0', 'cars': cars}, open(os.path.join(OUT, 'cars.json'), 'w'), separators=(',', ':'))
print('tiles', len(tiles), 'atlas', atlas.size, os.path.getsize(os.path.join(OUT, 'cars.png')), 'json', os.path.getsize(os.path.join(OUT, 'cars.json')))
