'use strict';
/* Ролик /brag про дом Retan Plaza. 30 к/с, 640 кадров; 90 ударов в минуту: доля = 20 кадров, такт = 80.
   Все смены сцен стоят на границах тактов и на третьей доле. Кадр — чистая функция номера: B.seek(f). */
const N = 640;
const $ = (s) => document.querySelector(s);
const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
const clamp01 = (x) => Math.max(0, Math.min(1, x));
const seg = (f, a, b) => clamp01((f - a) / (b - a));
const io = (t) => (t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2);
const out = (t) => 1 - Math.pow(1 - t, 3);
const lerp = (a, b, t) => a + (b - a) * t;
const nbsp = ' ';
const money = (v) => String(Math.round(v)).replace(/\B(?=(\d{3})+(?!\d))/g, nbsp);

// сцены: [от, до) в кадрах и какой кадр какого клипа в фоне (клипы сняты в 24 к/с, по 121 кадру)
const SC = [
  { id: 's1', a: 0, b: 80, fg: (i) => { const u = i / 79; return ['s1', 1 + Math.round(120 * (0.7 * u + 0.3 * (1 - (1 - u) * (1 - u))))]; } }, // спуск к дому
  { id: 's2', a: 80, b: 160, fg: (i) => ['s2', 1 + Math.round((120 * i) / 79)] },                                                          // день → вечер, в окнах свет
  { id: 's3', a: 160, b: 240, fg: (i) => ['s3', 21 + i] },                                                                                // первый этаж с магазинами
  { id: 's4', a: 240, b: 400, fg: (i) => (i < 80 ? ['s4', 16 + i] : i < 120 ? ['s5', 30 + (i - 80)] : ['s6', 40 + (i - 120)]) },          // гостиная, кухня, спальня
  { id: 's5', a: 400, b: 480, fg: () => ['s7', 1] },                                                                                      // цена на размытом ночном доме
  { id: 's6', a: 480, b: 560, fg: (i) => ['s7', 21 + i] },                                                                                // ночь, отъезд камеры
  { id: 's7', a: 560, b: 640, fg: (i) => ['s7', 101 + Math.min(20, Math.round(i / 2))] },                                                 // финальный титр
];
const B = { N, SC }; window.B = B;

B.prepare = async function prepare() {
  await document.fonts.ready;
  await Promise.all($$('.plan img').map((i) => i.decode().catch(() => {})));
  B.seek(0); await B.settle();
  return { ok: true };
};
B.settle = async function settle() { try { await $('#fa').decode(); } catch (e) { /* кадр не найден */ } };

// появление блока подписи: строки заголовка выезжают из-под маски, остальное проявляется; уход — за 5 кадров до смены сцены
function cap(el, f, a, b, o = {}) {
  if (!el) return;
  const on = f >= a && f < b; el.style.display = on ? '' : 'none'; if (!on) return; // display, не visibility: скрытый родитель не прячет ребёнка с visibility: visible
  const d = a + (o.delay == null ? 2 : o.delay), still = !!o.still;
  const leave = 1 - seg(f, b - 6, b - 1);
  el.style.opacity = leave.toFixed(3); el.style.transform = `translateY(${lerp(-14, 0, leave).toFixed(2)}px)`;
  const ey = el.querySelector('.ey'), rule = el.querySelector('.rule'), sub = el.querySelector('.sub');
  if (ey) { const t = still ? 1 : out(seg(f, d, d + 8)); ey.style.opacity = t.toFixed(3); ey.style.transform = `translateY(${lerp(14, 0, t).toFixed(2)}px)`; }
  $$('.ln > span', el).forEach((s, i) => { const t = still ? 1 : out(seg(f, d + 2 + i * 3, d + 13 + i * 3)); s.style.transform = `translateY(${lerp(112, 0, t).toFixed(2)}%)`; });
  if (rule) rule.style.transform = `scaleX(${(still ? 1 : out(seg(f, d + 9, d + 19))).toFixed(3)})`;
  if (sub) { const t = still ? 1 : out(seg(f, d + 11, d + 21)); sub.style.opacity = t.toFixed(3); sub.style.transform = `translateY(${lerp(14, 0, t).toFixed(2)}px)`; }
}
function card(el, f, a, b, first) {
  const on = f >= a && f < b; el.style.display = on ? '' : 'none'; if (!on) return;
  const t = first ? out(seg(f, a + 4, a + 15)) : out(seg(f, a, a + 7)), leave = b === 400 ? 1 - seg(f, b - 6, b - 1) : 1;
  el.style.opacity = (Math.min(1, t * 1.4) * leave).toFixed(3);
  el.style.transform = first ? `translateY(${lerp(46, 0, t).toFixed(2)}px)` : `translateX(${lerp(40, 0, t).toFixed(2)}px)`;
}

