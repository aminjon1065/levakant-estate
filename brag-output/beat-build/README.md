# «Дом в такт» — мега-вариант через полный Brag

Вертикальный ролик 1080 × 1920, 30 к/с, 22 с. Сделан по полному процессу Brag (latent-spaces/brag): план → бриф → композиция Hyperframes → `hyperframes check` → `hyperframes render`.

| Файл | Что это |
|---|---|
| `brag.mp4` | готовый ролик со звуком; первым кадром вшита обложка |
| `brag.jpg` | обложка |
| `brag-plan.md` | план: идея, раскадровка, звук |
| `composition-brief.md` | бриф для Hyperframes |
| `share-copy.txt` | текст для публикации и строка с автором музыки |
| `composition/` | композиция Hyperframes: `index.html` (съёмка, сцены, звук) и пять сцен в `compositions/` |
| `work3d/` | съёмка 3D-части: `choreo.js` (хореография этажей и камеры по долям), `shoot3d.py`, `make_comp.py` (собирает композицию из долей трека) |

## Как это устроено

1. **3D-стройка** (0–13 с) снята покадрово с настоящей модели сайта (`dist/3d/lv3d.js`): `work3d/choreo.js` на каждой доле трека роняет этаж, зажигает в нём окна, потом раздвигает дом и захлопывает. Кадры → `composition/assets/video/build3d.mp4`.
2. **Титры и монтаж** — композиция Hyperframes. Все времена берутся из `work3d/beats.json` (доли трека из пресета Brag), положение выносок — из `work3d/anchors.json` (где на кадре стоят этажи).
3. **Звук**: музыка из набора Brag — «Happy Beats / Business Moves vol. 1», Sascha Ende, ende.app, лицензия CC BY 4.0 (при публикации укажите автора: «Музыка: Sascha Ende, ende.app (CC BY 4.0)»). Эффекты — Kenney, CC0.

## Пересобрать

Нужны Node 22+, FFmpeg, Chrome и пакет `hyperframes` (npm, 0.10.39). Тяжёлые видео в `composition/assets/video/` получаются из кадров клипов первого ролика (`levakant-video/estate-9x16/clips`) и 3D-съёмки.

```bash
python3 work3d/make_comp.py                 # index.html и сцены из долей трека
cd composition
npx hyperframes check                       # единственная проверка перед рендером
npx hyperframes render --output ../brag.mp4
```

3D-кадры: собрать сайт (`npm run build`), затем `LIT=0.6 GLOW=1.5 python3 work3d/shoot3d.py render` (нужен Playwright) и склеить кадры в `build3d.mp4`.
