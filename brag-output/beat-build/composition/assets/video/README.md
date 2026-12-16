# Видео для композиции

Сами файлы сюда не положены: они тяжёлые (около 120 МБ) и собираются из того, что уже есть.

| Файл | Из чего | Команда |
|---|---|---|
| `build3d.mp4` | 396 кадров 3D-съёмки (`work3d/shoot3d.py render`) | `ffmpeg -framerate 30 -i work3d/frames/%04d.jpg -c:v libx264 -crf 16 -pix_fmt yuv420p -r 30 -g 15 -an build3d.mp4` |
| `night.mp4` | клип `s7-night.mp4` первого ролика (`levakant-video/estate-9x16/clips`), 30 к/с | `ffmpeg -i s7-night.mp4 -vf fps=30,scale=1080:1920 -c:v libx264 -crf 16 -pix_fmt yuv420p -g 15 -an night.mp4` |
| `living.mp4` | клип `s4-…mp4` (гостиная), 30 к/с | то же с `s4` |
| `night-slow.mp4` | вторая половина `night.mp4` в замедлении вдвое | `ffmpeg -ss 2 -i night.mp4 -vf "minterpolate=fps=60:mi_mode=mci:mc_mode=aobmc:me_mode=bidir:vsbmc=1,setpts=2*PTS,fps=30" -frames:v 96 -c:v libx264 -crf 16 -pix_fmt yuv420p -g 15 -an night-slow.mp4` |
