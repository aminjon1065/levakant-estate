#!/usr/bin/env python3
"""Настоящая карта вокруг дома: улицы и контуры зданий из OpenStreetMap → данные для 3D-сцены.

Исходные данные лежат в assets-src/osm/ (выгрузка Overpass API, © участники OpenStreetMap, лицензия ODbL):
  highways.json — улицы, buildings.json — контуры зданий.

  python3 scripts/real-town.py

Пишет: assets-src/real-plan.jpg — схема 400 × 400 м (улицы, здания, деревья), src/data/town3d.json — здания,
src/data/trees3d.json — деревья [x, z, радиус кроны, …].

Схема — основа для аэроснимка: по ней нарисован public/3d/ground.webp (тот же кадр: 400 × 400 м, дом в центре,
верх картинки — сторона двора). Здания и деревья в 3D стоят ровно там, где они на схеме и на снимке.
Координаты — метры от центра дома: x вдоль ул. Н. Абдуллоева, z от двора к улице.
Нужны: pip install opencv-python numpy. После изменений: npm run build
"""
import json, math, os, sys
import cv2, numpy as np

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
OSM = os.path.join(ROOT, 'assets-src', 'osm')
H = 200.0                                   # половина кадра, м (groundHalf в Model3D.astro)
S = 2048
ROAD_H, ROAD_V = 29.5, -34.35               # оси улиц в модели: ул. Н. Абдуллоева (вдоль x) и боковая улица (вдоль z)
N_ST, E_ST = -86.3, 194.0                   # северная и восточная улицы квартала (ул. И. Сомони — следующая к югу, z ≈ 108,5)
AXIS_WAYS = {581489277, 581489273}          # ул. Н. Абдуллоева и боковая улица в OpenStreetMap: рисуем их по осям модели
PLOT = (-31.0, -41.0, 29.5, 26.0)           # участок дома: x0, z0, x1, z1
HOUSE = (-23.6, -13.8, 23.4, 13.4)          # сам дом
NEIGHBOUR = (56.8, 4.0, 92.4, 18.0)         # соседнее здание из модели архитектора (синяя крыша)
BAZAAR = (-24.0, 119.0, 89.5, 176.5)        # территория рынка за ул. И. Сомони, чуть отодвинута от тротуаров

# Привязка: перекрёсток ул. Н. Абдуллоева и боковой улицы — 37.869204° с. ш., 68.917848° в. д.; в модели это точка
# (ROAD_V, ROAD_H), дом стоит на северо-восточном углу. Ось x модели идёт по азимуту 64,6° — вдоль ул. Н. Абдуллоева.
# Проверка: точка участка от заказчика (37.869458, 68.917961) попадает внутрь контура дома: x ≈ −13, z ≈ +8.
LAT0, LON0 = 37.869, 68.918
KX, KY = 111320 * math.cos(math.radians(LAT0)), 110540
CROSS = (-13.34, 22.54)                     # перекрёсток: метры на восток и на север от (LAT0, LON0)
AZ = 64.59
BX = (math.sin(math.radians(AZ)), math.cos(math.radians(AZ)))
BN = (math.sin(math.radians(AZ - 90)), math.cos(math.radians(AZ - 90)))
C = (CROSS[0] - ROAD_V * BX[0] + ROAD_H * BN[0], CROSS[1] - ROAD_V * BX[1] + ROAD_H * BN[1])   # центр дома


def to_model(lat, lon):
    e = (lon - LON0) * KX - C[0]; n = (lat - LAT0) * KY - C[1]
    return (e * BX[0] + n * BX[1], -(e * BN[0] + n * BN[1]))


def load():
    hw = [e for e in json.load(open(os.path.join(OSM, 'highways.json')))['elements'] if e['type'] == 'way']
    bd = [e for e in json.load(open(os.path.join(OSM, 'buildings.json')))['elements'] if e['type'] == 'way']
    roads = [(w['tags'].get('highway'), w['id'], [to_model(g['lat'], g['lon']) for g in w['geometry']]) for w in hw]
    blds = [(w['tags'], [to_model(g['lat'], g['lon']) for g in w['geometry']]) for w in bd]
    return roads, blds


