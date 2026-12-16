// Retan Plaza, дом в Леваканте — живой 3D-движок на three.js (модель из Archicad).
// Собирается в public/3d/lv3d.js командой `npm run build:3d` и подключается только когда нужен.
// One WebGL context per page, shared by every stage; each stage draws into its own 2D canvas,
// so the last frame stays on screen after the context is released.
import * as THREE from 'three';
import { GLTFLoader } from 'three/examples/jsm/loaders/GLTFLoader.js';
import { EffectComposer } from 'three/examples/jsm/postprocessing/EffectComposer.js';
import { RenderPass } from 'three/examples/jsm/postprocessing/RenderPass.js';
import { UnrealBloomPass } from 'three/examples/jsm/postprocessing/UnrealBloomPass.js';
import { OutputPass } from 'three/examples/jsm/postprocessing/OutputPass.js';
import { buildHouses, buildBlocks, Life } from './town.js';

const V3 = THREE.Vector3;
const D2R = Math.PI / 180;
const clamp = (v, a, b) => Math.min(b, Math.max(a, v));
const lerp = (a, b, t) => a + (b - a) * t;
const sstep = (a, b, x) => { const t = clamp((x - a) / (b - a), 0, 1); return t * t * (3 - 2 * t); };
const ease = (t) => (t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2);

/* ---------- site data ---------- */
export const SITE = { lat: 37.8696, lon: 68.9181, tz: 5, yardBearing: 336 };
// Floors bottom to top. level = slab level in metres from the Archicad model.
export const FLOORS = [
  { k: 'b', node: 'L-1', level: -4.2, h: 4.2, label: '−1', kind: 'торговля' },
  { k: '1', node: 'L01', level: 0.0, h: 4.3, label: '1', kind: 'торговля' },
  { k: '2', node: 'L02', level: 4.3, h: 3.05, label: '2', kind: 'жильё' },
  { k: '3', node: 'L03', level: 7.35, h: 3.15, label: '3', kind: 'жильё' },
  { k: '4', node: 'L04', level: 10.5, h: 3.15, label: '4', kind: 'жильё' },
  { k: '5', node: 'L05', level: 13.65, h: 3.15, label: '5', kind: 'жильё' },
  { k: '6', node: 'L06', level: 16.8, h: 3.15, label: '6', kind: 'жильё' },
  { k: '7', node: 'L07', level: 19.95, h: 3.15, label: '7', kind: 'жильё' },
  { k: '8', node: 'L08', level: 23.1, h: 3.15, label: '8', kind: 'жильё' },
  { k: '9', node: 'L09', level: 26.25, h: 3.15, label: '9', kind: 'жильё' },
  { k: 'ph', node: 'L10_mansard', level: 29.4, h: 3.15, label: 'М', kind: 'мансарда' },
  { k: 'roof', node: 'roof', level: 32.55, h: 3.4, label: '', kind: '' },
];
const PLAN_OF = { b: 'b', 1: 'f1', 2: 'typ', 3: 'typ', 4: 'typ', 5: 'typ', 6: 'typ', 7: 'typ', 8: 'typ', 9: 'f9', ph: 'ph' };
// Floor-plan image → model metres: plan spans W×H metres centred at (cx, cy); registered on the model's floor cuts.
export const PLAN_REG = { typ: [47.75, 27.3, 0.025, 0.425], f9: [47.75, 27.05, 0.025, 0.4], ph: [47.6, 27.25, 0, 0.4], f1: [46.0, 28.9, 1.25, 1.425], b: [50.05, 28.9, -0.025, 1.425] };
const HALF = [23.21, 13.38]; // building half-extents (model X, Y)
// улицы, парковка и тротуары вокруг дома — для машин и пешеходов (метры от центра дома: x — вдоль улицы Н. Абдуллоева, z — от двора к улице)
const TOWN = {
  roads: { h: { z: 29.5, x0: -130, x1: 84 }, v: { x: -34.35, z0: -109, z1: 79 } }, // оси улиц и где кончается асфальт модели
  parked: [ // [x, z, поворот в градусах]
    ...[0, 1, 2, 3, 4, 5, 6, 7, 8, 9].map((i) => [-13.9 + 3.536 * i, 19.35, -47]), // «ёлочка» перед магазинами
    ...[-19.65, -14.4, -9.15, -3.85, 1.4, 6.65].map((x) => [x, -20.05, 0]), // вдоль двора
    ...[-8.25, -2.75, 2.75, 8.25, 13.75].map((z) => [27.0, z, 90]), // восточный проезд
  ],
  paths: [ // [x1, z1, x2, z2, сколько человек]
    [-17, 15.3, 20.5, 15.3, 7], // вдоль магазинов
    [-150, 35.4, -42.5, 35.4, 5], [-26.5, 35.4, 150, 35.4, 9], // южный тротуар улицы
    [-150, 23.9, -42.5, 23.9, 4], [30, 22.9, 150, 22.9, 5], // северный тротуар улицы
    [-40.1, -150, -40.1, 21.5, 5], [-40.1, 38, -40.1, 150, 4], // вдоль боковой улицы
    [-28.6, -150, -28.6, -24, 3], [-28.6, 38, -28.6, 150, 3],
  ],
  standing: [[-7.6, 14.5, 20], [-6.8, 14.75, 200], [6.2, 14.4, 100], [13.4, 14.6, -30], [14.2, 14.3, 150], [-22.5, 21.5, 60], [-21.7, 21.8, 240]], // [x, z, куда смотрит]
};

// то же для настоящей карты (OpenStreetMap): дом стоит на углу ул. Н. Абдуллоева (z = 29,5) и боковой улицы (x = −34,35);
// северная улица квартала — z = −86,3, ул. И. Сомони — z = 108,5, за ней рынок (ряды от z = 119,5 до 166,5)
const TOWN_REAL = {
  routes: [
    { pts: [[-520, 29.5], [520, 29.5]], n: 8, main: 1 }, { pts: [[520, 29.5], [-520, 29.5]], n: 8, main: 1 }, // ул. Н. Абдуллоева
    { pts: [[-34.35, 520], [-34.35, -86.3], [430, -86.3]], n: 6 }, // боковая улица (со стороны ул. Борбад) → северная улица
    { pts: [[430, -86.3], [-34.35, -86.3], [-34.35, 520]], n: 6 },
  ],
  paths: [
    [-17, 15.3, 20.5, 15.3, 7], // вдоль магазинов дома
    [-190, 35.3, -42.5, 35.3, 5], [-26.5, 35.7, 186, 35.7, 8], // южный тротуар улицы
    [-190, 23.9, -42.5, 23.9, 4], [30, 22.9, 186, 22.9, 6], // северный тротуар улицы
    [-40.1, -78, -40.1, 21.5, 4], [-40.1, 38, -40.1, 190, 6], // вдоль боковой улицы
    [-28.6, -78, -28.6, -24, 3], [-28.6, 38, -28.6, 102, 5], [-28.6, 115, -28.6, 190, 4],
    [-24, 102.6, 186, 102.6, 6], [-22, 114.6, 147, 114.6, 9], // тротуары ул. И. Сомони, южный — вдоль рынка
    [-22, 130, 87.5, 130, 10], [-22, 143, 87.5, 143, 10], [-22, 156, 87.5, 156, 9], [30, 120, 30, 175.5, 6], // проходы рынка
  ],
};

// glTF: model X → X, model Y → −Z, model Z → Y. Bearing of model +Y is 336°.
export function bearingVec(b) { const a = (b - SITE.yardBearing) * D2R; return new V3(Math.sin(a), 0, -Math.cos(a)); }
function modelToWorld(x, y, z = 0) { return new V3(x, z, -y); }

/* NOAA solar position, local time at UTC+5 */
export function sunPos(year, month, day, hour, minute = 0) {
  const utcMs = Date.UTC(year, month - 1, day, hour, minute) - SITE.tz * 3600e3;
  const jd = utcMs / 86400e3 + 2440587.5; const T = (jd - 2451545) / 36525;
  const L0 = (280.46646 + T * (36000.76983 + 0.0003032 * T)) % 360;
  const M = 357.52911 + T * (35999.05029 - 0.0001537 * T); const e = 0.016708634 - T * (0.000042037 + 0.0000001267 * T);
  const Mr = M * D2R;
  const C = Math.sin(Mr) * (1.914602 - T * (0.004817 + 0.000014 * T)) + Math.sin(2 * Mr) * (0.019993 - 0.000101 * T) + Math.sin(3 * Mr) * 0.000289;
  const om = 125.04 - 1934.136 * T; const lam = L0 + C - 0.00569 - 0.00478 * Math.sin(om * D2R);
  const eps0 = 23 + (26 + (21.448 - T * (46.815 + T * (0.00059 - T * 0.001813))) / 60) / 60; const eps = eps0 + 0.00256 * Math.cos(om * D2R);
  const decl = Math.asin(Math.sin(eps * D2R) * Math.sin(lam * D2R));
  const y = Math.tan(eps * D2R / 2) ** 2; const L0r = L0 * D2R;
  const eqt = 4 / D2R * (y * Math.sin(2 * L0r) - 2 * e * Math.sin(Mr) + 4 * e * y * Math.sin(Mr) * Math.cos(2 * L0r) - 0.5 * y * y * Math.sin(4 * L0r) - 1.25 * e * e * Math.sin(2 * Mr));
  const mins = hour * 60 + minute; const tst = (((mins + eqt + 4 * SITE.lon - 60 * SITE.tz) % 1440) + 1440) % 1440;
  const ha = (tst / 4 - 180) * D2R; const lat = SITE.lat * D2R;
  const cz = Math.sin(lat) * Math.sin(decl) + Math.cos(lat) * Math.cos(decl) * Math.cos(ha);
  const el = 90 - Math.acos(clamp(cz, -1, 1)) / D2R;
  const az = (Math.atan2(Math.sin(ha), Math.cos(ha) * Math.sin(lat) - Math.tan(decl) * Math.cos(lat)) / D2R + 180 + 360) % 360;
  return { az, el };
}
export const DATES = { summer: [2026, 6, 21], equinox: [2026, 9, 22], winter: [2026, 12, 21], nov: [2026, 11, 21] };
export const TOD = { day: ['equinox', 12 * 60 + 30], dusk: ['nov', 16 * 60 + 15], blue: ['nov', 17 * 60 + 12], night: ['nov', 19 * 60 + 40] };

