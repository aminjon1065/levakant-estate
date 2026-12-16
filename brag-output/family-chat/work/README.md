# Ролик «Семейный чат»: как пересобрать

Нужны: Python 3 с `playwright` (и Chromium для него), `numpy`, `scipy`, `Pillow`; `ffmpeg`. Сайт должен быть собран (`npm run build` в корне проекта): композиция берёт из `dist/` шрифты и планировку.

Кадры клипов общие с роликом про дом: сначала выполните `bash ../../work/frames-from-clips.sh` (они лягут в `brag-output/work/fg`).

```
cd brag-output/family-chat/work
python3 audio.py            # музыка и звуки → audio/track.wav
python3 shoot.py render     # 648 кадров → frames/ (около двух минут)
bash build.sh               # кадры и звук → ../brag.mp4, обложка → ../brag.jpg
```

- `comp.html` — все тексты: сообщения чата, ответы, цена, финал. Имена участников чата выдуманы.
- `comp.js` — расписание сцен (`SC`) и появления сообщений (`POPS`), анимация.
- `shoot.py still 0 120 330` — отдельные кадры в `stills/`; `python3 sheet.py A 0 120 330` склеивает их в лист.
- `audio.py` — 100 ударов в минуту, доля = 18 кадров; такты и аккорды расписаны в файле.