def area(p): return sum(p[i][0] * p[(i + 1) % len(p)][1] - p[(i + 1) % len(p)][0] * p[i][1] for i in range(len(p))) / 2


def clip(poly, a, b, c):
    """часть многоугольника, где a·x + b·z ≤ c"""
    out = []
    for i in range(len(poly)):
        p, q = poly[i], poly[(i + 1) % len(poly)]
        dp, dq = a * p[0] + b * p[1] - c, a * q[0] + b * q[1] - c
        if dp <= 0: out.append(p)
        if (dp < 0 < dq) or (dq < 0 < dp):
            t = dp / (dp - dq); out.append((p[0] + (q[0] - p[0]) * t, p[1] + (q[1] - p[1]) * t))
    return out


def town():
    roads, blds = load(); blocks = []
    for t, p in blds:
        p = p[:-1] if p[0] == p[-1] else p
        cx = sum(q[0] for q in p) / len(p); cz = sum(q[1] for q in p) / len(p)
        if abs(cx) > 215 or abs(cz) > 215: continue
        if t.get('amenity') == 'marketplace': continue                       # рынок — отдельно, рядами
        if PLOT[0] < cx < PLOT[2] and PLOT[1] < cz < PLOT[3]: continue       # на участке дома: прежняя застройка
        if NEIGHBOUR[0] - 6 < cx < NEIGHBOUR[2] + 14 and NEIGHBOUR[1] - 4 < cz < NEIGHBOUR[3] + 2: continue   # соседнее здание — оно есть в модели архитектора
        if BAZAAR[0] < cx < BAZAAR[2] and BAZAAR[1] < cz < BAZAAR[3]: continue                             # постройки внутри рынка — вместо них ряды
        A = abs(area(p)); kind = t.get('building'); lv = t.get('building:levels')
        levels = int(lv) if lv and lv.isdigit() else (4 if kind == 'apartments' else 2 if A > 300 else 1)
        for a, b in ((1, 0), (-1, 0), (0, 1), (0, -1)): p = clip(p, a, b, H - 1)
        if len(p) < 3 or abs(area(p)) < 30: continue
        if min(max(q[0] for q in p) - min(q[0] for q in p), max(q[1] for q in p) - min(q[1] for q in p)) < 5: continue   # обрезок у края кадра
        if area(p) < 0: p = p[::-1]
        blocks.append({'p': [[round(x, 1), round(z, 1)] for x, z in p], 'lv': levels, 'k': 'apt' if levels >= 3 else 'low'})
    # рынок: ряды длинных навесов с проходами
    rows = []; z = BAZAAR[1] + 0.5
    while z + 8 <= BAZAAR[3]:
        rows += [(BAZAAR[0], z, 27.0, z + 8.0), (33.0, z, BAZAAR[2], z + 8.0)]; z += 13.0
    for x0, z0, x1, z1 in rows:
        blocks.append({'p': [[x0, z0], [x1, z0], [x1, z1], [x0, z1]], 'lv': 1, 'k': 'shed'})
    # в соседних (зеркальных) плитках снимка на месте дома и соседнего здания стоят обычные дома
    for (x0, z0, x1, z1), lv in ((HOUSE, 9), (NEIGHBOUR, 3)):
        blocks.append({'p': [[x0, z0], [x1, z0], [x1, z1], [x0, z1]], 'lv': lv, 'k': 'apt', 'far': 1})
    return roads, blocks


px = lambda p: (int(round((p[0] / H * 0.5 + 0.5) * S)), int(round((p[1] / H * 0.5 + 0.5) * S)))
w2 = lambda m: max(2, int(round(m / (2 * H) * S)))
WIDTH = {'primary': 11, 'primary_link': 8, 'tertiary': 9, 'unclassified': 7, 'residential': 7, 'living_street': 7, 'service': 4.5}