/* ---------- lighting look as a function of the sun's elevation ---------- */
const C = (h) => new THREE.Color(h);
const LOOKS = [ // el, zenith, horizon, ground, hemiSky, hemiGround, hemiI, sunCol, sunI, fog, glow, litFrac, exposure, bloom
  [-14, '#03060f', '#101a33', '#0a0c11', '#2a3658', '#06070a', 0.5, '#9fb3ff', 0.2, '#0c1224', 2.1, 0.44, 1.15, 0.42],
  [-5, '#122045', '#7a7396', '#1b1d24', '#5d6a92', '#1c1b20', 0.75, '#ffb48a', 0.0, '#4f4d66', 2.0, 0.4, 1.05, 0.4],
  [1, '#24396b', '#e09a78', '#5f5650', '#a99aae', '#3b3129', 0.9, '#ff9a5c', 1.7, '#a7837a', 1.8, 0.34, 1.0, 0.36],
  [9, '#3e639a', '#efbf98', '#a39c95', '#cfb9b0', '#4b4035', 1.0, '#ffbb80', 2.6, '#c9ab98', 1.1, 0.18, 1.0, 0.3],
  [22, '#3f74b6', '#b4cbe2', '#b9c0c4', '#d6e2ef', '#5f5a4f', 1.05, '#fff1e0', 2.9, '#bccbd9', 0, 0, 1.0, 0.22],
  [60, '#3168ae', '#a9c2de', '#bcc3c7', '#dce7f2', '#67624f', 1.1, '#fff6ec', 3.1, '#b7c7d8', 0, 0, 1.0, 0.22],
];
function look(el) {
  let i = 0; while (i < LOOKS.length - 2 && el > LOOKS[i + 1][0]) i++;
  const a = LOOKS[i], b = LOOKS[i + 1]; const t = clamp((el - a[0]) / (b[0] - a[0]), 0, 1);
  const col = (k) => C(a[k]).lerp(C(b[k]), t); const num = (k) => lerp(a[k], b[k], t);
  return { zenith: col(1), horizon: col(2), ground: col(3), hemiSky: col(4), hemiGround: col(5), hemiI: num(6), sunCol: col(7), sunI: num(8), fog: col(9), glow: num(10), lit: num(11), exposure: num(12), bloom: num(13) };
}

/* ---------- model loading (gzip + base64 GLB inside a JSON asset, no wasm decoders) ---------- */
const models = new Map();
export function loadModel(url) {
  if (!models.has(url)) {
    models.set(url, (async () => {
      const j = await (await fetch(url)).json();
      const bin = Uint8Array.from(atob(j.glb), (c) => c.charCodeAt(0));
      const buf = await new Response(new Blob([bin]).stream().pipeThrough(new DecompressionStream('gzip'))).arrayBuffer();
      const gltf = await new Promise((res, rej) => new GLTFLoader().parse(buf, '', res, rej));
      gltf.scene.updateMatrixWorld(true);
      // flat-shaded meshes still need a normal attribute: three's shadow lookup normalises it (zero → NaN, no shadows)
      gltf.scene.traverse((o) => { if (o.isMesh && !o.geometry.attributes.normal) o.geometry.computeVertexNormals(); });
      return gltf;
    })());
  }
  return models.get(url);
}

const planTex = new Map();
function loadPlanTexture(url) {
  if (!planTex.has(url)) planTex.set(url, new Promise((res) => {
    const im = new Image(); im.decoding = 'async';
    im.onload = () => {
      const sc = Math.min(1, 2048 / im.naturalWidth); const c = document.createElement('canvas'); c.width = Math.round(im.naturalWidth * sc); c.height = Math.round(im.naturalHeight * sc);
      const g = c.getContext('2d'); g.drawImage(im, 0, 0, c.width, c.height); g.globalCompositeOperation = 'source-in'; g.fillStyle = '#F3E9D6'; g.fillRect(0, 0, c.width, c.height);
      const t = new THREE.CanvasTexture(c); t.colorSpace = THREE.SRGBColorSpace; t.anisotropy = 4; res(t);
    };
    im.onerror = () => res(null); im.src = url;
  }));
  return planTex.get(url);
}

/* ---------- shared renderer for the page ---------- */
const R = { gl: null, stages: new Set(), idleT: 0, pmrem: null };
function renderer() {
  if (R.gl && !R.gl.getContext().isContextLost()) return R.gl;
  if (R.gl) { try { R.gl.dispose(); } catch (e) { /* lost */ } }
  const cv = document.createElement('canvas');
  let r;
  try { r = new THREE.WebGLRenderer({ canvas: cv, antialias: true, alpha: false, powerPreference: 'high-performance' }); } catch (e) { return null; }
  r.outputColorSpace = THREE.SRGBColorSpace; r.toneMapping = THREE.ACESFilmicToneMapping; r.localClippingEnabled = true;
  r.shadowMap.enabled = true; r.shadowMap.type = THREE.PCFSoftShadowMap; r.shadowMap.autoUpdate = false;
  cv.addEventListener('webglcontextlost', (e) => { e.preventDefault(); release(); });
  R.gl = r; R.pmrem = new THREE.PMREMGenerator(r);
  R.stages.forEach((s) => s._onRenderer());
  return r;
}
function release() {
  if (!R.gl) return;
  R.stages.forEach((s) => s._dropGpu());
  try { R.pmrem.dispose(); R.gl.dispose(); R.gl.forceContextLoss(); } catch (e) { /* already lost */ }
  R.gl = null; R.pmrem = null;
}
function idleCheck() {
  clearTimeout(R.idleT);
  R.idleT = setTimeout(() => {
    const busy = [...R.stages].some((s) => s.visible && (s.hover || s.animating()));
    if (busy) idleCheck(); else release();
  }, 20000);
}

/* ---------- sky dome ---------- */
function makeSky() {
  const mat = new THREE.ShaderMaterial({
    side: THREE.BackSide, depthWrite: false, fog: false,
    uniforms: { uZen: { value: new THREE.Color() }, uHor: { value: new THREE.Color() }, uGnd: { value: new THREE.Color() }, uSun: { value: new V3(0, 1, 0) }, uSunCol: { value: new THREE.Color() }, uSunA: { value: 0 }, uStars: { value: 0 } },
    vertexShader: 'varying vec3 vDir; void main(){ vDir = normalize(position); vec4 p = projectionMatrix * modelViewMatrix * vec4(position,1.0); gl_Position = p.xyww; }',
    fragmentShader: `varying vec3 vDir; uniform vec3 uZen, uHor, uGnd, uSun, uSunCol; uniform float uSunA, uStars;
      float h3(vec3 p){ return fract(sin(dot(p, vec3(127.1,311.7,74.7)))*43758.5453); }
      void main(){ vec3 d = normalize(vDir); float y = d.y;
        vec3 c = mix(uHor, uZen, pow(clamp(y,0.0,1.0), 0.48));
        c += uHor * 0.35 * exp(-max(y,0.0) * 18.0);
        c = mix(c, uGnd, smoothstep(0.0, -0.08, y));
        float s = max(dot(d, normalize(uSun)), 0.0);
        c += uSunCol * (pow(s, 6.0) * 0.35 + pow(s, 64.0) * 0.9 + pow(s, 900.0) * 6.0) * uSunA;
        if (uStars > 0.0 && y > 0.05) { vec3 q = floor(d * 420.0); float st = step(0.9975, h3(q)); c += vec3(0.9,0.92,1.0) * st * uStars * smoothstep(0.05, 0.4, y) * (0.4 + 0.6*h3(q+1.0)); }
        gl_FragColor = vec4(c * 1.35, 1.0);
        #include <tonemapping_fragment>
        #include <colorspace_fragment>
      }`,
  });
  const m = new THREE.Mesh(new THREE.SphereGeometry(1500, 48, 24), mat); m.frustumCulled = false; m.renderOrder = -10;
  return m;
}

/* ---------- material patch: lit windows, highlight, dimming, section caps ---------- */
function patchMaterial(mat, fu, gu, isGlass) {
  mat.onBeforeCompile = (sh) => {
    Object.assign(sh.uniforms, { uGlow: gu.uGlow, uLitFrac: gu.uLitFrac, uLit: fu.uLit, uHi: fu.uHi, uDim: fu.uDim, uOff: fu.uOff, uShop: fu.uShop, uCap: gu.uCap });
    sh.vertexShader = sh.vertexShader.replace('#include <common>', '#include <common>\nvarying vec3 vWPos;')
      .replace('#include <worldpos_vertex>', '#include <worldpos_vertex>\nvWPos = (modelMatrix * vec4(transformed, 1.0)).xyz;');
    let f = sh.fragmentShader.replace('#include <common>', `#include <common>
varying vec3 vWPos; uniform float uGlow, uLitFrac, uLit, uHi, uDim, uOff, uShop; uniform vec3 uCap;
float lvH(vec3 p){ return fract(sin(dot(p, vec3(12.9898,78.233,37.719)))*43758.5453); }`);
    const glow = isGlass ? `
      vec3 lp = vec3(vWPos.x, vWPos.y - uOff, vWPos.z);
      vec3 cell = floor(vec3(lp.x / 1.85, (lp.y + 0.3) / 3.15, lp.z / 1.85));
      float r = lvH(cell), r2 = lvH(cell + 17.3);
      float on = step(1.0 - uLitFrac, r) * step(r2, uLit);
      float lit = max(on, uShop * step(r2, uLit));
      vec3 warm = mix(vec3(1.0,0.58,0.26), vec3(1.0,0.82,0.58), fract(r*7.0));
      totalEmissiveRadiance += warm * lit * uGlow * (0.6 + 0.5*r);` : '';
    f = f.replace('#include <emissivemap_fragment>', `#include <emissivemap_fragment>${glow}
      totalEmissiveRadiance += vec3(0.79,0.62,0.38) * uHi * 0.28;`);
    f = f.replace('#include <dithering_fragment>', `#include <dithering_fragment>
      gl_FragColor.rgb = mix(gl_FragColor.rgb, gl_FragColor.rgb * 0.18 + vec3(0.012,0.014,0.018), uDim);
      if (!gl_FrontFacing) gl_FragColor = vec4(uCap, 1.0);
      if (any(isnan(gl_FragColor.rgb)) || any(isinf(gl_FragColor.rgb))) gl_FragColor.rgb = uCap;
      gl_FragColor.rgb = clamp(gl_FragColor.rgb, 0.0, 64.0);`);
    sh.fragmentShader = f;
  };
  mat.customProgramCacheKey = () => (isGlass ? 'lv-g' : 'lv-s') + (mat.flatShading ? 'f' : '');
}

