# Ролик /brag про дом: как пересобрать

Нужны: Python 3 с `playwright` (и Chromium для него), `numpy`, `scipy`, `Pillow`; `ffmpeg`. Сайт должен быть собран (`npm run build` в корне проекта): композиция берёт из `dist/` шрифты и планировки.

```
cd brag-output/work
bash frames-from-clips.sh   # кадры из клипов → fg/s1 … fg/s7 (клипы лежат в levakant-video/estate-9x16/clips)
python3 audio.py            # музыка и звуки → audio/track.wav
python3 shoot.py render     # 640 кадров → frames/0000.jpg … 0639.jpg (около полутора минут)
bash build.sh               # кадры и звук → ../brag.mp4, обложка → ../brag.jpg
```

- `comp.html`, `comp.js` — композиция 1080 × 1920: фон из кадров клипов, титры поверх. Расписание сцен — массив `SC` в начале `comp.js`, тексты — в `comp.html`.
- `shoot.py still 0 100 250` — отдельные кадры в `stills/`; `python3 sheet.py A 0 100 250` склеивает их в лист.
- `audio.py` — 90 ударов в минуту, доля = 20 кадров; такты и аккорды расписаны в начале файла.
- Тексты финала (цена, телефон, адрес) — в `comp.html`, блок `#outro`.
