#!/usr/bin/env python3
"""Светлый фасад и подсветка снизу вверх на всех трёх кадрах первого экрана: день, вечер, ночь.

Что делает:
1. Осветляет сам дом: серые и коричневые участки стены подтягиваются к светлому тону нижних этажей
   (LIGHTEN). Окна, рамы и тёмные обрамления не трогаются, поэтому рисунок фасада остаётся.
2. Вечером и ночью заливает весь фасад ровным светом (FLOOD_*), чтобы дом был светлым и в темноте.
3. Добавляет прожекторы на козырьке с лучами вверх по стене (NIGHT, DUSK, DAY).

Прожекторы стоят на козырьке магазинов, по одному у каждого простенка между окнами второго этажа,
и светят вверх вдоль стены. Свет «проявляет» настоящий цвет стены: он берётся из дневного кадра,
поэтому архитектура не меняется — меняется только освещённость. Днём свет слабее и теплее на вид:
стена и так освещена солнцем.

Исходники без подсветки лежат в assets-src/hero/*.orig.webp, результат пишется в public/img/.
Запуск: python3 scripts/hero-uplight.py   (нужны numpy, Pillow, opencv-python)
Все силы задаются числами ниже; 0 — эффекта нет.
"""
import os
import numpy as np, cv2
from PIL import Image

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
NIGHT, DUSK, DAY = 0.9, 0.75, 0.65   # сила прожекторов ночью, вечером и днём
LIGHTEN = 0.42                   # насколько осветлить серые и коричневые участки стены
FLOOD_NIGHT, FLOOD_DUSK = 0.50, 0.44     # ровная заливка всего фасада светом ночью и вечером
FLOOD_TINT = np.array([1.0, 0.90, 0.76], np.float32)
TINT = np.array([1.0, 0.80, 0.56], np.float32)   # тёплый белый, около 3000 K
Y0 = 1036                        # верх козырька: отсюда свет идёт вверх
X0, X1 = 157, 1654               # границы главного фасада

def load(p): return np.asarray(Image.open(p).convert('RGBA')).astype(np.float32) / 255
lum = lambda I: 0.2126 * I[..., 0] + 0.7152 * I[..., 1] + 0.0722 * I[..., 2]
smooth = lambda a, b, x: np.clip((x - a) / (b - a), 0, 1) ** 2 * (3 - 2 * np.clip((x - a) / (b - a), 0, 1))

day = load(os.path.join(ROOT, 'assets-src/hero/hero-day.orig.webp'))
H, W = day.shape[:2]
R, G, B = day[..., 0], day[..., 1], day[..., 2]
sat = (np.maximum(np.maximum(R, G), B) - np.minimum(np.minimum(R, G), B)) / (np.maximum(np.maximum(R, G), B) + 1e-6)

# простенки второго этажа — светлые участки стены между окнами в полосе над козырьком
frac = ((lum(day) > 0.72) & (sat < 0.22))[880:1030].mean(0)
cols = np.where(frac > 0.85)[0]; piers = []; s = p = cols[0]
for c in list(cols[1:]) + [10 ** 6]:
    if c != p + 1:
        if p - s + 1 >= 8: piers.append([int(s), int(p)])
        s = c
    p = c
merged = [piers[0]]
for a, b in piers[1:]:
    if a - merged[-1][1] < 16: merged[-1][1] = b      # тонкая тень внутри одного простенка
    else: merged.append([a, b])
piers = [(a, b) for a, b in merged if X0 <= (a + b) / 2 <= X1]

yy, xx = np.mgrid[0:H, 0:W].astype(np.float32)
h = Y0 - yy                                           # высота над прожектором, px
up = (h > 0).astype(np.float32)
hh = np.clip(h, 0, None)
# по высоте: яркое пятно у основания, длинный мягкий хвост до верха дома
vert = (0.46 * np.exp(-hh / 150) + 0.32 * np.exp(-hh / 480) + 0.26 * np.exp(-hh / 1500)) * (1 - np.exp(-hh / 9))
beams = np.zeros((H, W), np.float32)
for a, b in piers:
    cx, half = (a + b) / 2, (b - a) / 2
    sig = max(9.0, half * 0.8) + 0.075 * hh           # луч расходится с высотой
    beams += np.exp(-0.5 * ((xx - cx) / sig) ** 2) * (max(9.0, half * 0.8) / sig) ** 0.35