/* ---------- procedural trees and lamps ---------- */
function rng(seed) { let s = seed >>> 0; return () => { s = (s * 1664525 + 1013904223) >>> 0; return s / 4294967296; }; }
function buildTrees(site, rand) {
  const tris = []; let total = 0; const a = new V3(), b = new V3(), c = new V3();
  site.traverse((o) => {
    if (!o.isMesh) return;
    const mats = Array.isArray(o.material) ? o.material : [o.material];
    if (!mats.some((m) => /трава/i.test(m.name || ''))) return;
    const pos = o.geometry.attributes.position, idx = o.geometry.index;
    const n = idx ? idx.count / 3 : pos.count / 3;
    for (let i = 0; i < n; i++) {
      const i0 = idx ? idx.getX(i * 3) : i * 3, i1 = idx ? idx.getX(i * 3 + 1) : i * 3 + 1, i2 = idx ? idx.getX(i * 3 + 2) : i * 3 + 2;
      a.fromBufferAttribute(pos, i0).applyMatrix4(o.matrixWorld); b.fromBufferAttribute(pos, i1).applyMatrix4(o.matrixWorld); c.fromBufferAttribute(pos, i2).applyMatrix4(o.matrixWorld);
      const ar = new V3().subVectors(b, a).cross(new V3().subVectors(c, a)); const area = ar.length() / 2;
      if (area < 0.5 || Math.abs(ar.normalize().y) < 0.8) continue;
      total += area; tris.push([a.clone(), b.clone(), c.clone(), total]);
    }
  });
  const pts = [];
  if (!tris.length) return pts;
  const ok = (p) => {
    const mx = p.x, my = -p.z;
    if (Math.abs(mx) < HALF[0] + 3.5 && Math.abs(my) < HALF[1] + 3.5) return false;
    if (Math.hypot(mx, my) > 95) return false;
    return pts.every((q) => (q.x - p.x) ** 2 + (q.z - p.z) ** 2 > 30);
  };
  for (let k = 0; k < 2400 && pts.length < 90; k++) {
    const r = rand() * total; let lo = 0, hi = tris.length - 1;
    while (lo < hi) { const mid = (lo + hi) >> 1; if (tris[mid][3] < r) lo = mid + 1; else hi = mid; }
    const [p, q, s] = tris[lo]; let u = rand(), v = rand(); if (u + v > 1) { u = 1 - u; v = 1 - v; }
    const pt = p.clone().add(q.clone().sub(p).multiplyScalar(u)).add(s.clone().sub(p).multiplyScalar(v));
    if (ok(pt)) pts.push(pt);
  }
  return pts;
}
function treeMeshes(pts, rand) {
  const g = new THREE.Group();
  if (!pts.length) return g;
  const crownGeo = (() => {
    const parts = [[0, 0, 0, 1], [0.55, 0.45, 0.2, 0.72], [-0.5, 0.35, -0.25, 0.7], [0.1, 0.85, -0.1, 0.62]].map(([x, y, z, s]) => {
      const ge = new THREE.IcosahedronGeometry(s, 1); ge.translate(x, y, z); return ge;
    });
    const merged = mergeGeos(parts); merged.scale(1.9, 1.75, 1.9); merged.translate(0, 4.4, 0); return merged;
  })();
  const trunkGeo = new THREE.CylinderGeometry(0.11, 0.16, 3.6, 6); trunkGeo.translate(0, 1.8, 0);
  const crowns = new THREE.InstancedMesh(crownGeo, new THREE.MeshStandardMaterial({ color: '#ffffff', roughness: 0.95, flatShading: true }), pts.length);
  const trunks = new THREE.InstancedMesh(trunkGeo, new THREE.MeshStandardMaterial({ color: '#a9a39b', roughness: 1, flatShading: true }), pts.length);
  const m = new THREE.Matrix4(), q = new THREE.Quaternion(), s = new V3(); const col = new THREE.Color();
  const greens = ['#e4e8df', '#dbe1d6', '#eceee8', '#d3dbcd', '#e0e5da'];
  pts.forEach((p, i) => {
    const sc = 0.75 + rand() * 0.55; q.setFromAxisAngle(new V3(0, 1, 0), rand() * 6.28); s.set(sc, sc * (0.9 + rand() * 0.3), sc);
    m.compose(p, q, s); crowns.setMatrixAt(i, m); trunks.setMatrixAt(i, m);
    col.set(greens[Math.floor(rand() * greens.length)]); crowns.setColorAt(i, col);
  });
  crowns.castShadow = trunks.castShadow = true; crowns.receiveShadow = true;
  g.add(crowns, trunks); g.userData.crowns = crowns;
  return g;
}
function mergeGeos(list) {
  let n = 0; list.forEach((g) => { n += (g.index ? g.toNonIndexed() : g).attributes.position.count; });
  const pos = new Float32Array(n * 3); let o = 0;
  list.forEach((g) => { const p = (g.index ? g.toNonIndexed() : g).attributes.position.array; pos.set(p, o); o += p.length; });
  const out = new THREE.BufferGeometry(); out.setAttribute('position', new THREE.BufferAttribute(pos, 3)); out.computeVertexNormals(); return out;
}
/* ---------- реалистичные деревья: фото дерева на двух скрещённых плоскостях + мягкая тень ---------- */
function spriteTrees(pts, rand, url, onLoad, topUrl) {
  // фото дерева на трёх скрещённых плоскостях + два горизонтальных слоя листвы (чтобы крона была объёмной и при взгляде сверху) + мягкая тень
  const g = new THREE.Group(); if (!pts.length) return g; const n = pts.length;
  const quad = new THREE.PlaneGeometry(1, 1); quad.translate(0, 0.5, 0);
  const mat = new THREE.MeshBasicMaterial({ alphaTest: 0.5, side: THREE.DoubleSide, color: '#ffffff' }); mat.visible = false;
  new THREE.TextureLoader().load(url, (t) => { t.colorSpace = THREE.SRGBColorSpace; t.anisotropy = 4; mat.map = t; mat.visible = true; mat.needsUpdate = true; onLoad(); });
  const planes = new THREE.InstancedMesh(quad, mat, n * 3);
  const sc = document.createElement('canvas'); sc.width = sc.height = 64; const c2 = sc.getContext('2d');
  const gr = c2.createRadialGradient(32, 32, 0, 32, 32, 32); gr.addColorStop(0, 'rgba(0,0,0,0.75)'); gr.addColorStop(0.6, 'rgba(0,0,0,0.3)'); gr.addColorStop(1, 'rgba(0,0,0,0)'); c2.fillStyle = gr; c2.fillRect(0, 0, 64, 64);
  const blobMat = new THREE.MeshBasicMaterial({ map: new THREE.CanvasTexture(sc), transparent: true, depthWrite: false, opacity: 0.45, toneMapped: false });
  const blobs = new THREE.InstancedMesh(new THREE.PlaneGeometry(1, 1).rotateX(-Math.PI / 2), blobMat, n); blobs.renderOrder = 1;
  let caps = null, tm = null;
  if (topUrl) {
    tm = new THREE.MeshBasicMaterial({ alphaTest: 0.5, side: THREE.DoubleSide, color: '#ffffff' }); tm.visible = false;
    new THREE.TextureLoader().load(topUrl, (t) => { t.colorSpace = THREE.SRGBColorSpace; tm.map = t; tm.userData.ready = true; tm.needsUpdate = true; onLoad(); });
    caps = new THREE.InstancedMesh(new THREE.PlaneGeometry(1, 1).rotateX(-Math.PI / 2), tm, n * 2);
  }
  const m = new THREE.Matrix4(), q = new THREE.Quaternion(), up = new V3(0, 1, 0), tone = new THREE.Color();
  pts.forEach((p, i) => {
    const h = p.h || 7.5 + rand() * 4, w = h * 1.18, ry = rand() * Math.PI;
    tone.setHSL(0.27 + rand() * 0.05, 0.12 * rand(), 0.78 + rand() * 0.22);
    for (let k = 0; k < 3; k++) { q.setFromAxisAngle(up, ry + k * Math.PI / 3); m.compose(p, q, new V3(w, h, 1)); planes.setMatrixAt(i * 3 + k, m); planes.setColorAt(i * 3 + k, tone); }
    if (caps) {
      q.setFromAxisAngle(up, ry); m.compose(new V3(p.x, p.y + h * 0.56, p.z), q, new V3(w * 0.84, 1, w * 0.84)); caps.setMatrixAt(i * 2, m); caps.setColorAt(i * 2, tone);
      q.setFromAxisAngle(up, ry + 1.9); m.compose(new V3(p.x, p.y + h * 0.76, p.z), q, new V3(w * 0.6, 1, w * 0.6)); caps.setMatrixAt(i * 2 + 1, m); caps.setColorAt(i * 2 + 1, tone);
    }
    q.identity(); m.compose(new V3(p.x, p.y + 0.06, p.z), q, new V3(w * 1.05, 1, w * 1.05)); blobs.setMatrixAt(i, m);
  });
  g.add(blobs, planes); g.userData = { spriteMat: mat, blobMat };
  if (caps) { g.add(caps); g.userData.topMat = tm; }
  return g;
}
function glowTexture() {
  const c = document.createElement('canvas'); c.width = c.height = 128; const g = c.getContext('2d');
  const gr = g.createRadialGradient(64, 64, 0, 64, 64, 64); gr.addColorStop(0, 'rgba(255,190,120,0.9)'); gr.addColorStop(0.35, 'rgba(255,160,90,0.35)'); gr.addColorStop(1, 'rgba(255,140,70,0)');
  g.fillStyle = gr; g.fillRect(0, 0, 128, 128); const t = new THREE.CanvasTexture(c); t.colorSpace = THREE.SRGBColorSpace; return t;
}
function buildLamps(site) {
  const ray = new THREE.Raycaster(); const meshes = []; site.traverse((o) => { if (o.isMesh) meshes.push(o); });
  const spots = [];
  const ring = (ox, oy, step) => {
    for (let x = -HALF[0] - ox; x <= HALF[0] + ox + 0.01; x += step) { spots.push([x, -HALF[1] - oy]); spots.push([x, HALF[1] + oy]); }
    for (let y = -HALF[1] - oy + step; y < HALF[1] + oy - 0.01; y += step) { spots.push([-HALF[0] - ox, y]); spots.push([HALF[0] + ox, y]); }
  };
  ring(5, 5.5, 9.5);
  const pts = [];
  spots.forEach(([x, y]) => {
    const p = modelToWorld(x, y, 60); ray.set(p, new V3(0, -1, 0));
    const h = ray.intersectObjects(meshes, false)[0];
    if (!h) return;
    const mats = Array.isArray(h.object.material) ? h.object.material : [h.object.material];
    const nm = (mats[h.face?.materialIndex || 0] || mats[0]).name || '';
    if (/асфальт/i.test(nm)) return;
    pts.push(h.point.clone());
  });
  const g = new THREE.Group(); if (!pts.length) return g;
  const poleGeo = new THREE.CylinderGeometry(0.05, 0.07, 4.2, 6); poleGeo.translate(0, 2.1, 0);
  const headGeo = new THREE.BoxGeometry(0.34, 0.16, 0.34); headGeo.translate(0, 4.25, 0);
  const poles = new THREE.InstancedMesh(poleGeo, new THREE.MeshStandardMaterial({ color: '#1d1f22', roughness: 0.5, metalness: 0.6 }), pts.length);
  const headMat = new THREE.MeshStandardMaterial({ color: '#2a2622', emissive: new THREE.Color('#ffb36b'), emissiveIntensity: 0 });
  const heads = new THREE.InstancedMesh(headGeo, headMat, pts.length);
  const pools = new THREE.InstancedMesh(new THREE.PlaneGeometry(9, 9).rotateX(-Math.PI / 2), new THREE.MeshBasicMaterial({ map: glowTexture(), transparent: true, depthWrite: false, blending: THREE.AdditiveBlending, opacity: 0, toneMapped: false }), pts.length);
  const m = new THREE.Matrix4();
  pts.forEach((p, i) => { m.makeTranslation(p.x, p.y, p.z); poles.setMatrixAt(i, m); heads.setMatrixAt(i, m); m.makeTranslation(p.x, p.y + 0.06, p.z); pools.setMatrixAt(i, m); });
  poles.castShadow = true; pools.renderOrder = 2;
  g.add(poles, heads, pools); g.userData = { headMat, pools };
  return g;
}

