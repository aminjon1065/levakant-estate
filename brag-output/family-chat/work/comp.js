'use strict';
/* Ролик «Семейный чат» для Retan Plaza. 30 к/с, 648 кадров; 100 ударов в минуту: доля = 18 кадров, такт = 72.
   Сцены сменяются на границах тактов, сообщения в чате появляются на долях. Кадр — чистая функция номера: B.seek(f). */
const N = 648, BEAT = 18, BAR = 72;
const $ = (s) => document.querySelector(s);
const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
const clamp01 = (x) => Math.max(0, Math.min(1, x));
const seg = (f, a, b) => clamp01((f - a) / (b - a));
const io = (t) => (t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2);
const out = (t) => 1 - Math.pow(1 - t, 3);
const lerp = (a, b, t) => a + (b - a) * t;
const spring = (t) => (t <= 0 ? 0 : t >= 1 ? 1 : 1 - Math.exp(-6 * t) * Math.cos(9.5 * t)); // с лёгким перелётом

// сцены: [от, до) в кадрах и кадр клипа в фоне (клипы — 24 к/с, по 121 кадру)
const SC = [
  { id: 'hook', a: 0, b: 144, fg: (i) => ['s5', 1 + Math.round((i * 120) / 143)] },   // чат поверх размытой кухни
  { id: 'a1', a: 144, b: 216, fg: (i) => ['s1', 25 + Math.round((i * 96) / 71)] },   // центр: спуск к дому
  { id: 'a2', a: 216, b: 288, fg: (i) => ['s3', 21 + i] },                           // магазины: первый этаж
  { id: 'a3', a: 288, b: 360, fg: (i) => ['s6', 30 + i] },                           // своя комната: спальня
  { id: 'a4', a: 360, b: 432, fg: (i) => ['s2', 1 + Math.round((i * 120) / 71)] },   // лифт: фасад, день → вечер
  { id: 'pr', a: 432, b: 504, fg: (i) => ['s4', 16 + i] },                           // рассрочка: гостиная
  { id: 'dt', a: 504, b: 576, fg: (i) => ['s7', 21 + i] },                           // срок сдачи: ночной дом
  { id: 'out', a: 576, b: 648, fg: (i) => ['s7', 93 + Math.min(28, Math.round(i / 2))] }, // финал
];
const POPS = [0, 36, 72, 108]; // кадры появления четырёх сообщений: доли 1 и 3 первых двух тактов
const B = { N, SC, POPS }; window.B = B;

B.prepare = async function prepare() { await document.fonts.ready; await Promise.all($$('.plan img').map((x) => x.decode().catch(() => {}))); B.seek(0); await B.settle(); return { ok: true }; };
B.settle = async function settle() { try { await $('#fa').decode(); } catch (e) { /* кадр не найден */ } };

function lines(el, f, d, still) {
  $$('.ln > span', el).forEach((s, i) => { const t = still ? 1 : out(seg(f, d + i * 3, d + 11 + i * 3)); s.style.transform = `translateY(${lerp(112, 0, t).toFixed(2)}%)`; });
  const rule = el.querySelector('.rule'), sub = el.querySelector('.sub');
  if (rule) rule.style.transform = `scaleX(${out(seg(f, d + 7, d + 17)).toFixed(3)})`;
  if (sub) { const t = out(seg(f, d + 9, d + 19)); sub.style.opacity = t.toFixed(3); sub.style.transform = `translateY(${lerp(14, 0, t).toFixed(2)}px)`; }
}
function leave(el, f, b) { const t = 1 - seg(f, b - 6, b - 1); el.style.opacity = t.toFixed(3); return t; }
function pin(sc, f, a, b) { // желание из чата вверху кадра: «выскакивает» на первой доле сцены
  const el = sc.querySelector('.pin'), t = spring(seg(f, a, a + 12));
  el.style.transform = `scale(${(0.84 * lerp(0.6, 1, t)).toFixed(4)})`; el.style.opacity = Math.min(seg(f, a, a + 3), 1 - seg(f, b - 6, b - 1)).toFixed(3);
}

