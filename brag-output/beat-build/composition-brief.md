# Hyperframes Composition Brief: Retan Plaza — «Дом в такт»

## Objective
Короткий рекламный ролик жилого дома Retan Plaza для соцсетей: дом «строится» в такт музыке за шесть секунд, раскрывается по этажам и превращается в настоящий.

## Output
- Composition directory: `brag-output/beat-build/composition/`
- Rendered video: `brag-output/beat-build/brag.mp4`
- Format: vertical — 1080x1920, 30 к/с
- Duration: 22 с

## Source Material
- Project root: `levakant-estate/` (сайт Retan Plaza на Astro)
- Primary files read: `src/lib/site.ts`, `src/pages/index.astro`, `src/data/*.json`, 3D-движок `src/three/engine.src.js` → `dist/3d/lv3d.js`
- Product name: Retan Plaza (застройщик Retan Group)
- Tagline / strongest claim: «Квартиры в новом доме в центре Леваканта»
- Key UI or visual moment to recreate: 3D-модель дома с сайта, собранная по этажам (тот же движок и та же модель, что в разделе «Дом в 3D»), на своём месте в квартале; дальше — визуализации дома и гостиной из первого ролика
- Copy that must appear verbatim (с сайта):
  - от 193 160 сомони
  - 1 647 м² (первый этаж и нижний уровень под магазины)
  - 18 планировок, от 35 до 134 м²
  - мансарда — до 133,56 м²
  - рассрочка без переплаты до 24 месяцев, первый взнос от 30 %
  - IV квартал 2028
  - Левакант, ул. Н. Абдуллоева · +992 93 578 5555
  - Изображения дома и интерьеров — визуализация

## Creative Direction
- Tone preset: cinematic
- Creative direction: стройка как музыкальный клип
- Interpretation: крупный шрифт, мало слов, каждое событие на удар; приземлившийся титр стоит неподвижно
- Angle: «Строим дом за 6 секунд» — шутка в заявке, честный срок сдачи в финале
- Hook: «СТРОИМ ДОМ ЗА 6 СЕКУНД» над пустым участком, уже в кадре 0
- Outro / punchline: «В ролике — 6 секунд. В жизни — IV квартал 2028.»
- Avoid:
  - рекламу сайта вместо дома
  - слова, которых нет на сайте («элитный», «лучший», «готов»)
  - акцент на солнце и солнечном свете

## Visual Identity
- Background: #0F1B28
- Text: #F7F7F5
- Accent: #C07A3E (текст на тёмном — #EDB582, на светлом — #8A4E1F)
- Display font: Oswald — файлы шрифта сайта с кириллицей, подключены через `@font-face`
- Body font: Golos Text — файлы шрифта сайта
- Visual references from the project: 3D-модель и её этажи, вечерний свет, медные линии и подписи заглавными, как на сайте

## Storyboard
Раскадровка — в `brag-plan.md`.

1. Заявка — 1,5 с — пустой участок, «СТРОИМ ДОМ ЗА 6 СЕКУНД», «Засекайте»
2. Стройка — 6,5 с — секундомер, 12 уровней на 12 долей, стоп на 6,00
3. Что внутри — 5,0 с — дом раздвинут, три выноски, захлопывание
4. Настоящий дом — 2,5 с — склейка на «дропе», RETAN PLAZA
5. Цена — 3,5 с — 193 160 сомони и три условия рассрочки
6. Финал — 3,0 с — шутка возвращается, телефон, адрес

## Audio
- Audio role: dense rhythmic layer
- Audio arc: вступление → удары-этажи → раскрытие и захлопывание → полсекунды воздуха → «дроп» → цена → затухание под финал
- Music: `happy-beats-business-moves-vol-1-by-ende-dot-app.mp3` (Sascha Ende, ende.app, CC BY 4.0)
- Music treatment: `data-media-start` 3,0186 с, громкость 0,36, затухание 0,9 с в конце
- Music cue guidance: пресет Brag `assets/music/cues/…vol-1….music-cues.json`; сильные доли 13,0 / 16,0 / 19,0 с; сетка — см. план
- Audio-reactive treatment: subtle — свечение за секундомером, названием и финальной карточкой; данные сняты `extract-audio-data.py` из набора media-use
- Audio-coupled moments:
  - стройка — удар на каждый уровень (beat-grid)
  - выноски — щелчок на каждую (beat-grid через долю)
  - название — колокол на «дроп» (beat-locked)
  - цена — колокол на число (beat-locked), щелчки на строки
- SFX selection guidance: мягкие удары с низким риском по высоким частотам на повторяющиеся события, тяжёлые — на крышу и захлопывание
- SFX analysis guidance: `assets/sfx/sfx-analysis.md` набора Brag
- Audio files: `composition/assets/music/`, `composition/assets/sfx/`

## Hyperframes Instructions
Композиция собрана по действующему порядку Hyperframes 0.10.39: корень `index.html` держит съёмку, звук и пять сцен-подкомпозиций из `compositions/`; у каждой сцены своя приостановленная шкала GSAP. Единственная проверка перед рендером — `hyperframes check`. Всё собирается и рендерится локально.

Как пересобрать: `python3 work3d/make_comp.py` (времена берутся из `work3d/beats.json`), затем в `composition/`: `npx hyperframes check` и `npx hyperframes render --output ../brag.mp4`.