/* ---------- generic surroundings: low blocks and trees fading into the haze (illustrative) ---------- */
function buildContext(rand, gu) {
  const g = new THREE.Group(); const blocks = []; const trees = [];
  const inRoad = (x, y) => Math.abs(y + 32) < 15 || Math.abs(x + 41) < 13 || Math.abs(x - 64) < 9;
  const free = (x, y, rr) => blocks.every((b) => Math.hypot(b[0] - x, b[1] - y) > rr + b[5]);
  for (let k = 0; k < 900 && blocks.length < 150; k++) {
    const r = 118 + Math.pow(rand(), 0.8) * 470, a = rand() * Math.PI * 2; const x = Math.cos(a) * r, y = Math.sin(a) * r;
    const w = 12 + rand() * 20, d = 10 + rand() * 14, h = 6 + Math.floor(rand() * 4) * 3.1 + (rand() < 0.12 ? 9 : 0);
    const rad = Math.hypot(w, d) / 2;
    if (inRoad(x, y) || Math.abs(x) < 70 && Math.abs(y) < 55 || !free(x, y, rad + 4)) continue;
    blocks.push([x, y, w, d, h, rad]);
  }
  for (let k = 0; k < 1500 && trees.length < 260; k++) {
    const r = 70 + rand() * 300, a = rand() * Math.PI * 2; const x = Math.cos(a) * r, y = Math.sin(a) * r;
    if (Math.abs(x) < 62 && Math.abs(y) < 48) continue;
    if (inRoad(x, y) || !free(x, y, 3)) continue;
    trees.push(modelToWorld(x, y, -0.6));
  }
  const geo = new THREE.BoxGeometry(1, 1, 1); geo.translate(0, 0.5, 0);
  const mat = new THREE.MeshStandardMaterial({ color: '#5d5853', roughness: 0.92 });
  mat.onBeforeCompile = (sh) => {
    Object.assign(sh.uniforms, { uGlow: gu.uGlow, uLitFrac: gu.uLitFrac });
    sh.vertexShader = sh.vertexShader.replace('#include <common>', '#include <common>\nvarying vec3 vWP; varying vec3 vWN;').replace('#include <worldpos_vertex>', '#include <worldpos_vertex>\nvec4 wp4 = vec4(transformed, 1.0);\n#ifdef USE_INSTANCING\nwp4 = instanceMatrix * wp4;\nvWN = normalize(mat3(modelMatrix) * mat3(instanceMatrix) * objectNormal);\n#else\nvWN = normalize(mat3(modelMatrix) * objectNormal);\n#endif\nvWP = (modelMatrix * wp4).xyz;');
    sh.fragmentShader = sh.fragmentShader.replace('#include <common>', '#include <common>\nvarying vec3 vWP; varying vec3 vWN; uniform float uGlow, uLitFrac;\nfloat cH(vec3 p){ return fract(sin(dot(p, vec3(12.9898,78.233,37.719)))*43758.5453); }')
      .replace('#include <emissivemap_fragment>', `#include <emissivemap_fragment>
        float vert = 1.0 - step(0.5, abs(vWN.y));
        vec2 uv = vec2(dot(vWP.xz, normalize(vec2(-vWN.z, vWN.x) + 1e-5)), vWP.y + 1.42);
        vec2 cl = floor(vec2(uv.x / 2.6, uv.y / 3.1)); vec2 fr = fract(vec2(uv.x / 2.6, uv.y / 3.1));
        float win = step(0.25, fr.x) * step(fr.x, 0.75) * step(0.3, fr.y) * step(fr.y, 0.8) * step(1.0, cl.y);
        float rr = cH(vec3(cl, floor(vWP.x * 0.05) + floor(vWP.z * 0.05) * 7.0));
        totalEmissiveRadiance += vec3(1.0,0.66,0.36) * vert * win * step(1.0 - uLitFrac * 0.55, rr) * uGlow * 0.32;
        diffuseColor.rgb *= mix(1.0, 0.82, vert * win);`);
  };
  const im = new THREE.InstancedMesh(geo, mat, blocks.length); const m = new THREE.Matrix4(), q = new THREE.Quaternion();
  blocks.forEach((b, i) => { q.setFromAxisAngle(new V3(0, 1, 0), (rand() - 0.5) * 0.08); m.compose(modelToWorld(b[0], b[1], -1.4), q, new V3(b[2], b[4], b[3])); im.setMatrixAt(i, m); });
  im.receiveShadow = true; g.add(im);
  const tg = treeMeshes(trees, rand); g.add(tg); g.userData.crowns = tg.userData.crowns;
  return g;
}

