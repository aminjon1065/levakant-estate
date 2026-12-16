'use strict';
/* Ролик /brag для Retan Plaza. Кадр — функция номера кадра (30 к/с, 640 кадров, 90 ударов в минуту: доля = 20 кадров).
   Страницы сайта — настоящие, в iframe; касания — настоящие click() по настоящим кнопкам. */
const N = 640;
const $ = (s) => document.querySelector(s);
const fi = $('#fi'), fe = $('#fe'), fk = $('#fk');
const win = (fr) => fr.contentWindow, doc = (fr) => fr.contentDocument;
const q = (fr, sel) => doc(fr).querySelector(sel);
const clamp01 = (x) => Math.max(0, Math.min(1, x));
const seg = (f, a, b) => clamp01((f - a) / (b - a));
const io = (t) => (t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2);
const out = (t) => 1 - Math.pow(1 - t, 3);
const lerp = (a, b, t) => a + (b - a) * t;
const pageY = (fr, el) => el.getBoundingClientRect().top + win(fr).scrollY;

const B = { N, last: -1, now3d: 100000, ready: false, geo: {}, log: [], stage: null };
window.B = B;

// ——— сцены (кадры) ———
const CUT = { m3d: 80, etazh: 200, apt: 300, pay: 460, outro: 560 };
const CAPS = [
  { a: 88, b: 200, n: '01', t: 'Дом в 3D — по этажам' },
  { a: 200, b: 300, n: '02', t: 'Квартира — на плане' },
  { a: 300, b: 460, n: '03', t: 'Комнаты — на фото' },
  { a: 460, b: 560, n: '04', t: 'Рассрочка 0% — в цифрах' },
];
const SEL = {
  explode: '[data-m3d] [data-explode]',
  floor5: '[data-m3d] [data-floor="5"]',
  m3dLink: '[data-m3d] [data-c="link"]',
  zone: '.plan:not([hidden]) .zone[data-i="9"]',
  go: '.cards:not([hidden]) .fc.is-on .fc__go',
  cam: '.ap__plan .ap__cam[data-tour-open="2"], .ap__cam[data-tour-open="2"]',
  room1: '.tour .tour__map [data-tour-go="1"]',
  room3: '.tour .tour__map [data-tour-go="3"]',
  close: '.tour [data-tour-close]',
  term12: '[data-term="12"]',
  term24: '[data-term="24"]',
  book: '.ap__book',
};
// касания: f — кадр нажатия; click: false — только показать касание (переход на другую страницу делает монтаж)
const TAPS = [
  { f: 100, fr: fi, sel: SEL.explode },
  { f: 150, fr: fi, sel: SEL.floor5 },
  { f: 230, fr: fe, sel: SEL.zone },
  { f: 280, fr: fe, sel: SEL.go, click: false },
  { f: 340, fr: fk, sel: SEL.cam },
  { f: 390, fr: fk, sel: SEL.room1 },
  { f: 430, fr: fk, sel: SEL.room3 },
  { f: 490, fr: fk, sel: SEL.term12 },
  { f: 520, fr: fk, sel: SEL.term24 },
  { f: 540, fr: fk, sel: SEL.book, click: false },
];
B.TAPS = TAPS;
// кадры, после которых странице нужно время (загрузка картинки, текстуры плана) — рендер ждёт на них дольше
B.SLOW = [150, 151, 152, 340, 341, 390, 391, 430, 431, 460, 461];

function click(fr, sel) {
  const el = q(fr, sel);
  if (!el) { B.log.push('нет элемента: ' + sel); return; }
  el.click();
}

// ——— подготовка ———
async function loaded(fr) {
  const ok = () => doc(fr) && doc(fr).readyState === 'complete' && /^http/.test(win(fr).location.href);
  if (!ok()) await new Promise((r) => fr.addEventListener('load', r, { once: true }));
  const d = doc(fr);
  const st = d.createElement('style');
  st.textContent = 'html{scrollbar-width:none}::-webkit-scrollbar{display:none}';
  d.head.append(st);
  d.querySelectorAll('img[loading="lazy"]').forEach((i) => { i.loading = 'eager'; });
  await d.fonts.ready;
  await Promise.all(Array.from(d.images).filter((i) => i.getAttribute('src')).map((i) => i.decode().catch(() => {})));
}
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
async function until(fn, ms = 120000) { const t0 = performance.now(); while (!fn()) { if (performance.now() - t0 > ms) throw new Error('ожидание истекло: ' + fn); await sleep(100); } }