light = up * (vert * np.clip(beams, 0, 1.25) + 0.24 * np.exp(-hh / 700) * (1 - np.exp(-hh / 30)))
# только главный фасад, с мягкими краями; за пределами дома света нет
edge = smooth(X0 - 6, X0 + 14, xx) * (1 - smooth(X1 - 14, X1 + 6, xx))
light *= edge * day[..., 3]
# весь фасад над козырьком (без неба, улицы и соседних домов)
facade = edge * day[..., 3] * smooth(0, 8, hh)

# ── светлый дом: средние тона стены (серые и коричневые участки) подтягиваем к тону светлых простенков ──
L0 = lum(day)
wall = smooth(0.28, 0.42, L0) * (1 - smooth(0.62, 0.78, L0)) * facade   # светлые простенки не трогаем: они уже светлые
cream = day[..., :3][(L0 > 0.80) & (sat < 0.15) & (facade > 0.5)].mean(0); cream = cream / lum(cream)
lifted = np.clip(day[..., :3] * (1 + LIGHTEN * wall[..., None]), 0, 1)
mix = 0.75 * wall[..., None]
day_light = lifted * (1 - mix) + lum(lifted)[..., None] * cream * mix      # и чуть ближе к их оттенку
albedo = np.clip(day_light, 0, 1) ** 0.9

def relight(name, k):
    src = load(os.path.join(ROOT, f'assets-src/hero/hero-{name}.orig.webp'))
    rgb = day_light if name == 'day' else src[..., :3]
    flood = {'night': FLOOD_NIGHT, 'dusk': FLOOD_DUSK}.get(name, 0.0) * facade * (0.82 + 0.18 * np.exp(-hh / 900))
    # уже горящие окна не пересвечиваем; днём окна тёмные, а яркая стена — не окно
    lit = np.zeros((H, W), np.float32) if name == 'day' else smooth(0.50, 0.78, lum(rgb))
    e = np.clip((k * light[..., None] * TINT + flood[..., None] * FLOOD_TINT) * albedo * (1 - 0.85 * lit[..., None]), 0, 1)
    out = 1 - (1 - rgb) * (1 - e)                     # сложение света без жёсткого пересвета
    glow = cv2.GaussianBlur(e, (0, 0), 16)            # лёгкий ореол вокруг освещённой стены
    out = 1 - (1 - out) * (1 - (0.18 if name == 'day' else 0.30) * glow * day[..., 3:4])
    # сами прожекторы: маленькие горячие точки на козырьке
    spots = np.zeros((H, W), np.float32)
    for a, b in piers: cv2.circle(spots, (int(round((a + b) / 2)), Y0 - 3), 3, 1.0, -1, cv2.LINE_AA)
    spots = cv2.GaussianBlur(spots, (0, 0), 2.2) * 2.2 + cv2.GaussianBlur(spots, (0, 0), 9) * 2.5
    out = 1 - (1 - out) * (1 - np.clip(min(k, 1.1) * spots[..., None] * TINT * day[..., 3:4], 0, 1))
    res = np.dstack([np.clip(out, 0, 1), src[..., 3]])
    Image.fromarray((res * 255 + 0.5).astype(np.uint8), 'RGBA').save(os.path.join(ROOT, f'public/img/hero-{name}.webp'), quality=88, method=6)
    return res

if __name__ == '__main__':
    print('простенков с прожекторами:', len(piers), [round((a + b) / 2) for a, b in piers])
    for name, k in (('day', DAY), ('dusk', DUSK), ('night', NIGHT)):
        relight(name, k); print(name, os.path.getsize(os.path.join(ROOT, f'public/img/hero-{name}.webp')), 'байт')