/* ---------- stage ---------- */
let ZID = 0;
export class Stage {
  constructor(canvas, opts = {}) {
    this.view = canvas; this.ctx = canvas.getContext('2d'); this.opts = opts; this.mode = opts.mode || 'explore';
    this.cb = { floor: opts.onFloor || (() => {}), apt: opts.onApt || (() => {}), free: opts.onFree || (() => {}), ready: opts.onReady || (() => {}), time: opts.onTime || (() => {}) };
    this.st = { exploded: false, open: false, floor: null, apt: '', enter: false, view: 'corner', tod: 'dusk', t: 1, date: 'equinox', minutes: 720, play: false, hoverApt: '' };
    this.cam = new THREE.PerspectiveCamera(30, 1, 0.5, 4000);
    this.orb = { b: 120, el: 22, r: 105, ty: 15, tx: 0, tz: 0 };
    this.goal = { ...this.orb }; this.dirty = true; this.visible = true; this.hover = false; this.ready = false; this.lastSunKey = '';
    this.size = [0, 0]; this._raf = 0;
    R.stages.add(this);
    this._io = new IntersectionObserver((es) => { this.visible = es[es.length - 1].isIntersecting; if (this.visible) this.kick(); else this._sleepSoon(); });
    this._io.observe(canvas);
    this._bind();
    loadModel(opts.model).then((g) => this._build(g)).catch((e) => { this.failed = String(e && e.message || e); if (opts.onError) opts.onError(this.failed); });
  }
  _sleepSoon() { clearTimeout(this._st); this._st = setTimeout(() => { if (![...R.stages].some((s) => s.visible)) release(); }, 1500); }
  // Карта участка: что лежит сверху в точке (x, z) и на какой высоте. Считается один раз — сетка 0,5 м по всем покрытиям модели.
  // Возвращает null (участка здесь нет) или { k: 1 — газон (в сцене скрыт, под ним снимок) | 2 — асфальт, плитка, постройки, y }.
  siteAt(x, z) {
    if (!this.site) return null;
    if (!this._sm) {
      const cell = 0.5, bb = new THREE.Box3().setFromObject(this.site), x0 = Math.floor(bb.min.x) - 1, z0 = Math.floor(bb.min.z) - 1;
      const W = Math.ceil((bb.max.x - x0) / cell) + 2, H = Math.ceil((bb.max.z - z0) / cell) + 2, hy = new Float32Array(W * H).fill(-1e9), kind = new Uint8Array(W * H);
      const a = new V3(), b = new V3(), c = new V3();
      this.site.traverse((o) => {
        if (!o.isMesh) return; const mats = Array.isArray(o.material) ? o.material : [o.material], g = o.geometry, pos = g.attributes.position, idx = g.index;
        const groups = g.groups && g.groups.length ? g.groups : [{ start: 0, count: idx ? idx.count : pos.count, materialIndex: 0 }];
        groups.forEach((gr) => {
          const k = /трава/i.test((mats[gr.materialIndex || 0] || mats[0]).name || '') ? 1 : 2, end = Math.min(gr.start + gr.count, idx ? idx.count : pos.count);
          for (let i = gr.start; i + 2 < end; i += 3) {
            a.fromBufferAttribute(pos, idx ? idx.getX(i) : i).applyMatrix4(o.matrixWorld); b.fromBufferAttribute(pos, idx ? idx.getX(i + 1) : i + 1).applyMatrix4(o.matrixWorld); c.fromBufferAttribute(pos, idx ? idx.getX(i + 2) : i + 2).applyMatrix4(o.matrixWorld);
            const den = (b.z - c.z) * (a.x - c.x) + (c.x - b.x) * (a.z - c.z); if (Math.abs(den) < 1e-4) continue; // вертикальные стенки и ограждения не считаем
            const i0 = Math.max(0, Math.floor((Math.min(a.x, b.x, c.x) - x0) / cell)), i1 = Math.min(W - 1, Math.ceil((Math.max(a.x, b.x, c.x) - x0) / cell));
            const j0 = Math.max(0, Math.floor((Math.min(a.z, b.z, c.z) - z0) / cell)), j1 = Math.min(H - 1, Math.ceil((Math.max(a.z, b.z, c.z) - z0) / cell));
            for (let j = j0; j <= j1; j++) for (let ii = i0; ii <= i1; ii++) {
              const px = x0 + ii * cell, pz = z0 + j * cell, u = ((b.z - c.z) * (px - c.x) + (c.x - b.x) * (pz - c.z)) / den, v = ((c.z - a.z) * (px - c.x) + (a.x - c.x) * (pz - c.z)) / den, w = 1 - u - v;
              if (u < -0.02 || v < -0.02 || w < -0.02) continue;
              const y = u * a.y + v * b.y + w * c.y, q = j * W + ii; if (y > hy[q]) { hy[q] = y; kind[q] = k; }
            }
          }
        });
      });
      this._sm = { cell, x0, z0, W, H, hy, kind };
    }
    const m = this._sm, ii = Math.round((x - m.x0) / m.cell), j = Math.round((z - m.z0) / m.cell); if (ii < 0 || j < 0 || ii >= m.W || j >= m.H) return null;
    const k = m.kind[j * m.W + ii]; return k ? { k, y: m.hy[j * m.W + ii] } : null;
  }
  _build(gltf) {
    this.envWait = 0; this.t0 = performance.now(); // окружение (снимок, деревья, горизонт) догружается картинками — первый кадр ждёт их
    const scene = new THREE.Scene(); this.scene = scene;
    this.gu = { uGlow: { value: 0 }, uLitFrac: { value: 0 }, uCap: { value: new THREE.Color('#2a2b2e') } };
    const root = gltf.scene.clone(true); scene.add(root); root.updateMatrixWorld(true);
    this.floors = FLOORS.map((F, i) => {
      const node = root.getObjectByName(F.node);
      const fu = { uLit: { value: 1 }, uHi: { value: 0 }, uDim: { value: 0 }, uOff: { value: 0 }, uShop: { value: F.k === '1' || F.k === 'b' ? 0.75 : 0 } };
      const fl = { ...F, i, node, fu, base: node ? node.position.clone() : new V3(), off: 0, offGoal: 0, dim: 0, dimGoal: 0, clip: new THREE.Plane(new V3(0, -1, 0), 1e5), cut: false, mats: [] };
      if (node) node.traverse((o) => {
        if (!o.isMesh) return; o.castShadow = true; o.receiveShadow = true; o.userData.floor = F.k;
        const list = (Array.isArray(o.material) ? o.material : [o.material]).map((m) => {
          const glass = /стекло|glass/i.test(m.name || '');
          const c = m.clone(); c.side = THREE.FrontSide; c.clippingPlanes = [];
          if (glass) { c.color = new THREE.Color('#0b1116'); c.roughness = 0.06; c.metalness = 0.0; c.envMapIntensity = 1.25; }
          else c.envMapIntensity = 0.55;
          patchMaterial(c, fu, this.gu, glass); fl.mats.push(c); return c;
        });
        o.material = Array.isArray(o.material) ? list : list[0];
      });
      fl.box = node ? new THREE.Box3().setFromObject(node) : null;
      return fl;
    });
    this.byK = Object.fromEntries(this.floors.map((f) => [f.k, f]));
    const site = root.getObjectByName('site'); this.site = site;
    if (site) site.traverse((o) => { if (o.isMesh) { o.receiveShadow = true; const ms = Array.isArray(o.material) ? o.material : [o.material]; ms.forEach((m) => { m.envMapIntensity = 0.35; }); } });
    const rand = rng(1337);
    const photoMode = !!(this.opts.groundImg || this.opts.hideGrass);
    // с фото местности деревья оставляем только рядом с домом, а условные газоны участка скрываем — их заменяет снимок
    const nearHouse = (p) => Math.abs(p.x) < HALF[0] + 36 && Math.abs(p.z) < HALF[1] + 36;
    // деревья самой модели не должны стоять в соседних зданиях и в рядах рынка
    const bb = (this.opts.blocks || []).filter((b) => !b.far).map((b) => { const xs = b.p.map((q) => q[0]), zs = b.p.map((q) => q[1]); return [Math.min(...xs) - 2.5, Math.min(...zs) - 2.5, Math.max(...xs) + 2.5, Math.max(...zs) + 2.5]; });
    const clearOfBlocks = (p) => !bb.some((r) => p.x > r[0] && p.x < r[2] && p.z > r[1] && p.z < r[3]);
    const treePts = site ? (photoMode ? buildTrees(site, rand).filter(nearHouse).filter(clearOfBlocks).slice(0, 26) : buildTrees(site, rand).slice(0, 44)) : [];
    if (this.opts.groundImg && this.opts.treePts && site) {
      // деревья стоят там, где на снимке зелень: [x, z, радиус кроны, …] в метрах от центра дома; соседние плитки снимка зеркальны — деревья тоже
      const tp = this.opts.treePts, h2 = (this.opts.groundHalf || 200) * 2;
      const onSite = (x, z) => { // дороги, тротуары и парковка участка — без деревьев
        if (Math.abs(x) < HALF[0] + 4 && Math.abs(z) < HALF[1] + 4) return true;
        const m = this.siteAt(x, z); return !!m && m.k === 2;
      };
      const near = treePts.map((p) => [p.x, p.z]); const hp = this.opts.housePts || [];
      const inHouse = (x, z) => { for (let k = 0; k < hp.length; k += 4) if (x > hp[k] - 0.8 && x < hp[k + 2] + 0.8 && z > hp[k + 1] - 0.8 && z < hp[k + 3] + 0.8) return true; return false; };
      const TT = Math.ceil((540 + h2 / 2) / h2), keepFar = clamp(0.6 * (h2 / 400) ** 2 * 1.6, 0.25, 0.6);
      for (let ti = -TT; ti <= TT; ti++) for (let tj = -TT; tj <= TT; tj++) for (let i = 0; i < tp.length; i += 3) {
        if (inHouse(tp[i], tp[i + 1])) continue;
        const x = ti * h2 + (ti & 1 ? -tp[i] : tp[i]), z = tj * h2 + (tj & 1 ? -tp[i + 1] : tp[i + 1]), r = tp[i + 2];
        const far = ti || tj; if (far && (x * x + z * z > 540 * 540 || rand() > keepFar)) continue;
        if (!far && (onSite(x, z) || near.some((q) => (q[0] - x) ** 2 + (q[1] - z) ** 2 < 36))) continue;
        const p = new V3(x, -1.41, z); p.h = 3.7 + r * 1.05 + rand() * 0.9; treePts.push(p);
      }
    }
    if (site && photoMode) site.traverse((o) => { if (o.isMesh) (Array.isArray(o.material) ? o.material : [o.material]).forEach((m) => { if (/трава/i.test(m.name || '')) m.visible = false; else if (this.opts.blocks && /асфальт/i.test(m.name || '')) m.color.set('#4b4e53'); }); }); // асфальт модели — ближе к асфальту на снимке
    this.trees = !treePts.length ? new THREE.Group() : this.opts.treeImg ? (this.envWait += this.opts.treeTopImg ? 2 : 1, spriteTrees(treePts, rand, this.opts.treeImg, () => { this.envWait--; this._moving = true; this.kick(); }, this.opts.treeTopImg)) : treeMeshes(treePts, rand);
    scene.add(this.trees);
    this.lamps = site ? buildLamps(site) : new THREE.Group(); scene.add(this.lamps);
    this.ctxG = new THREE.Group(); scene.add(this.ctxG); // соседние «коробки» и дальние деревья убраны: дом стоит на чистом основании, как макет
    const ground = new THREE.Mesh(new THREE.CircleGeometry(1400, 64).rotateX(-Math.PI / 2), new THREE.MeshStandardMaterial({ color: '#303030', roughness: 1 }));
    ground.position.y = -1.42; ground.receiveShadow = true; scene.add(ground); this.ground = ground;
    // фото местности вокруг участка: центральная плитка 2×groundHalf метров (верх картинки — сторона двора),
    // дальше тот же снимок уложен зеркально до горизонта — швов нет, а вдали его скрывает дымка
    if (this.opts.groundImg) {
      const half = this.opts.groundHalf || 200; let n = Math.floor(1400 / half); if (n % 2 === 0) n -= 1; const off = ((n - 1) / 2) % 2; this.groundR = half * n;
      const roofMat = new THREE.MeshStandardMaterial({ color: '#ffffff', roughness: 0.9, metalness: 0, side: THREE.DoubleSide }); roofMat.visible = false; roofMat.color.setScalar(0.5); roofMat.envMapIntensity = 0.3; this.roofMat = roofMat;
      const pm = new THREE.MeshStandardMaterial({ color: '#ffffff', roughness: 1, metalness: 0 }); pm.visible = false; pm.color.setScalar(0.46); pm.envMapIntensity = 0.3;
      this.envWait++;
      new THREE.TextureLoader().load(this.opts.groundImg, (t) => {
        this.envWait--; t.colorSpace = THREE.SRGBColorSpace; t.anisotropy = 8; t.wrapS = t.wrapT = THREE.MirroredRepeatWrapping; t.repeat.set(n, n); t.offset.set(off, off);
        pm.map = t; pm.visible = true; pm.needsUpdate = true; roofMat.map = t; roofMat.visible = true; roofMat.needsUpdate = true; ground.visible = false; this._moving = true; this.kick();
      });
      const photo = new THREE.Mesh(new THREE.CircleGeometry(half * n, 72).rotateX(-Math.PI / 2), pm);
      photo.position.y = -1.41; photo.receiveShadow = true; photo.renderOrder = -1; scene.add(photo); this.photo = photo;
      // соседние дома: стены и крыши на месте крыш со снимка — по контурам зданий из открытой карты (blocks) или по снимку (housePts)
      if (this.opts.blocks && site) {
        this.houses = buildBlocks({ blocks: this.opts.blocks, tile: half * 2, radius: 620, rand: rng(4242), uvR: half * n, roofMat });
        scene.add(this.houses.group);
      } else if (this.opts.housePts && site) {
        const free = (x, z) => { const m = this.siteAt(x, z); return !m || m.k === 1; };
        this.houses = buildHouses({ rects: this.opts.housePts, tile: half * 2, radius: 560, rand: rng(4242), uvR: half * n, roofMat,
          skip: (x0, z0, x1, z1) => (x1 > -31 && x0 < 29.5 && z1 > -41 && z0 < 26) || !(free((x0 + x1) / 2, (z0 + z1) / 2) && free(x0 + 0.6, z0 + 0.6) && free(x1 - 0.6, z0 + 0.6) && free(x1 - 0.6, z1 - 0.6) && free(x0 + 0.6, z1 - 0.6)) });
        scene.add(this.houses.group);
      }
      // машины и пешеходы
      if (this.opts.life && site) {
        const gy = (x, z) => { const m = this.siteAt(x, z); return !m || m.k === 1 || m.y > 0.6 ? -1.41 : m.y; };
        this.life = new Life({ ...TOWN, ...(this.opts.blocks ? TOWN_REAL : null), rand: rng(977), groundY: gy, photoY: -1.41, roadY: -1.2, carsUrl: this.opts.carsUrl, carsImg: this.opts.carsImg, walkerUrl: this.opts.walkerUrl, loadGltf: loadModel,
          wait: (d) => { this.envWait += d; if (d < 0) { this._moving = true; this.kick(); } } });
        scene.add(this.life.group);
      }
    }
    // дальний план: панорама холмов и города на горизонте (цилиндр за краем земли), небо за ней — своё, по времени суток
    if (this.opts.backdropImg) {
      const RB = 1420, HB = this.opts.backdropH || 215;
      const bm = new THREE.ShaderMaterial({
        side: THREE.BackSide, transparent: true, depthWrite: false, fog: false,
        uniforms: { map: { value: null }, uTint: { value: new THREE.Color(1, 1, 1) }, uHaze: { value: new THREE.Color(1, 1, 1) }, uHazeK: { value: 0.3 }, uRep: { value: this.opts.backdropRep || 8 } },
        vertexShader: 'varying vec2 vUv; void main(){ vUv = uv; gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0); }',
        fragmentShader: `uniform sampler2D map; uniform vec3 uTint, uHaze; uniform float uHazeK, uRep; varying vec2 vUv;
          void main(){ vec4 t = texture2D(map, vec2(vUv.x * uRep, vUv.y));
            float k = max(uHazeK, 0.8 * (1.0 - smoothstep(0.0, 0.17, vUv.y)));
            gl_FragColor = vec4(mix(t.rgb * uTint, uHaze, k), t.a);
            #include <tonemapping_fragment>
            #include <colorspace_fragment>
          }`,
      });
      bm.visible = false;
      this.envWait++;
      new THREE.TextureLoader().load(this.opts.backdropImg, (t) => { this.envWait--; t.colorSpace = THREE.SRGBColorSpace; t.wrapS = THREE.MirroredRepeatWrapping; t.anisotropy = 4; bm.uniforms.map.value = t; bm.visible = true; this._moving = true; this.kick(); });
      const bd = new THREE.Mesh(new THREE.CylinderGeometry(RB, RB, HB, 96, 1, true), bm); bd.position.y = HB / 2 - (this.opts.backdropDrop == null ? 10 : this.opts.backdropDrop); bd.renderOrder = -9; bd.frustumCulled = false; scene.add(bd); this.backdrop = bd;
    }
    this.sky = makeSky(); scene.add(this.sky);
    this.hemi = new THREE.HemisphereLight(0xffffff, 0x444444, 1); scene.add(this.hemi);
    const sun = new THREE.DirectionalLight(0xffffff, 3); sun.castShadow = true;
    const sm = innerWidth < 760 ? 1024 : 2048; sun.shadow.mapSize.set(sm, sm);
    Object.assign(sun.shadow.camera, this.opts.housePts || this.opts.blocks ? { left: -96, right: 96, top: 96, bottom: -96, near: 40, far: 420 } : { left: -58, right: 58, top: 58, bottom: -58, near: 60, far: 400 }); sun.shadow.camera.updateProjectionMatrix(); sun.shadow.bias = -0.0008; sun.shadow.normalBias = 0; sun.shadow.radius = 2.5;
    scene.add(sun, sun.target); sun.target.position.set(0, 10, 0); this.sun = sun;
    scene.fog = new THREE.Fog(0x888888, 260, 1300);
    if (this.mode === 'explore') { this.aptLight = new THREE.PointLight('#ffc58a', 0, 22, 1.6); this.aptLight.position.set(0, -50, 0); scene.add(this.aptLight); }
    this.zoneGroup = new THREE.Group(); scene.add(this.zoneGroup); this.zones = [];
    this.labels = new THREE.Group(); scene.add(this.labels);
    this.buildMs = Math.round(performance.now() - this.t0); // сколько заняла сборка сцены — для проверки на слабых устройствах
    this.ready = true; this._applyAll(true); this.cb.ready(); this.kick();
  }