B.prepare = async function prepare() {
  await document.fonts.ready;
  await Promise.all([fi, fe, fk].map(loaded));
  await $('#outro .bg').decode().catch(() => {});

  // — главная: фасад днём; значения прозрачности слоёв дня и ночи берём из стилей сайта —
  const di = doc(fi), wi = win(fi);
  const hero = di.querySelector('[data-hero]');
  const dayBtn = di.querySelector('[data-light="day"]'); if (dayBtn) dayBtn.click();
  const layers = ['.hero__img--day', '.hero__img--dusk', '.hero__img--night', '.hero__sky--day', '.hero__sky--dusk', '.hero__sky--night'].map((s) => hero.querySelector(s));
  const read = () => layers.map((el) => +wi.getComputedStyle(el).opacity);
  hero.dataset.eff = 'night'; const night = read(); hero.dataset.eff = 'day'; const day = read();
  B.hero = { hero, layers, day, night, bldg: hero.querySelector('.hero__bldg'), word: hero.querySelector('.hero__word'), text: Array.from(hero.querySelectorAll('.hero__eyebrow, .hero__h, .hero__p, .hero__cta')) };

  // — 3D: перехватываем сцену, которую создаёт сама страница, и дальше двигаем её время сами —
  let real;
  Object.defineProperty(wi, 'LV3D', {
    configurable: true,
    get() { return real; },
    set(v) { real = new Proxy(v, { get(t, k) { return k === 'createStage' ? (...a) => (B.stage = t.createStage(...a)) : t[k]; } }); },
  });
  const m3d = di.querySelector('[data-m3d]');
  fi.style.visibility = 'visible'; wi.scrollTo(0, pageY(fi, m3d) - 60); // сцена строится, только когда блок на экране
  click(fi, '[data-m3d] [data-start]');
  try { await until(() => B.stage && B.stage.ready && B.stage.drawn && (B.stage.envWait || 0) <= 0 && m3d.classList.contains('is-live'), 150000); }
  catch (e) { const s = B.stage; throw new Error('3D не запустилась: ' + JSON.stringify({ stage: !!s, ready: s && s.ready, drawn: s && s.drawn, envWait: s && s.envWait, visible: s && s.visible, failed: s && s.failed, cls: m3d.className, note: (m3d.querySelector('[data-start-note]') || {}).textContent, lv: typeof wi.LV3D })); }
  await sleep(1500); // модели машин и пешеходов догружаются после первого кадра
  const st = B.stage;
  st.kick = function () {}; st._sleepSoon = function () {};
  if (st._raf) { wi.cancelAnimationFrame(st._raf); st._raf = 0; }
  wi.__lvSnap = false; st.opts.snap = false; st._last = B.now3d;
  B.geo.m3d = pageY(fi, q(fi, SEL.floor5)) + 18 - 285; // весь блок 3D в кадре, этаж «5» — в верхней половине
  B.geo.m3dBtn = pageY(fi, q(fi, SEL.explode)) + 20 - 505; // кнопка «Разобрать по этажам» — в безопасной зоне
  tick3d(true);

  // — план этажа: лента карточек на сайте прокручивается плавно по настоящим часам; в ролике её ведём сами,
  //   по кадрам (0,5 с), и на это время придерживаем таймер, который выбирает ближайшую карточку —
  const we = win(fe), proto = we.Element.prototype, scrollTo0 = proto.scrollTo, timeout0 = we.setTimeout;
  proto.scrollTo = function (a) {
    if (a && typeof a === 'object' && this.classList.contains('cards')) {
      if (B.cur == null) return scrollTo0.call(this, { left: a.left, behavior: 'auto' });
      B.cards = { el: this, from: this.scrollLeft, to: a.left, f: B.cur }; return undefined;
    }
    return scrollTo0.apply(this, arguments);
  };
  we.setTimeout = function (fn, ms, ...a) { return B.hold ? 0 : timeout0.call(we, fn, ms, ...a); };
  // — заранее выбрана другая квартира, чтобы касание 80,29 было видно —
  click(fe, '.plan:not([hidden]) .zone[data-i="6"]');
  await sleep(600);
  win(fe).scrollTo(0, 0);
  const plan = q(fe, '.plan:not([hidden])');
  B.geo.e1 = Math.max(0, pageY(fe, plan) - 190);

  // — квартира: фото рум-тура загружены заранее —
  const tour = q(fk, '[data-tour]');
  const shots = JSON.parse(tour.dataset.shots || '[]');
  await Promise.all(shots.map((s) => { const im = new (win(fk).Image)(); im.src = '/img/tour/' + s.f + '.webp'; return im.decode().catch(() => { B.log.push('фото не загрузилось: ' + s.f); }); }));
  B.geo.k1 = Math.max(0, pageY(fk, q(fk, SEL.cam)) - 360);
  const term = q(fk, SEL.term12);
  B.geo.k2 = pageY(fk, term.closest('section, .ap__pay, .ap__calc, div[class*="pay"], div[class*="calc"]') || term) - 150;

  B.ready = true;
  paint(0);
  return { geo: B.geo, log: B.log, day, night };
};