B.seek = function seek(f) {
  B.last = f;
  const sc = SC.find((s) => f >= s.a && f < s.b) || SC[SC.length - 1], i = f - sc.a;
  SC.forEach((s) => { $('#' + s.id).style.display = s === sc ? 'block' : 'none'; });

  // фон
  const [clip, k] = sc.fg(i), fa = $('#fa'), src = `fg/${clip}/${String(k).padStart(4, '0')}.jpg`;
  if (fa.getAttribute('src') !== src) fa.setAttribute('src', src);
  let blur = 0, dim = 0, zoom = 1, scrim = 1;
  if (sc.id === 's2') zoom = lerp(1, 1.035, i / 79);
  if (sc.id === 's5') { blur = 18; dim = 0.60; zoom = lerp(1.10, 1.14, i / 79); scrim = 0; }
  if (sc.id === 's7') { const t = io(seg(f, 560, 576)); blur = 18 * t; dim = 0.60 * t; zoom = lerp(1, 1.10, t) + 0.03 * seg(f, 576, N); scrim = 1 - t; }
  fa.style.filter = blur ? `blur(${blur.toFixed(2)}px)` : 'none'; fa.style.transform = `scale(${zoom.toFixed(4)})`;
  $('#dim').style.opacity = dim.toFixed(3); $('#scrim').style.opacity = scrim.toFixed(3);

  // малый знак и пометка про интерьеры
  $('#brand').style.opacity = Math.min(out(seg(f, 82, 92)), 1 - seg(f, 554, 560)).toFixed(3);
  $('#note').style.opacity = (0.0 + Math.min(seg(f, 246, 256), 1 - seg(f, 394, 399))).toFixed(3);

  // 1 — спуск к дому: кадр 0 — готовая обложка, поэтому текст стоит с первого кадра
  if (sc.id === 's1') {
    const leave = 1 - seg(f, 74, 79);
    $('#mark').style.opacity = leave.toFixed(3); $('#mark').style.transform = `scale(${lerp(1.035, 1, out(i / 79)).toFixed(4)})`;
    cap($('#s1 .cap'), f, 0, 80, { still: true });
  }
  if (sc.id === 's2') cap($('#s2 .cap'), f, 80, 160);
  if (sc.id === 's3') {
    cap($('#s3 .cap'), f, 160, 240);
    const n = $('#n9'), t = seg(f, 162, 176); n.textContent = String(Math.max(1, Math.round(lerp(1, 9, t))));
    n.style.opacity = out(seg(f, 161, 167)).toFixed(3); n.style.transform = `translateY(${lerp(40, 0, out(seg(f, 161, 173))).toFixed(2)}px)`;
  }
  if (sc.id === 's4') {
    cap($('#c4a'), f, 240, 320); cap($('#c4b'), f, 320, 400);
    $('#n18').textContent = String(Math.max(1, Math.round(lerp(1, 18, out(seg(f, 244, 262))))));
    card($('#p1'), f, 240, 320, true); card($('#p2'), f, 320, 360); card($('#p3'), f, 360, 400);
  }
  if (sc.id === 's5') {
    const P = $('#price'), leave = 1 - seg(f, 474, 479); P.style.opacity = leave.toFixed(3);
    const ey = P.querySelector('.ey'), fr = P.querySelector('.from'), num = $('#np'), cur = P.querySelector('.cur'), rule = P.querySelector('.rule');
    const a = 401; let t = out(seg(f, a, a + 8));
    ey.style.opacity = t.toFixed(3); fr.style.opacity = t.toFixed(3);
    num.textContent = money(lerp(100000, 193160, out(seg(f, a, a + 19))));
    num.style.opacity = out(seg(f, a, a + 6)).toFixed(3); num.style.transform = `translateY(${lerp(30, 0, out(seg(f, a, a + 12))).toFixed(2)}px)`;
    t = out(seg(f, a + 8, a + 18)); cur.style.opacity = t.toFixed(3); cur.style.transform = `translateY(${lerp(16, 0, t).toFixed(2)}px)`;
    rule.style.transform = `scaleX(${out(seg(f, a + 12, a + 22)).toFixed(3)})`;
    $$('.col', P).forEach((c, j) => { const s = 419 + j * 20, u = out(seg(f, s, s + 9)); c.style.opacity = u.toFixed(3); c.style.transform = `translateY(${lerp(28, 0, u).toFixed(2)}px)`; }); // доли 2, 3 и 4 такта
  }
  if (sc.id === 's6') cap($('#s6 .cap'), f, 480, 560);
  if (sc.id === 's7') {
    $$('#outro .in > *').forEach((el, j) => { const s = 564 + j * 3, u = out(seg(f, s, s + 11)); el.style.opacity = u.toFixed(3); el.style.transform = `translateY(${lerp(22, 0, u).toFixed(2)}px)`; });
    $('#outro .fine').style.opacity = (0.9 * seg(f, 596, 608)).toFixed(3);
  }
};