def road_lines(roads):
    """оси улиц в кадре: [(ломаная, ширина)]"""
    out = []
    for kind, way, pts in roads:
        if kind not in WIDTH or way in AXIS_WAYS: continue
        out.append((pts, WIDTH[kind]))
    # по осям модели: ул. Н. Абдуллоева через весь кадр, боковая улица от северной улицы до края кадра (дальше она идёт к ул. Борбад);
    # северная улица доведена до края кадра (6 м) — по ней машины уезжают из сцены
    return out + [([(-H, ROAD_H), (H, ROAD_H)], 8.0), ([(ROAD_V, N_ST), (ROAD_V, H)], 8.0), ([(E_ST, N_ST), (H, N_ST)], 7.0)]


def draw_roads(im, roads, col, grow=0.0):
    for pts, w in road_lines(roads):
        cv2.polylines(im, [np.array([px(p) for p in pts], np.int32)], False, col, w2(w + grow), cv2.LINE_AA)


def plant(roads, blocks):
    """деревья: ряды вдоль улиц и группы во дворах — не на зданиях, проездах, рынке и участке дома"""
    rnd = np.random.RandomState(7); k = lambda m: max(3, int(round(m / (2 * H) * S)) | 1)
    no = np.zeros((S, S), np.uint8)
    for b in blocks:
        if not b.get('far'): cv2.fillPoly(no, [np.array([px(q) for q in b['p']], np.int32)], 255)
    no = cv2.dilate(no, np.ones((k(7.0), k(7.0)), np.uint8))
    rd = np.zeros((S, S, 3), np.uint8); draw_roads(rd, roads, (255, 255, 255), 5.0); no |= rd[:, :, 0]
    for x0, z0, x1, z1 in (BAZAAR, (PLOT[0] - 3, PLOT[1] - 3, PLOT[2] + 3, PLOT[3] + 3), (NEIGHBOUR[0] - 4, NEIGHBOUR[1] - 4, NEIGHBOUR[2] + 4, NEIGHBOUR[3] + 4)):
        cv2.rectangle(no, px((x0, z0)), px((x1, z1)), 255, -1)
    trees = []
    def ok(x, z, d):
        if abs(x) > H - 3 or abs(z) > H - 3: return False
        u, v = px((x, z))
        return not no[v, u] and all((x - t[0]) ** 2 + (z - t[1]) ** 2 > d * d for t in trees)
    for pts, w in road_lines(roads):                                  # ряды вдоль улиц
        for (ax, az), (bx, bz) in zip(pts, pts[1:]):
            L = math.hypot(bx - ax, bz - az)
            if L < 1: continue
            dx, dz = (bx - ax) / L, (bz - az) / L; t = rnd.uniform(2, 9)
            while t < L:
                for side in (1, -1):
                    off = w / 2 + 3.6 + rnd.uniform(-0.4, 0.6); x = ax + dx * t - dz * off * side + rnd.uniform(-0.8, 0.8); z = az + dz * t + dx * off * side + rnd.uniform(-0.8, 0.8)
                    if rnd.rand() < 0.66 and ok(x, z, 6.0): trees.append((x, z, rnd.uniform(2.4, 3.6)))
                t += rnd.uniform(8.5, 11.5)
    ph = rnd.uniform(0, 6.28, 6)
    for _ in range(9000):                                             # группы во дворах
        x, z = rnd.uniform(-H, H, 2)
        f = math.sin(x / 31 + ph[0]) * math.sin(z / 27 + ph[1]) + 0.6 * math.sin((x + z) / 19 + ph[2]) * math.sin((x - z) / 23 + ph[3])
        if f > 0.12 and rnd.rand() < 0.3 + 0.4 * f and ok(x, z, 7.4): trees.append((x, z, rnd.uniform(2.2, 4.3)))
    # в больших пустых дворах — площадки и вытоптанные поляны (чтобы на схеме не оставалось «ничьих» мест)
    busy = no.copy()
    for x, z, r in trees: cv2.circle(busy, px((x, z)), w2(r + 2.0), 255, -1)
    yards = []
    for i in range(18):
        dt = cv2.distanceTransform(255 - busy, cv2.DIST_L2, 5) * (2 * H / S); dt[:k(8), :] = dt[-k(8):, :] = 0; dt[:, :k(8)] = dt[:, -k(8):] = 0
        _, d, _, at = cv2.minMaxLoc(dt)
        if d < 10.5: break
        x, z = (at[0] / S - 0.5) * 2 * H, (at[1] / S - 0.5) * 2 * H; kind = ('bare', 'play', 'bare', 'court', 'bare', 'play')[i % 6]
        yards.append((x, z, min(d, 17.0), kind)); cv2.circle(busy, at, w2(min(d, 17.0) + 9), 255, -1)
    return trees, yards