  /* -- public API -- */
  set(p) {
    const prev = { ...this.st }; Object.assign(this.st, p);
    if (!this.ready) return;
    const ch = (k) => prev[k] !== this.st[k];
    if (ch('exploded') || ch('open') || ch('floor') || ch('apt') || ch('enter') || ch('view') || ch('tod') || ch('t') || ch('date') || ch('minutes') || ch('play')) this._applyAll(false, prev);
    this.kick();
  }
  /** Служебное: участок строго сверху (ортогонально), квадрат 2×half метров. Возвращает PNG data-URL. */
  snapTop(half = 280, px = 2048) {
    const r = renderer(); const cam = new THREE.OrthographicCamera(-half, half, half, -half, 1, 3000);
    cam.position.set(0, 900, 0); cam.up.set(0, 0, -1); cam.lookAt(0, 0, 0);
    const fog = this.scene.fog, cast = this.sun.castShadow; this.scene.fog = null; this.sky.visible = false; this.sun.castShadow = false; this.trees.visible = false; this.lamps.visible = false; if (this.houses) this.houses.group.visible = false; if (this.life) this.life.group.visible = false; r.shadowMap.needsUpdate = true;
    r.setPixelRatio(1); r.setSize(px, px, false); r.toneMappingExposure = 1; r.setRenderTarget(null); r.render(this.scene, cam);
    const url = r.domElement.toDataURL('image/png');
    this.scene.fog = fog; this.sky.visible = true; this.sun.castShadow = cast; this.trees.visible = true; this.lamps.visible = true; if (this.houses) this.houses.group.visible = true; if (this.life) this.life.group.visible = true; this._shadow = true; this._moving = true; this.kick();
    return url;
  }
  dispose() { cancelAnimationFrame(this._raf); this._io.disconnect(); this._unbind(); R.stages.delete(this); if (!R.stages.size) release(); }
  animating() { return this._moving || this.st.play || !!this.life; }

