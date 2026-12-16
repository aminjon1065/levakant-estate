# Ролик /brag: как пересобрать

Нужны: Python 3 с `playwright` (и Chromium для него), `numpy`, `scipy`, `Pillow`; `ffmpeg`. Сайт должен быть собран: `npm run build` в корне проекта.

Это версия ролика про сайт (как выбирают квартиру с телефона). Основная версия, про сам дом, лежит уровнем выше, в `brag-output/`.

```
cd brag-output/site-version/work
python3 audio.py            # музыка и звуки → audio/track.wav
python3 shoot.py render     # 640 кадров → frames/0000.jpg … 0639.jpg (около 3 минут)
bash build.sh               # кадры и звук → ../brag.mp4, обложка → ../brag.jpg
```

- `comp.html`, `comp.js` — композиция: три настоящие страницы сайта в iframe, подписи шагов, касания, финальный титр. Расписание сцен и касаний — в начале `comp.js` (`CUT`, `CAPS`, `TAPS`).
- `serve.py` — локальный сервер: сайт из `dist/` в корне, композиция по адресу `/__brag/comp.html`.
- `shoot.py still 128 372 512` — отдельные кадры в `stills/` и общий лист `stills/sheet.jpg`.
- `audio.py` — 90 ударов в минуту, доля = 20 кадров; такты и аккорды расписаны в начале файла.

Тексты финального титра (цена, телефон, адрес) — в `comp.html`, блок `#outro`.