B.seek = function seek(f) {
  B.last = f;
  const sc = SC.find((s) => f >= s.a && f < s.b) || SC[SC.length - 1], i = f - sc.a, el = $('#' + sc.id);
  SC.forEach((s) => { $('#' + s.id).style.display = s === sc ? 'block' : 'none'; });

  // фон
  const [clip, k] = sc.fg(i), fa = $('#fa'), src = `fg/${clip}/${String(k).padStart(4, '0')}.jpg`;
  if (fa.getAttribute('src') !== src) fa.setAttribute('src', src);
  let blur = 0, dim = 0, zoom = 1, scrim = 1;
  if (sc.id === 'hook') { blur = 24; dim = 0.34; zoom = 1.12 + 0.03 * (i / 143); }
  if (sc.id === 'a4') zoom = lerp(1, 1.03, i / 71);
  if (sc.id === 'pr') { dim = 0.40; }
  if (sc.id === 'out') { const t = io(seg(f, 576, 590)); blur = 18 * t; dim = 0.60 * t; zoom = lerp(1, 1.10, t) + 0.03 * seg(f, 590, N); scrim = 1 - t; }
  fa.style.filter = blur ? `blur(${blur.toFixed(2)}px)` : 'none'; fa.style.transform = `scale(${zoom.toFixed(4)})`;
  $('#dim').style.opacity = dim.toFixed(3); $('#scrim').style.opacity = scrim.toFixed(3);
  $('#brand').style.opacity = (1 - seg(f, 570, 576)).toFixed(3);

  if (sc.id === 'hook') {
    // кадр 0 — готовая обложка: заголовок и первое сообщение уже на месте
    const lv = 1 - seg(f, 137, 143);
    $('#hook .top').style.opacity = lv.toFixed(3);
    const chat = $('#hook .chat'); chat.style.opacity = lv.toFixed(3); chat.style.transform = `translateY(${lerp(-30, 0, lv).toFixed(2)}px)`;
    $$('#hook .msg').forEach((m, j) => {
      const p = POPS[j], tx = m.querySelector('.tx'), nm = m.querySelector('.nm'), dots = m.querySelector('.dots');
      if (j === 0) { m.style.opacity = 1; m.style.transform = 'none'; dots.style.display = 'none'; return; }
      const typing = f >= p - 15 && f < p;           // «печатает…» за 15 кадров до сообщения
      m.style.opacity = f >= p - 15 ? 1 : 0;
      tx.style.display = typing ? 'none' : ''; dots.style.display = typing ? 'flex' : 'none';
      if (typing) {
        const t = out(seg(f, p - 15, p - 9)); m.style.transform = `scale(${lerp(0.7, 1, t).toFixed(4)})`; m.style.opacity = t.toFixed(3);
        $$('b', dots).forEach((d, q) => { const ph = ((f - (p - 15)) / 9 - q * 0.22) % 1; d.style.opacity = (0.35 + 0.65 * Math.max(0, Math.sin(Math.PI * ((ph + 1) % 1)))).toFixed(3); });
      } else if (f >= p) m.style.transform = `scale(${lerp(0.82, 1, spring(seg(f, p, p + 13))).toFixed(4)})`;
    });
  }

  if (el.classList.contains('ans')) {
    pin(el, f, sc.a, sc.b);
    const cap = el.querySelector('.cap'), lv = leave(cap, f, sc.b); cap.style.transform = `translateY(${lerp(-14, 0, lv).toFixed(2)}px)`;
    const ok = el.querySelector('.ok'), t = spring(seg(f, sc.a + 12, sc.a + 25)); // галочка — на второй доле
    ok.style.transform = `scale(${t.toFixed(4)})`; ok.style.opacity = seg(f, sc.a + 12, sc.a + 15).toFixed(3);
    ok.querySelector('path').style.strokeDashoffset = (1 - out(seg(f, sc.a + 17, sc.a + 26))).toFixed(3);
    lines(cap, f, sc.a + 19);
    const r = el.querySelector('.react'), u = spring(seg(f, sc.a + 22, sc.a + 34)); // дом «ставит сердечко» на желание
    r.style.transform = `scale(${u.toFixed(4)})`; r.style.opacity = seg(f, sc.a + 22, sc.a + 25).toFixed(3);
    const pl = el.querySelector('.plan');
    if (pl) { const v = out(seg(f, sc.a + 8, sc.a + 20)); pl.style.opacity = Math.min(1, v * 1.4, 1 - seg(f, sc.b - 6, sc.b - 1)).toFixed(3); pl.style.transform = `translateY(${lerp(46, 0, v).toFixed(2)}px)`; }
  }

  if (sc.id === 'pr') {
    pin(el, f, sc.a, sc.b);
    const cap = el.querySelector('.cap'), lv = leave(cap, f, sc.b); cap.style.transform = `translateY(${lerp(-14, 0, lv).toFixed(2)}px)`;
    const z = $('#nz'), a = sc.a + 12, t = out(seg(f, a, a + 14));                 // переплата «сбегает» к нулю
    z.textContent = Math.round(lerp(24, 0, t)) + '%'; z.style.opacity = seg(f, a, a + 4).toFixed(3); z.style.transform = `translateY(${lerp(36, 0, out(seg(f, a, a + 10))).toFixed(2)}px)`;
    lines(cap, f, sc.a + 20);
    const pr = cap.querySelector('.pr2'), u = spring(seg(f, sc.a + 36, sc.a + 49));  // цена — на третьей доле
    pr.style.opacity = seg(f, sc.a + 36, sc.a + 40).toFixed(3); pr.style.transform = `translateY(${lerp(26, 0, u).toFixed(2)}px)`;
  }

  if (sc.id === 'dt') {
    pin(el, f, sc.a, sc.b);
    const cap = el.querySelector('.cap'), lv = leave(cap, f, sc.b); cap.style.transform = `translateY(${lerp(-14, 0, lv).toFixed(2)}px)`;
    const ey = cap.querySelector('.ey'), t = out(seg(f, sc.a + 14, sc.a + 22)); ey.style.opacity = t.toFixed(3); ey.style.transform = `translateY(${lerp(14, 0, t).toFixed(2)}px)`;
    lines(cap, f, sc.a + 18);
  }

  if (sc.id === 'out') {
    $$('#outro .in > *').forEach((x, j) => { const s = 579 + j * 2, u = out(seg(f, s, s + 10)); x.style.opacity = u.toFixed(3); x.style.transform = `translateY(${lerp(22, 0, u).toFixed(2)}px)`; });
    $('#outro .fine').style.opacity = (0.9 * seg(f, 604, 614)).toFixed(3);
  }
};