// ——— 3D: один шаг времени сцены (1/30 с) ———
function tick3d(render) {
  const st = B.stage; if (!st) return;
  st.visible = true; B.now3d += 1000 / 30;
  if (render) { st._tick(B.now3d); return; }
  const r = st._render; st._render = function () {}; try { st._tick(B.now3d); } finally { st._render = r; }
}

// ——— шаг: события кадра ———
function step(g, isLast) {
  B.cur = g;
  for (const t of TAPS) if (t.f === g) {
    const el = q(t.fr, t.sel);
    if (el) { const r = el.getBoundingClientRect(); t.x = r.left + r.width / 2; t.y = r.top + r.height / 2; }
    if (t.click !== false) click(t.fr, t.sel);
  }
  if (g === 50) B.hero.hero.dataset.eff = 'night';
  if (g === 460) click(fk, SEL.close);
  if (g >= 60 && g < 212) tick3d(isLast);
  // вторая прокрутка плана этажа считается от настоящего положения кнопки после выбора квартиры
  if (g === 240) { const go = q(fe, SEL.go); B.geo.e2 = go ? pageY(fe, go) - 470 : B.geo.e1 + 120; }
}

B.seek = function seek(f) {
  if (f < B.last) throw new Error('только вперёд: перезагрузите страницу');
  for (let g = B.last + 1; g <= f; g++) step(g, g === f);
  B.last = f; paint(f);
};

// ——— кадр ———
function place(fr, on, x) { fr.style.visibility = on ? 'visible' : 'hidden'; fr.style.transform = `translateX(${x.toFixed(2)}px)`; }