  /* -- state → scene -- */
  _sunNow() {
    const s = this.st;
    if (this.mode === 'sun') { const d = DATES[s.date] || DATES.equinox; return sunPos(d[0], d[1], d[2], Math.floor(s.minutes / 60), s.minutes % 60); }
    if (this.mode === 'hero') { const d = DATES.nov; const m = TOD.blue[1]; return sunPos(d[0], d[1], d[2], Math.floor(m / 60), m % 60); }
    const [dk, m] = TOD[s.tod] || TOD.dusk; const d = DATES[dk]; return sunPos(d[0], d[1], d[2], Math.floor(m / 60), m % 60);
  }
  _applyLight() {
    const { az, el } = this._sunNow(); this.sunAE = { az, el }; this._shadow = true;
    const L = look(el); this.L = L;
    const sd = bearingVec(az).multiplyScalar(Math.cos(Math.max(el, -2) * D2R)).add(new V3(0, Math.sin(Math.max(el, -2) * D2R), 0)).normalize();
    const night = el < -6;
    const ld = night ? bearingVec(150).multiplyScalar(0.7).add(new V3(0, 0.7, 0)).normalize() : sd;
    this.sun.position.copy(ld).multiplyScalar(220).add(this.sun.target.position);
    this.sun.color.copy(L.sunCol); this.sun.intensity = night ? 0.22 : L.sunI; this.sun.castShadow = !night && el > -1;
    this.hemi.color.copy(L.hemiSky); this.hemi.groundColor.copy(L.hemiGround); this.hemi.intensity = L.hemiI;
    const u = this.sky.material.uniforms; u.uZen.value.copy(L.zenith); u.uHor.value.copy(L.horizon); u.uGnd.value.copy(L.ground);
    u.uSun.value.copy(sd); u.uSunCol.value.copy(L.sunCol); u.uSunA.value = sstep(-8, 2, el); u.uStars.value = sstep(-4, -12, el);
    const fh = this.mode === 'hero' ? 1.3 : 1.35; this.scene.fog.color.copy(L.fog); if (this.mode !== 'hero') this.scene.fog.color.lerp(L.ground, 0.5); this.scene.fog.near = (el < -6 ? 140 : 150) * fh; this.scene.fog.far = (el < -6 ? 700 : 760) * fh;
    if (this.photo) { // дальняя земля растворяется в дымке того же тона, что небо у горизонта
      const hz = L.horizon.clone().multiplyScalar(1.3); this.scene.fog.near = 380; this.scene.fog.far = 1650; this.scene.fog.color.copy(hz); u.uGnd.value.copy(hz).multiplyScalar(1 / 1.35);
      if (this.houses) (this.houses.mats || [this.houses.wallMat]).forEach((m) => { m.emissiveIntensity = L.glow * 0.95; });
      if (this.life) this.life.setLight(sstep(-4, 14, el));
      if (this.backdrop) { const day = sstep(-8, 12, el); const bu = this.backdrop.material.uniforms; bu.uHaze.value.copy(hz); bu.uTint.value.copy(L.hemiSky).lerp(L.sunCol, 0.5).multiplyScalar(lerp(0.1, 1.0, day)); bu.uHazeK.value = lerp(0.12, 0.14, day); }
    }
    this.ground.material.color.copy(L.ground);
    if (this.photo && this.opts.groundTone) this.ground.material.color.set(this.opts.groundTone).multiplyScalar(0.46); // дальнее поле того же тона, что снимок
    this.gu.uGlow.value = L.glow; this.gu.uLitFrac.value = L.lit;
    const lampOn = sstep(4, -3, el);
    if (this.lamps.userData.headMat) { this.lamps.userData.headMat.emissiveIntensity = 6 * lampOn; this.lamps.userData.pools.material.opacity = 0.55 * lampOn; }
    if (this.trees.userData.spriteMat) {
      const day = sstep(-8, 12, el);
      this.trees.userData.spriteMat.color.copy(L.hemiSky).lerp(L.sunCol, 0.45).multiplyScalar(lerp(0.14, 0.76, day));
      if (this.trees.userData.topMat) this.trees.userData.topMat.color.copy(this.trees.userData.spriteMat.color);
      this.trees.userData.blobMat.opacity = 0.45 * sstep(-3, 10, el);
    }
    [this.trees, this.ctxG].forEach((t) => { if (t && t.userData.crowns) t.userData.crowns.material.color.setScalar(lerp(0.55, 1, sstep(-6, 10, el))); });
    this.exposure = L.exposure; this.bloom = L.bloom;
    const key = Math.round(el * 2) + ':' + Math.round(az / 3);
    if (key !== this.lastSunKey) { this.lastSunKey = key; this.envDirty = true; }
  }
  _applyAll(first, prev = {}) {
    const s = this.st;
    this._applyLight();
    if (this.mode === 'hero') { this._hero(); return; }
    if (this.mode === 'sun') { if (first) Object.assign(this.goal, { b: 200, el: 50, r: 128, ty: 9, tx: 0, tz: 0 }); this._exp(false, null); return; }
    const sel = s.exploded && s.open ? this.byK[s.floor] : null;
    this._exp(s.exploded, sel);
    this.floors.forEach((f) => { f.hiBase = !s.exploded && f.k === s.floor && f.k !== 'roof' ? 0.5 : 0; f.fu.uHi.value = f.hiBase; });
    if (s.exploded && s.open && sel && (prev.floor !== s.floor || prev.open !== s.open || prev.exploded !== s.exploded || first)) this._buildZones(sel);
    if (!sel) this._clearZones();
    this._zoneLook();
    // camera
    if (s.enter && sel && s.apt) this._flyApt(sel, s.apt);
    else if (first || prev.view !== s.view || prev.exploded !== s.exploded || prev.open !== s.open || prev.floor !== s.floor || prev.enter !== s.enter) this._frame(sel);
  }
  _exp(on, sel) {
    const gap = 3.4;
    this.floors.forEach((f) => {
      const above = sel && f.i > sel.i;
      f.offGoal = on ? f.i * gap + (above ? 22 : 0) : 0;
      f.dimGoal = sel && f.i !== sel.i ? (above ? 1 : 0.45) : 0;
      const cut = !!(sel && f === sel && f.k !== 'roof');
      if (cut !== f.cut) { f.cut = cut; f.mats.forEach((m) => { m.clippingPlanes = cut ? [f.clip] : []; m.side = cut ? THREE.DoubleSide : THREE.FrontSide; m.needsUpdate = true; }); }
      f.hideAbove = !!(sel && (f.k === 'roof' || above));
    });
    this._moving = true;
  }
  _clearZones() { this.zones.forEach((z) => { z.mesh.geometry.dispose(); z.line.geometry.dispose(); }); this.zoneGroup.clear(); this.zones = []; this.zoneFloor = null; this.decal = null; }
  _buildZones(fl) {
    this._clearZones(); this.zoneFloor = fl;
    const plan = PLAN_OF[fl.k]; const Z = (this.opts.plans || {})[plan]; const reg = PLAN_REG[plan];
    if (!reg) return;
    const [W, H, cx, cy] = reg;
    const url = (this.opts.planImgs || {})[plan];
    if (url) {
      const dm = new THREE.MeshBasicMaterial({ transparent: true, opacity: 0, depthWrite: false, toneMapped: false, polygonOffset: true, polygonOffsetFactor: -1 });
      const decal = new THREE.Mesh(new THREE.PlaneGeometry(W, H).rotateX(-Math.PI / 2), dm); decal.position.set(cx, 0, -cy); decal.renderOrder = 2; decal.visible = false;
      this.zoneGroup.add(decal); this.decal = decal; const me = this.zoneGroup;
      loadPlanTexture(url).then((t) => { if (!t || decal.parent !== me) return; dm.map = t; dm.needsUpdate = true; decal.visible = true; this._moving = true; this.kick(); });
    }
    if (!Z) return;
    Z.forEach((z) => {
      const nums = z.poly.replace(/%/g, '').trim().split(/[\s,]+/).map(Number);
      const pts = [];
      for (let i = 0; i + 1 < nums.length; i += 2) {
        const px = (z.x + nums[i] / 100 * z.w) / 100, py = (z.y + nums[i + 1] / 100 * z.h) / 100;
        pts.push(new THREE.Vector2(cx + (px - 0.5) * W, cy - (py - 0.5) * H));
      }
      if (pts.length < 3) return;
      const shape = new THREE.Shape(pts.map((p) => new THREE.Vector2(p.x, p.y)));
      const geo = new THREE.ShapeGeometry(shape); geo.rotateX(-Math.PI / 2); // model (x,y) → world (x, 0, -y)
      const rooms = (this.opts.rooms || {})[z.id] || 2;
      const tint = rooms === 1 ? '#A9C3D6' : rooms >= 4 ? '#C07A3E' : '#E6B58C';
      const mat = new THREE.MeshBasicMaterial({ color: tint, transparent: true, opacity: 0, depthWrite: false, side: THREE.DoubleSide, toneMapped: false, polygonOffset: true, polygonOffsetFactor: -2 });
      const mesh = new THREE.Mesh(geo, mat); mesh.renderOrder = 3;
      // glowing contour: thin ribbons along the outline
      const rib = []; for (let i = 0; i < pts.length; i++) {
        const a = pts[i], b = pts[(i + 1) % pts.length]; const len = a.distanceTo(b); if (len < 0.05) continue;
        const g = new THREE.BoxGeometry(len + 0.1, 0.5, 0.11); g.rotateY(-Math.atan2(-(b.y - a.y), b.x - a.x)); g.translate((a.x + b.x) / 2, 0.25, -(a.y + b.y) / 2); rib.push(g);
      }
      const line = new THREE.Mesh(mergeGeos(rib), new THREE.MeshBasicMaterial({ color: new THREE.Color('#F2C98A').multiplyScalar(2.2), transparent: true, opacity: 0, toneMapped: false, depthWrite: false }));
      line.renderOrder = 4;
      const c = pts.reduce((a, p) => a.add(new THREE.Vector2(p.x, p.y)), new THREE.Vector2()).multiplyScalar(1 / pts.length);
      const zz = { id: z.id, mesh, line, center: c, zid: ++ZID, show: 0, showGoal: 0 }; mesh.userData.zone = zz;
      this.zoneGroup.add(mesh, line); this.zones.push(zz);
    });
  }
  _zoneLook() {
    const s = this.st;
    this.zones.forEach((z) => {
      const on = z.id === s.apt, hv = z.id === s.hoverApt;
      z.fill = s.enter ? (on ? 0.12 : 0) : on ? 0.66 : hv ? 0.5 : s.apt ? 0.14 : 0.3;
      z.edge = s.enter ? (on ? 0.9 : 0) : on ? 1 : hv ? 0.55 : 0;
    });
    this._moving = true;
  }
  _fit(height, width, depth = 27) {
    const asp = this.cam.aspect || 1.6; const vf = this.cam.fov * D2R / 2; const hf = Math.atan(Math.tan(vf) * asp);
    const R = Math.sqrt(height * height + width * width + depth * depth) / 2;
    return R / Math.sin(Math.min(vf, hf)) * 0.92;
  }
  _frame(sel, onlyR) {
    const s = this.st; const V = { front: [156, this.houses ? 14 : 10], corner: [122, 22], yard: [302, 22], top: [156, 86] }; // с объёмными соседями смотрим чуть выше, поверх домов через улицу
    const v = V[s.view]; const g = this.goal; const keep = onlyR ? { b: g.b, el: g.el } : null;
    if (v) { g.b = v[0]; g.el = v[1]; }
    if (sel) {
      const y = sel.level + sel.i * 3.4 + 1.2;
      g.tx = 0; g.tz = 0; g.ty = y - 1.0; g.r = this._fit(4, 47) * (s.view === 'top' ? 0.92 : 1.06); if (!v || s.view === 'front' || s.view === 'corner' || s.view === 'yard') g.el = Math.max(g.el, 50); if (s.view === 'top') g.el = 86;
    } else if (s.exploded) { g.tx = 0; g.tz = 0; g.ty = 24; g.r = this._fit(76, 47); }
    else { g.tx = 0; g.tz = 0; g.ty = 15.5; g.r = this._fit(40, 47); }
    if (keep) Object.assign(g, keep);
    this._moving = true;
  }
  _flyApt(fl, id) {
    const zs = this.zones.filter((z) => z.id === id); if (!zs.length) return;
    const camP = this.cam.position; let best = zs[0], bd = 1e9;
    zs.forEach((z) => { const d = (z.center.x - camP.x) ** 2 + (-z.center.y - camP.z) ** 2; if (d < bd) { bd = d; best = z; } });
    const g = this.goal; g.tx = best.center.x; g.tz = -best.center.y; g.ty = fl.level + fl.i * 3.4 + 0.4;
    if (this.aptLight) this.aptLight.position.set(best.center.x, fl.level + fl.i * 3.4 + 2.6, -best.center.y);
    // look from outside the building toward the apartment, steeply, like a dollhouse
    const out = Math.abs(best.center.y) > 3 ? (best.center.y > 0 ? 336 : 156) : (best.center.x > 0 ? 66 : 246);
    g.b = out; g.el = 58; g.r = 21; this._moving = true;
  }
  _hero() {
    const t = clamp(this.st.t, 0, 1);
    const K = [[0, 152, 34, 285, 16], [0.38, 140, 21, 168, 16], [0.72, 126, 9.5, 108, 18], [1, 121, 7, 100, 19.5]];
    let i = 0; while (i < K.length - 2 && t > K[i + 1][0]) i++;
    const a = K[i], b = K[i + 1]; const u = ease(clamp((t - a[0]) / (b[0] - a[0]), 0, 1));
    const asp = this.cam.aspect || 1.6; const rk = asp < 1.35 ? Math.pow(1.35 / asp, 0.22) : 1;
    this.cam.fov = asp < 1.35 ? Math.min(64, 2 * Math.atan(Math.tan(15 * D2R) * Math.pow(1.35 / asp, 0.8)) / D2R) : 30;
    Object.assign(this.goal, { b: lerp(a[1], b[1], u), el: lerp(a[2], b[2], u), r: lerp(a[3], b[3], u) * rk, ty: lerp(a[4], b[4], u), tx: 0, tz: 0 });
    this.floors.forEach((f) => { const st = 0.1 + f.i * 0.042; f.fu.uLit.value = f.k === 'roof' ? 1 : sstep(st, st + 0.16, t); });
    const lampOn = sstep(0.08, 0.3, t);
    if (this.lamps.userData.headMat) { this.lamps.userData.headMat.emissiveIntensity = 6 * lampOn; this.lamps.userData.pools.material.opacity = 0.6 * lampOn; }
    this._exp(false, null);
    this._moving = true;
  }

  /* -- input -- */
  _bind() {
    const v = this.view; let drag = null;
    this._h = {
      pointerdown: (e) => { if (this.mode === 'hero') return; drag = { x: e.clientX, y: e.clientY, b: this.goal.b, el: this.goal.el, moved: false, id: e.pointerId }; this.kick(); },
      pointermove: (e) => {
        this.hover = true;
        if (drag) {
          const dx = e.clientX - drag.x, dy = e.clientY - drag.y;
          if (!drag.moved && Math.hypot(dx, dy) < 5) return;
          if (!drag.moved) { drag.moved = true; try { v.setPointerCapture(drag.id); } catch (er) { /* ok */ } }
          this.goal.b = drag.b - dx * 0.32; if (e.pointerType !== 'touch') this.goal.el = clamp(drag.el + dy * 0.22, this.photo ? 7 : 3, 88);
          this._moving = true; this.kick(); return;
        }
        if (this.mode === 'explore') { const now = performance.now(); if (now - (this._hp || 0) > 60) { this._hp = now; this._hoverPick(e); } }
      },
      pointerup: (e) => {
        const d = drag; drag = null; if (!d) return;
        if (d.moved) { this.cb.free(); return; }
        this._click(e);
      },
      pointerleave: () => { this.hover = false; if (this.floors) this.floors.forEach((fl) => { fl.fu.uHi.value = fl.hiBase || 0; }); if (this.st.hoverApt) this.st.hoverApt = ''; if (this.ready) { this._zoneLook(); this.kick(); } v.style.cursor = ''; },
      pointercancel: () => { drag = null; },
    };
    for (const k in this._h) v.addEventListener(k, this._h[k]);
    this._ro = new ResizeObserver(() => { this.kick(); }); this._ro.observe(v);
  }
  _unbind() { for (const k in this._h) this.view.removeEventListener(k, this._h[k]); this._ro.disconnect(); }
  _ray(e) {
    const r = this.view.getBoundingClientRect(); const nd = new THREE.Vector2(((e.clientX - r.left) / r.width) * 2 - 1, -((e.clientY - r.top) / r.height) * 2 + 1);
    const ray = new THREE.Raycaster(); ray.setFromCamera(nd, this.cam); return ray;
  }
  _pickZone(ray) { if (!this.zones.length) return null; const h = ray.intersectObjects(this.zones.map((z) => z.mesh), false)[0]; return h ? h.object.userData.zone : null; }
  _pickFloor(ray) {
    let best = null, bd = 1e9; const b = new THREE.Box3(), hit = new V3();
    this.floors.forEach((f) => {
      if (!f.box || !f.node.visible || f.k === 'roof') return;
      b.copy(f.box); b.min.y = Math.max(b.min.y, f.level - 0.3); b.max.y = f.cut ? f.level + 1.35 : Math.min(b.max.y, f.level + f.h - 0.05);
      b.min.y += f.off; b.max.y += f.off;
      if (ray.ray.intersectBox(b, hit)) { const d = hit.distanceToSquared(ray.ray.origin); if (d < bd) { bd = d; best = f; } }
    });
    return best;
  }
  _hoverPick(e) {
    if (!this.ready) return; const ray = this._ray(e);
    const z = this.st.enter ? null : this._pickZone(ray);
    const id = z ? z.id : '';
    let cur = '';
    if (!z) { const f = !this.st.enter ? this._pickFloor(ray) : null; this.floors.forEach((fl) => { fl.fu.uHi.value = Math.max(fl.hiBase || 0, f && fl === f && f.k !== 'roof' && !fl.cut ? 0.55 : 0); }); cur = f && f.k !== 'roof' ? 'pointer' : 'grab'; }
    else { this.floors.forEach((fl) => { fl.fu.uHi.value = fl.hiBase || 0; }); cur = 'pointer'; }
    this.view.style.cursor = cur;
    if (id !== this.st.hoverApt) { this.st.hoverApt = id; this._zoneLook(); }
    this.kick();
  }
  _click(e) {
    if (!this.ready) return; const ray = this._ray(e);
    const z = this.st.enter ? null : this._pickZone(ray);
    if (z) { this.cb.apt(z.id); return; }
    const f = this._pickFloor(ray);
    if (f && f.k !== 'roof') this.cb.floor(f.k);
  }

