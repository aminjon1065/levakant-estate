'use strict';
/* 3D-часть ролика «Дом в такт»: этажи встают на свои места в доли музыки, потом дом раскрывается и закрывается.
   Сцена и модель — те же, что на сайте. Состояние кадра — функция времени: C.frame(f), 30 к/с. */
const FPS = 30, GAP = 3.4;
const clamp01 = (x) => Math.max(0, Math.min(1, x));
const seg = (t, a, b) => clamp01((t - a) / (b - a));
const io = (u) => (u < 0.5 ? 4 * u * u * u : 1 - Math.pow(-2 * u + 2, 3) / 2);
const outBack = (u) => { const c = 1.6; return 1 + (c + 1) * Math.pow(u - 1, 3) + c * Math.pow(u - 1, 2); };
const lerp = (a, b, u) => a + (b - a) * u;
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const C = window.C = { beats: [], keys: null };

C.prepare = async function prepare(tod) {
  const [tp, hp, bj] = await Promise.all(['trees3d.json', 'town3d.json', 'beats.json'].map((u) => fetch(u).then((r) => r.json())));
  C.beats = bj.beats;
  const st = C.stage = LV3D.createStage(document.getElementById('c'), {
    model: '/3d/model.json', mode: 'explore', snap: true, groundImg: '/3d/ground.webp', groundHalf: 200, groundTone: '#8a857c',
    treeImg: '/3d/tree.webp', treeTopImg: '/3d/tree-top.webp', treePts: tp, blocks: hp, life: true,
    carsUrl: '/3d/cars.json', carsImg: '/3d/cars.png', walkerUrl: '/3d/walker.json', backdropImg: '/3d/horizon.webp',
  });
  st.set({ exploded: false, open: false, floor: '', apt: '', enter: false, view: 'corner', tod: tod || 'dusk' });
  const t0 = performance.now();
  while (!(st.ready && st.drawn && (st.envWait || 0) <= 0)) { if (performance.now() - t0 > 150000) throw new Error('3D не запустилась'); await sleep(100); }
  await sleep(2500);
  st.kick = function () {}; st._sleepSoon = function () {};
  if (st._raf) { cancelAnimationFrame(st._raf); st._raf = 0; }
  window.__lvSnap = false; st.opts.snap = false; C.now = 1e5; st._last = C.now;
  C.ref = Object.assign({}, st.orb);
  st.cam.updateMatrixWorld(); { const e = st.cam.matrixWorld.elements; C.yb = st.orb.b - Math.atan2(-e[2], -e[0]) * 180 / Math.PI; }   // откуда движок отсчитывает азимут
  return { yb: C.yb, orb: C.ref, floors: st.floors.map((f) => [f.k, f.level, f.h]), lit: st.gu.uLitFrac.value, glow: st.gu.uGlow.value, fov: st.cam.fov };
};

// камера: ключи [время, азимут, высота взгляда, расстояние, высота цели]
C.keys = [
  [0.0, 100, 34, 230, 6], [2.0, 108, 30, 200, 7], [7.9, 132, 22, 178, 17], [8.6, 136, 15, 330, 25, 21.2], [11.9, 136, 15, 330, 25, 21.2], [12.6, 126, 34, 200, 15], [13.2, 125, 35, 198, 15],
];
function camera(t) {
  const K = C.keys; let i = 0; while (i < K.length - 2 && t > K[i + 1][0]) i++;
  const a = K[i], b = K[i + 1], u = io(seg(t, a[0], b[0]));
  const bb = lerp(a[1], b[1], u), sx = lerp(a[5] || 0, b[5] || 0, u), ang = (bb - C.yb) * Math.PI / 180;   // sx — дом уходит вправо по кадру (цель камеры смещается влево)
  return { b: bb, el: lerp(a[2], b[2], u), r: lerp(a[3], b[3], u), ty: lerp(a[4], b[4], u), tx: Math.cos(ang) * sx, tz: Math.sin(ang) * sx };
}
function explode(t) {
  const B = C.beats, a = B[16], z = B[24];
  if (t < a) return 0;
  if (t < z) return outBack(seg(t, a, a + 0.45));
  const u = seg(t, z, z + 0.40); return 1 - u * u * u;           // закрывается с разгоном — «хлопок» на конце
}

C.frame = function frame(f) {
  const st = C.stage, t = f / FPS, B = C.beats, e = explode(t), zs = B[24] + 0.40;
  let shake = 0;
  st.floors.forEach((fl, i) => {
    const L = B[4 + i], fall = 0.22; let off = 0, vis = true, lit = 0;
    if (t < L - fall) vis = false;
    else if (t < L) { const u = (t - (L - fall)) / fall; off = 18 * (1 - u * u); }
    else { const tau = t - L; off = 0.45 * Math.exp(-10 * tau) * Math.abs(Math.sin(16 * tau)); lit = clamp01((tau - 0.05) / 0.14); shake += Math.exp(-16 * tau) * Math.sin(70 * tau); }
    off += i * GAP * e;
    if (t >= zs) { const tau = t - zs; off += 0.5 * Math.exp(-9 * tau) * Math.abs(Math.sin(15 * tau)) * (i / 11); }
    fl.off = fl.offGoal = off; fl.hideAbove = !vis; fl.dim = fl.dimGoal = vis ? 0 : 1;
    fl.fu.uLit.value = fl.k === 'roof' ? 1 : lit;
  });
  if (t >= zs) shake += 1.6 * Math.exp(-14 * (t - zs)) * Math.sin(70 * (t - zs));
  const cam = camera(t); cam.ty += 0.22 * shake;
  Object.assign(st.orb, cam); Object.assign(st.goal, cam);
  if (C.lit != null) st.gu.uLitFrac.value = C.lit;
  if (C.glow != null) st.gu.uGlow.value = C.glow;
  st._shadow = true; st.visible = true; C.now += 1000 / FPS; st._tick(C.now);
};

// где на кадре стоит каждый этаж (для выносок в монтаже): границы по вертикали и горизонтали в пикселях кадра
C.anchors = function anchors() {
  const st = C.stage, W = 1080, H = 1920, out = {};
  st.cam.updateMatrixWorld(); st.cam.updateProjectionMatrix();
  st.floors.forEach((fl) => {
    if (!fl.box) return; const b = fl.box, xs = [], ys = [];
    for (const x of [b.min.x, b.max.x]) for (const y of [b.min.y + fl.off, b.max.y + fl.off]) for (const z of [b.min.z, b.max.z]) { const v = b.min.clone().set(x, y, z).project(st.cam); xs.push((v.x * 0.5 + 0.5) * W); ys.push((1 - (v.y * 0.5 + 0.5)) * H); }
    out[fl.k] = { x0: Math.round(Math.min(...xs)), x1: Math.round(Math.max(...xs)), y0: Math.round(Math.min(...ys)), y1: Math.round(Math.max(...ys)) };
  });
  return out;
};

// прогон без отрисовки: машины и люди приезжают в то же место, что и при съёмке с нуля
C.preroll = function preroll(to) { const st = C.stage, r = st._render; st._render = function () {}; for (let f = 0; f < to; f++) C.frame(f); st._render = r; };