function paint(f) {
  const G = B.geo;
  // страницы: переход «следующий экран» — новая въезжает справа, прежняя уходит влево
  const pushIn = (c) => 390 * (1 - out(seg(f, c, c + 9))), pushOut = (c) => -117 * out(seg(f, c, c + 9));
  place(fi, f < CUT.etazh + 9, f < CUT.etazh ? 0 : pushOut(CUT.etazh));
  place(fe, f >= CUT.etazh && f < CUT.apt + 9, f < CUT.apt ? pushIn(CUT.etazh) : pushOut(CUT.apt));
  place(fk, f >= CUT.apt, pushIn(CUT.apt));

  // прокрутка
  win(fi).scrollTo(0, f < 100 ? lerp(0, G.m3dBtn, io(seg(f, 66, 94))) : lerp(G.m3dBtn, G.m3d, io(seg(f, 104, 126))));
  win(fe).scrollTo(0, f < 240 ? G.e1 : lerp(G.e1, G.e2 == null ? G.e1 : G.e2, io(seg(f, 244, 264))));
  const C = B.cards;
  if (C) {
    const t = seg(f, C.f, C.f + 15); B.hold = t < 1;
    C.el.style.scrollSnapType = t < 1 ? 'none' : ''; C.el.scrollLeft = lerp(C.from, C.to, io(t));
  }
  win(fk).scrollTo(0, f < 460 ? lerp(0, G.k1, io(seg(f, 314, 334))) : lerp(G.k1, G.k2, io(seg(f, 460, 482))));

  // главная: появление и смена дня на ночь
  const H = B.hero;
  if (f < 100) {
    H.bldg.style.transformOrigin = '50% 62%'; H.bldg.style.transform = `scale(${lerp(1.06, 1, out(seg(f, 0, 70))).toFixed(4)})`;
    // слово и заголовок стоят на месте с первого кадра: кадр 0 — готовая обложка ролика, движется только фасад
    const k = io(seg(f, 40, 60));
    H.layers.forEach((el, i) => { el.style.transition = 'none'; el.style.opacity = lerp(H.day[i], H.night[i], k).toFixed(4); });
  }

  // подпись шага
  const bar = $('#bar');
  bar.style.transform = `translateY(${lerp(-140, 0, out(seg(f, 86, 98))).toFixed(2)}px)`;
  const c = CAPS.find((x) => f >= x.a && f < x.b);
  const row = bar.firstElementChild;
  if (c) {
    $('#bn').textContent = c.n; $('#bt').textContent = c.t;
    const a = c.a === 88 ? c.a + 6 : c.a + 3;
    row.style.opacity = Math.min(out(seg(f, a, a + 7)), 1 - seg(f, c.b - 5, c.b - 1)).toFixed(3);
    row.style.transform = `translateX(${lerp(12, 0, out(seg(f, a, a + 9))).toFixed(2)}px)`;
  } else row.style.opacity = 0;

  // касание: точка появляется за 8 кадров, на кадре нажатия сжимается, затем расходится кольцо
  const dot = $('#dot'), ring = $('#ring');
  const t = TAPS.find((x) => f >= x.f - 9 && f <= x.f + 12);
  if (t) {
    let x = t.x, y = t.y;
    if (f < t.f) { const el = q(t.fr, t.sel); if (el) { const r = el.getBoundingClientRect(); x = r.left + r.width / 2; y = r.top + r.height / 2; } }
    if (x == null) { dot.style.opacity = 0; ring.style.opacity = 0; } else {
      const pre = out(seg(f, t.f - 9, t.f - 2));
      const press = f >= t.f ? 1 - 0.28 * (1 - seg(f, t.f, t.f + 5)) : lerp(1.5, 1, pre);
      dot.style.transform = `translate(${x.toFixed(1)}px, ${(y + lerp(14, 0, pre)).toFixed(1)}px) scale(${press.toFixed(3)})`;
      dot.style.opacity = (f < t.f ? pre * 0.95 : 0.95 * (1 - seg(f, t.f + 4, t.f + 11))).toFixed(3);
      const rr = seg(f, t.f, t.f + 12);
      ring.style.transform = `translate(${x.toFixed(1)}px, ${y.toFixed(1)}px) scale(${lerp(0.9, 2.6, out(rr)).toFixed(3)})`;
      ring.style.opacity = (f >= t.f ? 0.9 * (1 - rr) : 0).toFixed(3);
    }
  } else { dot.style.opacity = 0; ring.style.opacity = 0; }

  // финал: сначала экран уходит в тёмный фон, потом появляется титр — без наложения двух картинок
  const o = $('#outro');
  if (f >= CUT.outro - 8) {
    o.style.visibility = 'visible'; o.style.opacity = seg(f, CUT.outro - 8, CUT.outro).toFixed(3);
    const bg = o.querySelector('.bg');
    bg.style.opacity = io(seg(f, CUT.outro, CUT.outro + 16)).toFixed(3);
    bg.style.transform = `translateX(-50%) scale(${lerp(1.1, 1.18, seg(f, CUT.outro - 8, N)).toFixed(4)})`;
    Array.from(o.querySelector('.in').children).forEach((el, i) => {
      const a = CUT.outro + 2 + i * 3;
      el.style.opacity = out(seg(f, a, a + 10)).toFixed(3); el.style.transform = `translateY(${lerp(10, 0, out(seg(f, a, a + 12))).toFixed(2)}px)`;
    });
  } else { o.style.visibility = 'hidden'; o.style.opacity = 0; }
}
B.paint = paint;

// рендер ждёт, пока догрузится то, что страница грузит сама: фото в рум-туре
B.settle = async function settle() {
  const img = q(fk, '[data-tour-img]');
  if (img && img.getAttribute('src') && B.last >= 340 && B.last < 470) { try { await img.decode(); } catch (e) { /* нет картинки */ } }
};