  /* -- render loop -- */
  kick() { if (!this._raf) this._raf = requestAnimationFrame((t) => this._tick(t)); }
  _tick(now) {
    this._raf = 0;
    if (!this.ready || !this.visible) return;
    const dt = Math.min(0.05, (now - (this._last || now)) / 1000) || 0.016; this._last = now;
    const k = 1 - Math.pow(0.0025, dt);
    let moving = false;
    const cw0 = this.view.clientWidth, ch0 = this.view.clientHeight;
    if (cw0 > 4 && ch0 > 4) {
      const asp = cw0 / ch0; this.cam.aspect = asp;
      if (Math.abs(asp - (this._asp || 0)) > 0.01) {
        this._asp = asp;
        if (this.mode === 'explore' && !this.st.enter) { const s = this.st; this._frame(s.exploded && s.open ? this.byK[s.floor] : null, !this._first); }
        if (this.mode === 'sun') this.goal.r = this._fit(36, 70, 60);
        if (this.mode === 'hero') this._hero();
      }
    }
    const snap = !this._first || this.opts.snap || window.__lvSnap;
    if (snap) { this._first = true; Object.assign(this.orb, this.goal); this.floors.forEach((f) => { f.off = f.offGoal; f.dim = f.dimGoal; }); this.zones.forEach((z) => { z.mesh.material.opacity = z.fill; z.line.material.opacity = z.edge; }); if (this.decal) this.decal.material.opacity = this.st.enter ? 0.95 : 0.6; if (this.aptLight) this.aptLight.intensity = this.st.enter ? 45 : 0; }
    // sun play (sun mode)
    if (this.mode === 'sun' && this.st.play) {
      const d = DATES[this.st.date]; let m = this.st.minutes + dt * 40;
      const rise = this.opts.dayRange ? this.opts.dayRange(this.st.date) : [300, 1200];
      if (m > rise[1]) m = rise[0]; this.st.minutes = m; this._applyLight(); this._tickT = (this._tickT || 0) + dt;
      if (this._tickT > 0.25) { this._tickT = 0; this.cb.time(Math.round(m)); }
      moving = true; void d;
    }
    // camera damping
    const o = this.orb, g = this.goal;
    let db = ((g.b - o.b + 540) % 360) - 180;
    for (const key of ['el', 'r', 'ty', 'tx', 'tz']) { const dv = g[key] - o[key]; if (Math.abs(dv) > 1e-3) { o[key] += dv * k; moving = true; } else o[key] = g[key]; }
    if (Math.abs(db) > 1e-3) { o.b += db * k; moving = true; }
    // floors
    this.floors.forEach((f) => {
      const d1 = f.offGoal - f.off, d2 = f.dimGoal - f.dim;
      if (Math.abs(d1) > 1e-3 || Math.abs(d2) > 1e-3) { f.off += d1 * k * 0.9; f.dim += d2 * k; moving = true; } else { f.off = f.offGoal; f.dim = f.dimGoal; }
      if (f.node) { f.node.position.y = f.base.y + f.off; f.node.visible = !(f.hideAbove && f.dim > 0.7); }
      f.fu.uOff.value = f.off; f.fu.uDim.value = f.dim;
      f.clip.constant = f.level + f.off + (this.st.enter ? 1.15 : 1.35);
    });
    // zones
    const zf = this.zoneFloor; const zy = zf ? zf.level + zf.off + 0.32 : 0;
    if (this.decal) { const go = this.st.enter ? 0.95 : 0.6; const dm = this.decal.material; if (Math.abs(go - dm.opacity) > 1e-3) { dm.opacity += (go - dm.opacity) * k; moving = true; } this.decal.position.y = zy - 0.04; }
    if (this.aptLight) { const li = this.aptLight; const go = this.st.enter ? 45 : 0; if (Math.abs(go - li.intensity) > 0.05) { li.intensity += (go - li.intensity) * k; moving = true; } else li.intensity = go; if (zf) li.position.y = zf.level + zf.off + 2.6; }
    this.zones.forEach((z) => {
      const a = z.mesh.material, b = z.line.material;
      const d1 = z.fill - a.opacity, d2 = z.edge - b.opacity;
      if (Math.abs(d1) > 1e-3 || Math.abs(d2) > 1e-3) { a.opacity += d1 * k; b.opacity += d2 * k; moving = true; } else { a.opacity = z.fill; b.opacity = z.edge; }
      z.mesh.position.y = zy; z.line.position.y = zy - 0.25;
    });
    // camera placement
    const tgt = new V3(o.tx, o.ty, o.tz);
    const dir = bearingVec(o.b).multiplyScalar(Math.cos(o.el * D2R)).add(new V3(0, Math.sin(o.el * D2R), 0));
    this.cam.position.copy(tgt).addScaledVector(dir, o.r); this.cam.lookAt(tgt);
    const tm = this.trees && this.trees.userData.topMat; if (tm) tm.visible = !!tm.userData.ready && o.el > 30; // слои листвы нужны при взгляде сверху, сбоку они только мешают
    this._moving = moving;
    // жизнь города: машины и люди двигаются всегда, пока блок на экране; без движения дома хватает 30 кадров в секунду
    const life = !!this.life && this.life.update(dt);
    this._shN = (this._shN || 0) + 1; this._shadow = moving || this._shadow || this._shN % 45 === 0;
    if (moving || !life || now - (this._lr || 0) > 30) { this._lr = now; this._render(); }
    if (moving || life) this.kick(); else idleCheck();
  }
  _onRenderer() { this.envDirty = true; this.composer = null; this.dirty = true; }
  _dropGpu() { this.composer = null; if (this.envRT) { this.envRT.dispose(); this.envRT = null; } }
  _render() {
    const v = this.view; const cw = v.clientWidth, ch = v.clientHeight; if (cw < 4 || ch < 4) return;
    const r = renderer(); if (!r) { this.failed = 'webgl'; if (this.opts.onError) this.opts.onError('webgl'); return; }
    let zoom = 1; try { const fe = window.frameElement; if (fe && fe.offsetWidth) zoom = clamp(fe.getBoundingClientRect().width / fe.offsetWidth, 0.25, 1); } catch (e) { /* cross-origin */ }
    let dpr = Math.min(window.devicePixelRatio || 1, 1.75) * zoom; if (v.__omCapGl) dpr = Math.max(dpr, 1);
    dpr = Math.min(dpr, Math.sqrt(3.2e6 / (cw * ch)));
    const w = Math.max(2, Math.round(cw * dpr)), h = Math.max(2, Math.round(ch * dpr));
    if (v.width !== w || v.height !== h) { v.width = w; v.height = h; }
    this.cam.aspect = cw / ch;
    if (this.mode === 'hero' && this.opts.shift) { const sh = this.opts.shift(cw, ch); const sx = Array.isArray(sh) ? sh[0] : sh, sy = Array.isArray(sh) ? sh[1] : 0; this.cam.setViewOffset(cw, ch, sx * cw, sy * ch, cw, ch); } else this.cam.clearViewOffset();
    this.cam.updateProjectionMatrix();
    if (this.envDirty || !this.envRT) {
      if (this.envRT) this.envRT.dispose();
      const es = new THREE.Scene(); const sk = makeSky(); sk.material.uniforms = this.sky.material.uniforms; es.add(sk);
      this.envRT = R.pmrem.fromScene(es, 0, 1, 2000); this.scene.environment = this.envRT.texture; this.envDirty = false;
    }
    r.setPixelRatio(1); r.setSize(w, h, false); r.toneMappingExposure = this.exposure || 1;
    if (this._shadow !== false) { r.shadowMap.needsUpdate = true; this._shadow = false; }
    if (!this.composer || this.composer.renderer !== r) {
      const comp = new EffectComposer(r); comp.addPass(new RenderPass(this.scene, this.cam));
      this.bloomPass = new UnrealBloomPass(new THREE.Vector2(w, h), 0.4, 0.32, 0.92); comp.addPass(this.bloomPass); comp.addPass(new OutputPass());
      this.composer = comp; this.compSize = [0, 0];
    }
    if (this.compSize[0] !== w || this.compSize[1] !== h) { this.composer.setPixelRatio(1); this.composer.setSize(w, h); this.compSize = [w, h]; }
    this.bloomPass.strength = this.bloom || 0.4;
    if (this.opts.debugPlain) { r.setRenderTarget(null); r.render(this.scene, this.cam); } else this.composer.render();
    this.ctx.drawImage(r.domElement, 0, 0, w, h);
    if (!this.drawn && ((this.envWait || 0) <= 0 || performance.now() - this.t0 > 6000)) { this.drawn = true; if (this.opts.onFirstFrame) this.opts.onFirstFrame(); }
    else if (!this.drawn) { clearTimeout(this._fw); this._fw = setTimeout(() => { this._moving = true; this.kick(); }, 400); }
  }
}

export function createStage(canvas, opts) { return new Stage(canvas, opts); }
export const _R = R;
export const version = '1.0.0';
export { look };