def plan():
    roads, blocks = town(); trees, yards = plant(roads, blocks)
    im = np.full((S, S, 3), (196, 228, 214), np.uint8)   # дворы — бледно-зелёным: «здесь зданий нет»
    for x, z, d, kind in yards:
        if kind == 'play': cv2.ellipse(im, px((x, z)), (w2(d * 0.55), w2(d * 0.45)), 0, 0, 360, (150, 205, 226), -1, cv2.LINE_AA)                   # детская площадка — песочная
        elif kind == 'court':                                                                                                                     # мини-футбольное поле
            a, b = px((x - d * 0.66, z - d * 0.4)), px((x + d * 0.66, z + d * 0.4))
            cv2.rectangle(im, a, b, (96, 168, 112), -1); cv2.rectangle(im, a, b, (240, 240, 240), 2)
            cv2.line(im, ((a[0] + b[0]) // 2, a[1]), ((a[0] + b[0]) // 2, b[1]), (240, 240, 240), 2); cv2.circle(im, px((x, z)), w2(2.2), (240, 240, 240), 2)
        else: cv2.ellipse(im, px((x, z)), (w2(d * 0.7), w2(d * 0.5)), 20, 0, 360, (168, 200, 214), -1, cv2.LINE_AA)                                    # вытоптанная поляна
    for x, z, r in trees: cv2.circle(im, px((x, z)), w2(r), (58, 104, 62), -1, cv2.LINE_AA)
    draw_roads(im, roads, (64, 52, 47))
    col = {'apt': (126, 134, 140), 'low': (140, 150, 168), 'shed': (150, 128, 110)}
    for b in blocks:
        if not b.get('far'): cv2.fillPoly(im, [np.array([px(q) for q in b['p']], np.int32)], col[b['k']], cv2.LINE_AA)
    # поверх — вид модели сверху в том же кадре (в консоли браузера: stage.snapTop(200, 1800)): проезды, парковка, крыша дома
    top = os.path.join(ROOT, 'assets-src', 'model-top-400m.png')
    if os.path.exists(top):
        t = cv2.resize(cv2.imread(top), (S, S), interpolation=cv2.INTER_AREA)
        m = np.abs(t.astype(int) - np.array((224, 216, 213))).sum(axis=2) > 40; im[m] = t[m]
    cv2.imwrite(os.path.join(ROOT, 'assets-src', 'real-plan.jpg'), im, [cv2.IMWRITE_JPEG_QUALITY, 93])
    json.dump(blocks, open(os.path.join(ROOT, 'src', 'data', 'town3d.json'), 'w'), separators=(',', ':'))
    flat = []
    for x, z, r in trees: flat += [round(x, 1), round(z, 1), round(r, 1)]
    json.dump(flat, open(os.path.join(ROOT, 'src', 'data', 'trees3d.json'), 'w'), separators=(',', ':'))
    print(f'Зданий: {len(blocks)} → src/data/town3d.json; деревьев: {len(trees)} → src/data/trees3d.json; схема → assets-src/real-plan.jpg')


plan()
