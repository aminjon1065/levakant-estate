/*
 * Город вокруг дома: объёмные соседние дома, машины и пешеходы.
 * Дома: стены с окнами + скатные крыши, на которые сверху «натянут» тот же снимок местности.
 * Машины и люди: простая низкополигональная геометрия, тысячи копий одной фигуры (InstancedMesh).
 */
import * as THREE from 'three';
import { GLTFLoader } from 'three/examples/jsm/loaders/GLTFLoader.js';

const V3 = THREE.Vector3;
const clamp = (v, a, b) => Math.min(b, Math.max(a, v));

/* ---------- текстуры стены: модуль 3,6 × 3,2 м с одним окном; вторая — то же окно «со светом» ---------- */
function wallTextures() {
  const S = 256;
  const mk = () => { const c = document.createElement('canvas'); c.width = c.height = S; return [c, c.getContext('2d')]; };
  const [c, g] = mk();
  g.fillStyle = '#ffffff'; g.fillRect(0, 0, S, S);
  for (let i = 0; i < 900; i++) { g.fillStyle = `rgba(0,0,0,${0.015 + Math.random() * 0.03})`; g.fillRect(Math.random() * S, Math.random() * S, 2 + Math.random() * 5, 1 + Math.random() * 2); }
  let gr = g.createLinearGradient(0, 0, 0, 30); gr.addColorStop(0, 'rgba(0,0,0,0.34)'); gr.addColorStop(1, 'rgba(0,0,0,0)'); g.fillStyle = gr; g.fillRect(0, 0, S, 30); // тень под свесом крыши
  g.fillStyle = 'rgba(70,66,60,0.42)'; g.fillRect(0, S - 30, S, 30); // цоколь
  gr = g.createLinearGradient(0, S - 12, 0, S); gr.addColorStop(0, 'rgba(0,0,0,0)'); gr.addColorStop(1, 'rgba(0,0,0,0.45)'); g.fillStyle = gr; g.fillRect(0, S - 12, S, 12);
  const wx = 84, wy = 70, ww = 88, wh = 104; // окно: 1,25 × 1,3 м
  g.fillStyle = 'rgba(0,0,0,0.28)'; g.fillRect(wx - 5, wy - 5, ww + 10, wh + 12);
  g.fillStyle = '#f6f4ee'; g.fillRect(wx - 3, wy - 3, ww + 6, wh + 6);
  gr = g.createLinearGradient(0, wy, 0, wy + wh); gr.addColorStop(0, '#6f8499'); gr.addColorStop(0.45, '#33414f'); gr.addColorStop(1, '#232c36'); g.fillStyle = gr; g.fillRect(wx, wy, ww, wh);
  g.fillStyle = '#f6f4ee'; g.fillRect(wx + ww / 2 - 2, wy, 4, wh); g.fillRect(wx, wy + 30, ww, 3);
  g.fillStyle = 'rgba(255,255,255,0.9)'; g.fillRect(wx - 7, wy + wh + 3, ww + 14, 5); // отлив
  const [e, h] = mk();
  h.fillStyle = '#000'; h.fillRect(0, 0, S, S);
  gr = h.createLinearGradient(0, wy, 0, wy + wh); gr.addColorStop(0, '#ffdca6'); gr.addColorStop(1, '#f2a85c'); h.fillStyle = gr; h.fillRect(wx, wy, ww, wh);
  h.fillStyle = 'rgba(0,0,0,0.55)'; h.fillRect(wx + ww / 2 - 2, wy, 4, wh); h.fillRect(wx, wy + 30, ww, 3); h.fillStyle = 'rgba(60,30,10,0.35)'; h.fillRect(wx, wy + 62, ww, wh - 62);
  const tex = (cv) => { const t = new THREE.CanvasTexture(cv); t.colorSpace = THREE.SRGBColorSpace; t.wrapS = t.wrapT = THREE.RepeatWrapping; t.anisotropy = 4; return t; };
  return { map: tex(c), emissive: tex(e) };
}

const WALLS = ['#efe9dc', '#e7dcc4', '#dccfb4', '#e9e5df', '#d2c8ba', '#e3d4be', '#cdb89e', '#dedcd4', '#f2efe8', '#d9c7a8'];

/**
 * rects — [x0, z0, x1, z1, …] в метрах от центра дома для центральной плитки снимка; соседние плитки зеркальны.
 * roofMat — материал с тем же снимком, что и земля (UV считаются по x/z), skip(x0, z0, x1, z1) — не ставить дом (дорога, участок).
 */
export function buildHouses({ rects, tile, radius, rand, uvR, roofMat, skip, y = -1.41 }) {
  const wp = [], wn = [], wu = [], wc = [], wl = [], rp = [], rn = [], ru = [];
  const col = new THREE.Color(), a = new V3(), b = new V3(), c = new V3(), n = new V3();
  const T = Math.ceil((radius + tile / 2) / tile);
  const wallTri = (p0, p1, p2, u0, u1, u2, nx, nz, lit) => {
    wp.push(...p0, ...p1, ...p2); wu.push(...u0, ...u1, ...u2);
    for (let i = 0; i < 3; i++) { wn.push(nx, 0, nz); wc.push(col.r, col.g, col.b); wl.push(lit); }
  };
  const wall = (ax, az, bx, bz, h, st, lit) => { // стена от A к B, если смотреть снаружи — слева направо
    const len = Math.hypot(bx - ax, bz - az); if (len < 0.3) return;
    const nm = Math.max(1, Math.round(len / 3.6)), nx = -(bz - az) / len, nz = (bx - ax) / len;
    const pb = [ax, y, az], qb = [bx, y, bz], qt = [bx, y + h, bz], pt = [ax, y + h, az];
    wallTri(pb, qb, qt, [0, 0], [nm, 0], [nm, st], nx, nz, lit); wallTri(pb, qt, pt, [0, 0], [nm, st], [0, st], nx, nz, lit);
  };
  const roofTri = (p0, p1, p2) => {
    a.set(...p0); b.set(...p1); c.set(...p2); n.subVectors(b, a).cross(c.clone().sub(a)).normalize();
    const pts = n.y < 0 ? [p0, p2, p1] : [p0, p1, p2]; if (n.y < 0) n.negate();
    pts.forEach((p) => { rp.push(...p); rn.push(n.x, n.y, n.z); ru.push(p[0] / (2 * uvR) + 0.5, -p[2] / (2 * uvR) + 0.5); });
  };
  let count = 0;
  for (let ti = -T; ti <= T; ti++) for (let tj = -T; tj <= T; tj++) for (let i = 0; i < rects.length; i += 4) {
    let x0 = rects[i], z0 = rects[i + 1], x1 = rects[i + 2], z1 = rects[i + 3];
    if (ti & 1) [x0, x1] = [-x1, -x0]; if (tj & 1) [z0, z1] = [-z1, -z0];
    x0 += ti * tile; x1 += ti * tile; z0 += tj * tile; z1 += tj * tile;
    const cx = (x0 + x1) / 2, cz = (z0 + z1) / 2; if (cx * cx + cz * cz > radius * radius) continue;
    const r1 = rand(), r2 = rand(), r3 = rand(), r4 = rand(); // числа берём всегда — раскладка не зависит от пропусков
    if (!ti && !tj && skip && skip(x0, z0, x1, z1)) continue;
    const w = x1 - x0, d = z1 - z0, area = w * d, small = Math.min(w, d) < 4.6 || area < 34;
    const st = !small && area > 85 && r1 < 0.34 ? 2 : 1;
    const h = small ? 2.3 + r2 * 0.5 : st === 2 ? 5.9 + r2 * 0.6 : 3.0 + r2 * 0.5;
    col.set(WALLS[Math.floor(r3 * WALLS.length)]); if (small) col.multiplyScalar(0.9);
    const ov = small ? 0.2 : 0.38, lit = small ? 0 : r4 < 0.62 ? 0.55 + r4 : 0;
    const a0 = x0 + ov, a1 = x1 - ov, b0 = z0 + ov, b1 = z1 - ov;
    wall(a0, b1, a1, b1, h, st, lit); wall(a1, b1, a1, b0, h, st, r1 > 0.2 ? lit : 0); wall(a1, b0, a0, b0, h, st, lit * (r2 > 0.3 ? 1 : 0)); wall(a0, b0, a0, b1, h, st, lit);
    // крыша: вальмовая (четыре ската) или двускатная, конёк вдоль длинной стороны
    const ye = y + h, rise = clamp(Math.min(w, d) / 2 * (small ? 0.22 : 0.4), 0.35, 2.3), yr = ye + rise;
    const gable = !small && r4 > 0.7, along = w >= d;
    const L = along ? w : d, Wd = along ? d : w, inset = gable ? 0 : Math.min(Wd / 2, L / 2 - 0.05);
    const P = (u, v, yy) => (along ? [x0 + u, yy, z0 + v] : [x0 + v, yy, z0 + u]); // u — вдоль конька, v — поперёк
    const e00 = P(0, 0, ye), e10 = P(L, 0, ye), e11 = P(L, Wd, ye), e01 = P(0, Wd, ye), k0 = P(inset, Wd / 2, yr), k1 = P(L - inset, Wd / 2, yr);
    roofTri(e00, e10, k1); roofTri(e00, k1, k0); roofTri(e11, e01, k0); roofTri(e11, k0, k1);
    if (!gable) { roofTri(e01, e00, k0); roofTri(e10, e11, k1); } else {
      // фронтоны — глухая стена того же цвета
      const g0 = P(ov, ov, ye), g1 = P(ov, Wd - ov, ye), gt = P(ov, Wd / 2, yr - 0.12), q0 = P(L - ov, ov, ye), q1 = P(L - ov, Wd - ov, ye), qt = P(L - ov, Wd / 2, yr - 0.12);
      const nx = along ? -1 : 0, nz = along ? 0 : -1;
      wallTri(g0, g1, gt, [0.03, 0.3], [0.2, 0.3], [0.11, 0.62], nx, nz, 0); wallTri(q0, q1, qt, [0.03, 0.3], [0.2, 0.3], [0.11, 0.62], -nx, -nz, 0);
    }
    count++;
  }
  const f32 = (arr, k) => new THREE.BufferAttribute(new Float32Array(arr), k);
  const wg = new THREE.BufferGeometry(); wg.setAttribute('position', f32(wp, 3)); wg.setAttribute('normal', f32(wn, 3)); wg.setAttribute('uv', f32(wu, 2)); wg.setAttribute('color', f32(wc, 3)); wg.setAttribute('lit', f32(wl, 1));
  const rg = new THREE.BufferGeometry(); rg.setAttribute('position', f32(rp, 3)); rg.setAttribute('normal', f32(rn, 3)); rg.setAttribute('uv', f32(ru, 2));
  const tx = wallTextures();
  const wallMat = new THREE.MeshStandardMaterial({ map: tx.map, emissiveMap: tx.emissive, emissive: '#ffffff', emissiveIntensity: 0, vertexColors: true, roughness: 0.94, metalness: 0, side: THREE.DoubleSide });
  wallMat.envMapIntensity = 0.3;
  wallMat.onBeforeCompile = (sh) => { // свет в окнах горит не во всех домах: множитель по стенам
    sh.vertexShader = sh.vertexShader.replace('#include <common>', '#include <common>\nattribute float lit; varying float vLit;').replace('#include <begin_vertex>', '#include <begin_vertex>\nvLit = lit;');
    sh.fragmentShader = sh.fragmentShader.replace('#include <common>', '#include <common>\nvarying float vLit;').replace('#include <emissivemap_fragment>', '#include <emissivemap_fragment>\ntotalEmissiveRadiance *= vLit;');
  };
  const walls = new THREE.Mesh(wg, wallMat), roofs = new THREE.Mesh(rg, roofMat);
  walls.castShadow = roofs.castShadow = true; walls.receiveShadow = roofs.receiveShadow = true; walls.frustumCulled = roofs.frustumCulled = false;
  const group = new THREE.Group(); group.add(walls, roofs);
  return { group, wallMat, count };
}

/* ---------- настоящая застройка: многоэтажные дома и ряды базара по контурам зданий из открытой карты ---------- */
function stallTextures() { // модуль 3,6 × 3,4 м: прилавок под полосатым навесом; вторая — свет над прилавком
  const S = 256;
  const mk = () => { const c = document.createElement('canvas'); c.width = c.height = S; return [c, c.getContext('2d')]; };
  const [c, g] = mk();
  g.fillStyle = '#b9b2a6'; g.fillRect(0, 0, S, S); // стойки и простенки
  let gr = g.createLinearGradient(0, 60, 0, 215); gr.addColorStop(0, '#15120f'); gr.addColorStop(1, '#3a322a'); g.fillStyle = gr; g.fillRect(10, 60, S - 20, 155); // проём
  const goods = ['#c9423a', '#e3b341', '#4f8f55', '#d9d4c8', '#3d6fa8', '#d67a2c', '#8a5a3a', '#e8e2d2'];
  for (let r = 0; r < 3; r++) for (let i = 0; i < 9; i++) { g.fillStyle = goods[(i * 3 + r * 5) % goods.length]; g.globalAlpha = 0.55 + 0.4 * ((i + r) % 2); g.fillRect(16 + i * 25, 108 + r * 30, 21, 22); }
  g.globalAlpha = 1; g.fillStyle = '#8f8676'; g.fillRect(6, 200, S - 12, 40); g.fillStyle = 'rgba(0,0,0,0.35)'; g.fillRect(6, 200, S - 12, 4); // прилавок
  g.fillStyle = '#5a554d'; g.fillRect(0, 240, S, 16);
  g.fillStyle = '#ffffff'; g.fillRect(0, 0, S, 64); // навес — красится цветом ряда
  for (let i = 0; i < 8; i++) { g.fillStyle = 'rgba(0,0,0,0.2)'; g.fillRect(i * 32, 0, 16, 64); }
  gr = g.createLinearGradient(0, 50, 0, 84); gr.addColorStop(0, 'rgba(0,0,0,0.5)'); gr.addColorStop(1, 'rgba(0,0,0,0)'); g.fillStyle = gr; g.fillRect(0, 50, S, 34);
  const [e, h] = mk();
  h.fillStyle = '#000'; h.fillRect(0, 0, S, S);
  gr = h.createLinearGradient(0, 60, 0, 215); gr.addColorStop(0, '#ffe1b0'); gr.addColorStop(1, '#7a4a1e'); h.fillStyle = gr; h.fillRect(10, 64, S - 20, 136);
  const tex = (cv) => { const t = new THREE.CanvasTexture(cv); t.colorSpace = THREE.SRGBColorSpace; t.wrapS = t.wrapT = THREE.RepeatWrapping; t.anisotropy = 4; return t; };
  return { map: tex(c), emissive: tex(e) };
}
function panelTextures() { // панельный дом: модуль 7,2 × 3,0 м — окно и лоджия; вторая — свет в них
  const W = 512, Hh = 256;
  const mk = () => { const c = document.createElement('canvas'); c.width = W; c.height = Hh; return [c, c.getContext('2d')]; };
  const [c, g] = mk();
  g.fillStyle = '#ffffff'; g.fillRect(0, 0, W, Hh);
  for (let i = 0; i < 2600; i++) { g.fillStyle = `rgba(0,0,0,${0.012 + Math.random() * 0.035})`; g.fillRect(Math.random() * W, Math.random() * Hh, 2 + Math.random() * 6, 1 + Math.random() * 2); }
  for (let i = 0; i < 26; i++) { const x = Math.random() * W, gr0 = g.createLinearGradient(0, 0, 0, 90 + Math.random() * 120); gr0.addColorStop(0, 'rgba(60,50,40,0.10)'); gr0.addColorStop(1, 'rgba(60,50,40,0)'); g.fillStyle = gr0; g.fillRect(x, 0, 3 + Math.random() * 9, Hh); } // потёки
  g.fillStyle = 'rgba(0,0,0,0.3)'; g.fillRect(0, 0, W, 3); g.fillRect(0, 0, 2, Hh); g.fillRect(256, 0, 2, Hh); // швы панелей
  const glass = (x, y, w, h) => { const gr = g.createLinearGradient(0, y, 0, y + h); gr.addColorStop(0, '#6c8196'); gr.addColorStop(0.5, '#33414f'); gr.addColorStop(1, '#222b35'); g.fillStyle = gr; g.fillRect(x, y, w, h); };
  // окно 1,5 × 1,4 м
  const wx = 76, wy = 66, ww = 106, wh = 100;
  g.fillStyle = 'rgba(0,0,0,0.26)'; g.fillRect(wx - 5, wy - 5, ww + 10, wh + 11); g.fillStyle = '#eeebe3'; g.fillRect(wx - 3, wy - 3, ww + 6, wh + 6); glass(wx, wy, ww, wh);
  g.fillStyle = '#eeebe3'; g.fillRect(wx + ww * 0.62, wy, 4, wh); g.fillRect(wx, wy + 28, ww * 0.62, 3); g.fillStyle = 'rgba(255,255,255,0.85)'; g.fillRect(wx - 7, wy + wh + 3, ww + 14, 5);
  // лоджия 2,7 × 2,2 м: тёмная ниша, окно с дверью в глубине, глухое ограждение
  const lx = 288, ly = 48, lw = 192, lh = 158;
  g.fillStyle = 'rgba(0,0,0,0.3)'; g.fillRect(lx - 4, ly - 4, lw + 8, lh + 8);
  let gr = g.createLinearGradient(0, ly, 0, ly + lh); gr.addColorStop(0, '#2a2622'); gr.addColorStop(1, '#5b534a'); g.fillStyle = gr; g.fillRect(lx, ly, lw, lh);
  glass(lx + 14, ly + 16, 96, 86); glass(lx + 122, ly + 16, 54, 86 + 40); g.fillStyle = '#d9d5cc'; g.fillRect(lx + 60, ly + 16, 3, 86);
  g.fillStyle = '#aeb6b8'; g.fillRect(lx - 2, ly + lh - 66, lw + 4, 66); g.fillStyle = 'rgba(0,0,0,0.22)'; g.fillRect(lx - 2, ly + lh - 66, lw + 4, 4); for (let i = 1; i < 6; i++) g.fillRect(lx + i * 32, ly + lh - 62, 2, 62); // ограждение
  const [e, h] = mk();
  h.fillStyle = '#000'; h.fillRect(0, 0, W, Hh);
  gr = h.createLinearGradient(0, wy, 0, wy + wh); gr.addColorStop(0, '#ffdca6'); gr.addColorStop(1, '#f2a85c'); h.fillStyle = gr; h.fillRect(wx, wy, ww, wh);
  h.fillStyle = 'rgba(0,0,0,0.5)'; h.fillRect(wx + ww * 0.62, wy, 4, wh); h.fillStyle = 'rgba(60,30,10,0.35)'; h.fillRect(wx, wy + 60, ww, wh - 60);
  h.fillStyle = '#d99a52'; h.fillRect(lx + 14, ly + 16, 96, 76); h.fillRect(lx + 122, ly + 16, 54, 76); h.fillStyle = 'rgba(255,200,130,0.16)'; h.fillRect(lx, ly, lw, lh - 66);
  const tex = (cv) => { const t = new THREE.CanvasTexture(cv); t.colorSpace = THREE.SRGBColorSpace; t.wrapS = t.wrapT = THREE.RepeatWrapping; t.anisotropy = 4; return t; };
  return { map: tex(c), emissive: tex(e) };
}
// свет горит не во всех окнах: lit — доля окон со светом на этой стене, seed — своя раскладка у каждой стены
function windowGlow(mat) {
  mat.onBeforeCompile = (sh) => {
    sh.vertexShader = sh.vertexShader.replace('#include <common>', '#include <common>\nattribute float lit; attribute float seed; varying float vLit; varying float vSeed;').replace('#include <begin_vertex>', '#include <begin_vertex>\nvLit = lit; vSeed = seed;');
    sh.fragmentShader = sh.fragmentShader.replace('#include <common>', '#include <common>\nvarying float vLit; varying float vSeed;')
      .replace('#include <emissivemap_fragment>', '#include <emissivemap_fragment>\n{ float hh = fract(sin(dot(floor(vMapUv) + vSeed, vec2(12.9898, 78.233))) * 43758.5453); totalEmissiveRadiance *= step(1.0 - vLit, hh) * (0.55 + 0.9 * fract(hh * 7.31)); }');
  };
}
const APT = ['#cfc8ba', '#c6bdab', '#c4bdb3', '#cec3b3', '#b9afa0', '#ccbfab', '#bdb2a1', '#d6c9a3', '#cfb6a8', '#bdc4c8', '#b0a28f'];
const AWN = ['#d9534a', '#3f7fbf', '#e0b23c', '#4d9a62', '#f2efe6', '#c96a2e', '#7a5ea8'];

/**
 * blocks — [{ p: [[x, z], …], lv: этажей, k: 'apt' | 'low' | 'shed', far?: 1 }] в метрах от центра дома для центральной плитки снимка;
 * соседние плитки зеркальны. far — только в соседних плитках (там, где на снимке повторяется сам дом).
 */
export function buildBlocks({ blocks, tile, radius, rand, uvR, roofMat, y = -1.41 }) {
  const mk = () => ({ p: [], n: [], u: [], c: [], l: [], s: [] });
  const W = mk(), Ap = mk(), St = mk(), rp = [], rn = [], ru = [];
  const col = new THREE.Color(), a = new V3(), b = new V3(), c = new V3(), n = new V3();
  const T = Math.ceil((radius + tile / 2) / tile);
  const wall = (buf, ax, az, bx, bz, y0, h, vr, lit, seed, mod) => { // стена от A к B; нормаль (−dz, dx) смотрит наружу
    const len = Math.hypot(bx - ax, bz - az); if (len < 0.3) return;
    const nm = Math.max(1, Math.round(len / mod)), nx = -(bz - az) / len, nz = (bx - ax) / len;
    const P = [[ax, y0, az], [bx, y0, bz], [bx, y0 + h, bz], [ax, y0 + h, az]], U = [[0, 0], [nm, 0], [nm, vr], [0, vr]];
    [0, 1, 2, 0, 2, 3].forEach((i) => { buf.p.push(...P[i]); buf.u.push(...U[i]); buf.n.push(nx, 0, nz); buf.c.push(col.r, col.g, col.b); buf.l.push(lit); buf.s.push(seed); });
  };
  const roofTri = (p0, p1, p2) => {
    a.set(...p0); b.set(...p1); c.set(...p2); n.subVectors(b, a).cross(c.clone().sub(a)).normalize();
    const pts = n.y < 0 ? [p0, p2, p1] : [p0, p1, p2]; if (n.y < 0) n.negate();
    pts.forEach((p) => { rp.push(...p); rn.push(n.x, n.y, n.z); ru.push(p[0] / (2 * uvR) + 0.5, -p[2] / (2 * uvR) + 0.5); });
  };
  const area2 = (q) => { let s = 0; for (let i = 0; i < q.length; i++) { const p0 = q[i], p1 = q[(i + 1) % q.length]; s += p0[0] * p1[1] - p1[0] * p0[1]; } return s; };
  let count = 0;
  for (let ti = -T; ti <= T; ti++) for (let tj = -T; tj <= T; tj++) for (let bi = 0; bi < blocks.length; bi++) {
    const B = blocks[bi]; const r1 = rand(), r2 = rand(), r3 = rand(), r4 = rand();
    if (B.far && !ti && !tj) continue;
    let q = B.p.map(([x, z]) => [ti * tile + (ti & 1 ? -x : x), tj * tile + (tj & 1 ? -z : z)]);
    let cx = 0, cz = 0; q.forEach((p) => { cx += p[0] / q.length; cz += p[1] / q.length; }); if (cx * cx + cz * cz > radius * radius) continue;
    if (area2(q) > 0) q = q.slice().reverse(); // обход такой, чтобы нормали стен смотрели наружу
    const shed = B.k === 'shed', lv = B.lv || 1;
    const apt = B.k === 'apt', h = shed ? 3.3 : apt ? lv * 3.0 + 0.4 : lv * 3.2 + 0.3, mod = apt ? 7.2 : 3.6, buf = shed ? St : apt ? Ap : W;
    col.set(shed ? AWN[Math.floor(r3 * AWN.length)] : APT[Math.floor(r3 * APT.length)]); if (shed) col.lerp(new THREE.Color('#ffffff'), 0.25);
    const lit = shed ? 0.3 : apt ? 0.3 + r4 * 0.3 : 0.15 + r4 * 0.35, seed = Math.floor(r2 * 97);
    // ближайший к контуру прямоугольник: оси вдоль самой длинной стороны
    let li = 0, ll = 0; for (let i = 0; i < q.length; i++) { const p0 = q[i], p1 = q[(i + 1) % q.length], d = Math.hypot(p1[0] - p0[0], p1[1] - p0[1]); if (d > ll) { ll = d; li = i; } }
    const p0 = q[li], p1 = q[(li + 1) % q.length], ux = (p1[0] - p0[0]) / ll, uz = (p1[1] - p0[1]) / ll, vx = -uz, vz = ux;
    let u0 = 1e9, u1 = -1e9, v0 = 1e9, v1 = -1e9; q.forEach((p) => { const u = p[0] * ux + p[1] * uz, v = p[0] * vx + p[1] * vz; u0 = Math.min(u0, u); u1 = Math.max(u1, u); v0 = Math.min(v0, v); v1 = Math.max(v1, v); });
    const L = u1 - u0, Wd = v1 - v0, rect = Math.abs(area2(q)) / 2 > 0.88 * L * Wd;
    const ye = y + h;
    if (rect) {
      const ov = shed ? 0.6 : 0.4, P = (u, v, yy) => [ux * (u0 + u) + vx * (v0 + v), yy, uz * (u0 + u) + vz * (v0 + v)];
      let ring = [P(ov, ov, 0), P(L - ov, ov, 0), P(L - ov, Wd - ov, 0), P(ov, Wd - ov, 0)].map((p) => [p[0], p[2]]); if (area2(ring) > 0) ring.reverse();
      ring.forEach((p, i) => { const e = ring[(i + 1) % 4]; wall(buf, p[0], p[1], e[0], e[1], y, h, shed ? 1 : lv, lit, seed + i * 7, mod); });
      // вальмовая крыша с коньком вдоль длинной стороны; на неё «натянут» снимок
      const long = L >= Wd, LL = long ? L : Wd, WW = long ? Wd : L, PP = long ? P : (u, v, yy) => P(v, u, yy);
      const rise = shed ? 0.8 : clamp(WW / 2 * 0.3, 0.8, 2.3), inset = Math.min(WW / 2, LL / 2 - 0.05), yr = ye + rise;
      const e00 = PP(0, 0, ye), e10 = PP(LL, 0, ye), e11 = PP(LL, WW, ye), e01 = PP(0, WW, ye), k0 = PP(inset, WW / 2, yr), k1 = PP(LL - inset, WW / 2, yr);
      roofTri(e00, e10, k1); roofTri(e00, k1, k0); roofTri(e11, e01, k0); roofTri(e11, k0, k1); roofTri(e01, e00, k0); roofTri(e10, e11, k1);
    } else {
      // сложный контур (буквой П, Н, Г): стены по контуру с парапетом и плоская крыша
      q.forEach((p, i) => { const e = q[(i + 1) % q.length]; wall(buf, p[0], p[1], e[0], e[1], y, h + 0.5, shed ? 1 : lv + 0.15, lit, seed + i * 7, mod); });
      const tris = THREE.ShapeUtils.triangulateShape(q.map((p) => new THREE.Vector2(p[0], p[1])), []);
      tris.forEach(([i, j, k]) => roofTri([q[i][0], ye, q[i][1]], [q[j][0], ye, q[j][1]], [q[k][0], ye, q[k][1]]));
    }
    count++;
  }
  const f32 = (arr, k) => new THREE.BufferAttribute(new Float32Array(arr), k);
  const geo = (bf) => { const g = new THREE.BufferGeometry(); g.setAttribute('position', f32(bf.p, 3)); g.setAttribute('normal', f32(bf.n, 3)); g.setAttribute('uv', f32(bf.u, 2)); g.setAttribute('color', f32(bf.c, 3)); g.setAttribute('lit', f32(bf.l, 1)); g.setAttribute('seed', f32(bf.s, 1)); return g; };
  const rg = new THREE.BufferGeometry(); rg.setAttribute('position', f32(rp, 3)); rg.setAttribute('normal', f32(rn, 3)); rg.setAttribute('uv', f32(ru, 2));
  const mat = (tx) => { const m = new THREE.MeshStandardMaterial({ map: tx.map, emissiveMap: tx.emissive, emissive: '#ffffff', emissiveIntensity: 0, vertexColors: true, roughness: 0.94, metalness: 0, side: THREE.DoubleSide }); m.envMapIntensity = 0.3; windowGlow(m); return m; };
  const wallMat = mat(wallTextures()), panelMat = mat(panelTextures()), stallMat = mat(stallTextures());
  const group = new THREE.Group();
  [new THREE.Mesh(geo(W), wallMat), new THREE.Mesh(geo(Ap), panelMat), new THREE.Mesh(geo(St), stallMat), new THREE.Mesh(rg, roofMat)].forEach((m) => { m.castShadow = m.receiveShadow = true; m.frustumCulled = false; group.add(m); });
  return { group, wallMat, mats: [wallMat, panelMat, stallMat], count };
}

/* ---------- маршрут машины: ломаная со скруглёнными поворотами ---------- */
export function makeRoute(pts, rad = 7) {
  const segs = []; let len = 0, cur = pts[0];
  const line = (p, q) => { const l = Math.hypot(q[0] - p[0], q[1] - p[1]); if (l > 1e-6) { segs.push({ s0: len, l, p, d: [(q[0] - p[0]) / l, (q[1] - p[1]) / l] }); len += l; } };
  for (let i = 1; i < pts.length; i++) {
    const p = pts[i], nx = pts[i + 1];
    if (!nx) { line(cur, p); break; }
    const l1 = Math.hypot(p[0] - cur[0], p[1] - cur[1]), l2 = Math.hypot(nx[0] - p[0], nx[1] - p[1]);
    const d1 = [(p[0] - cur[0]) / l1, (p[1] - cur[1]) / l1], d2 = [(nx[0] - p[0]) / l2, (nx[1] - p[1]) / l2];
    const cr = d1[0] * d2[1] - d1[1] * d2[0], ang = Math.atan2(cr, d1[0] * d2[0] + d1[1] * d2[1]);
    if (Math.abs(ang) < 0.02) { line(cur, p); cur = p; continue; }
    const t = Math.min(rad * Math.tan(Math.abs(ang) / 2), l1 * 0.45, l2 * 0.45), r = t / Math.tan(Math.abs(ang) / 2), sg = Math.sign(ang);
    const A = [p[0] - d1[0] * t, p[1] - d1[1] * t], C = [A[0] - d1[1] * r * sg, A[1] + d1[0] * r * sg];
    line(cur, A); segs.push({ s0: len, l: r * Math.abs(ang), arc: 1, C, r, a0: Math.atan2(A[1] - C[1], A[0] - C[0]), sg, turn: 1 }); len += r * Math.abs(ang);
    cur = [p[0] + d2[0] * t, p[1] + d2[1] * t];
  }
  const turns = segs.filter((s) => s.arc).map((s) => [s.s0, s.s0 + s.l]);
  let k = 0;
  /** положение на расстоянии s от начала, со сдвигом off вправо по ходу: out = { x, z, rot, fx, fz } */
  const at = (s, off, out) => {
    if (s < segs[k].s0 || s > segs[k].s0 + segs[k].l) { k = 0; while (k < segs.length - 1 && s > segs[k].s0 + segs[k].l) k++; }
    const g = segs[k], u = clamp(s - g.s0, 0, g.l); let x, z, dx, dz;
    if (g.arc) { const an = g.a0 + g.sg * u / g.r; x = g.C[0] + Math.cos(an) * g.r; z = g.C[1] + Math.sin(an) * g.r; dx = -Math.sin(an) * g.sg; dz = Math.cos(an) * g.sg; }
    else { x = g.p[0] + g.d[0] * u; z = g.p[1] + g.d[1] * u; dx = g.d[0]; dz = g.d[1]; }
    out.x = x - dz * off; out.z = z + dx * off; out.fx = dx; out.fz = dz; out.rot = Math.atan2(-dz, dx); return out;
  };
  const near = (px, pz) => { const o = {}; let best = 0, bd = 1e18; for (let s = 0; s <= len; s += 0.5) { at(s, 0, o); const d = (o.x - px) ** 2 + (o.z - pz) ** 2; if (d < bd) { bd = d; best = s; } } return [best, Math.sqrt(bd)]; };
  return { len, at, near, turns };
}

/* ---------- геометрия с цветом по вершинам ---------- */
function paint(parts) { // [[geometry, '#цвет'], …] → одна геометрия без индексов
  let total = 0; const list = parts.map(([g, c]) => { const ng = g.index ? g.toNonIndexed() : g; total += ng.attributes.position.count; return [ng, new THREE.Color(c)]; });
  const pos = new Float32Array(total * 3), nor = new Float32Array(total * 3), col = new Float32Array(total * 3); let o = 0;
  list.forEach(([g, c]) => {
    if (!g.attributes.normal) g.computeVertexNormals();
    pos.set(g.attributes.position.array, o * 3); nor.set(g.attributes.normal.array, o * 3);
    for (let i = 0; i < g.attributes.position.count; i++) { col[(o + i) * 3] = c.r; col[(o + i) * 3 + 1] = c.g; col[(o + i) * 3 + 2] = c.b; }
    o += g.attributes.position.count;
  });
  const out = new THREE.BufferGeometry(); out.setAttribute('position', new THREE.BufferAttribute(pos, 3)); out.setAttribute('normal', new THREE.BufferAttribute(nor, 3)); out.setAttribute('color', new THREE.BufferAttribute(col, 3));
  return out;
}
const box = (w, h, d, x, y, z) => new THREE.BoxGeometry(w, h, d).translate(x, y, z);
function taper(x0, x1, hw0, y0, X0, X1, hw1, y1) { // усечённая призма: низ x0…x1 шириной 2·hw0, верх X0…X1 шириной 2·hw1
  const v = [[x0, y0, -hw0], [x1, y0, -hw0], [x1, y0, hw0], [x0, y0, hw0], [X0, y1, -hw1], [X1, y1, -hw1], [X1, y1, hw1], [X0, y1, hw1]];
  const q = [[0, 4, 5, 1], [1, 5, 6, 2], [2, 6, 7, 3], [3, 7, 4, 0], [4, 7, 6, 5]]; const p = [];
  q.forEach(([i, j, k, l]) => { p.push(...v[i], ...v[j], ...v[k], ...v[i], ...v[k], ...v[l]); });
  const g = new THREE.BufferGeometry(); g.setAttribute('position', new THREE.BufferAttribute(new Float32Array(p), 3)); g.computeVertexNormals(); return g;
}
const wheel = (x, z) => new THREE.CylinderGeometry(0.33, 0.33, 0.24, 10).rotateX(Math.PI / 2).translate(x, 0.33, z);

function carParts(kind) {
  const W = '#ffffff', GL = '#151c24', TY = '#131416', DK = '#2a2c30';
  if (kind === 'van') {
    return {
      len: 5.3, wid: 1.95,
      body: paint([[box(4.3, 1.8, 1.92, -0.45, 1.2, 0), W], [box(0.95, 0.95, 1.9, 2.15, 0.78, 0), W]]),
      trim: paint([[box(3.5, 0.52, 1.95, -0.6, 1.62, 0), GL], [taper(1.7, 2.62, 0.95, 1.25, 1.7, 1.95, 0.92, 2.1), GL], [wheel(1.7, 0.86), TY], [wheel(1.7, -0.86), TY], [wheel(-1.75, 0.86), TY], [wheel(-1.75, -0.86), TY], [box(0.1, 0.22, 1.9, 2.62, 0.42, 0), DK], [box(0.1, 0.22, 1.9, -2.6, 0.42, 0), DK]]),
      lights: paint([[box(0.05, 0.14, 0.3, 2.64, 0.78, 0.68), '#fff4d6'], [box(0.05, 0.14, 0.3, 2.64, 0.78, -0.68), '#fff4d6'], [box(0.05, 0.3, 0.14, -2.61, 1.1, 0.82), '#ff2418'], [box(0.05, 0.3, 0.14, -2.61, 1.1, -0.82), '#ff2418']]),
    };
  }
  return {
    len: 4.4, wid: 1.76,
    body: paint([[box(4.4, 0.56, 1.76, 0, 0.56, 0), W], [box(1.34, 0.07, 1.38, -0.39, 1.365, 0), W]]),
    trim: paint([[taper(-1.42, 0.74, 0.815, 0.9, -1.0, 0.24, 0.705, 1.33), GL], [wheel(1.38, 0.8), TY], [wheel(1.38, -0.8), TY], [wheel(-1.36, 0.8), TY], [wheel(-1.36, -0.8), TY], [box(0.08, 0.2, 1.72, 2.2, 0.4, 0), DK], [box(0.08, 0.2, 1.72, -2.2, 0.4, 0), DK]]),
    lights: paint([[box(0.05, 0.13, 0.36, 2.21, 0.68, 0.6), '#fff4d6'], [box(0.05, 0.13, 0.36, 2.21, 0.68, -0.6), '#fff4d6'], [box(0.05, 0.12, 0.4, -2.21, 0.7, 0.6), '#ff2418'], [box(0.05, 0.12, 0.4, -2.21, 0.7, -0.6), '#ff2418']]),
  };
}

function softTex(kind) {
  const c = document.createElement('canvas'); c.width = c.height = 64; const g = c.getContext('2d');
  const gr = g.createRadialGradient(32, 32, 0, 32, 32, 32);
  if (kind === 'beam') { gr.addColorStop(0, 'rgba(255,236,190,0.95)'); gr.addColorStop(0.4, 'rgba(255,220,160,0.4)'); gr.addColorStop(1, 'rgba(255,210,140,0)'); } else { gr.addColorStop(0, 'rgba(0,0,0,0.85)'); gr.addColorStop(0.55, 'rgba(0,0,0,0.5)'); gr.addColorStop(1, 'rgba(0,0,0,0)'); }
  g.fillStyle = gr; g.fillRect(0, 0, 64, 64); const t = new THREE.CanvasTexture(c); t.colorSpace = THREE.SRGBColorSpace; return t;
}

const CAR_COLORS = ['#e9eaec', '#e9eaec', '#e9eaec', '#e9eaec', '#dfe1e3', '#b9bcc0', '#b9bcc0', '#8d9298', '#5f646b', '#1d1e21', '#1d1e21', '#22344f', '#8c1f1c', '#c9b891', '#2f4a3a'];
const CLOTHES = ['#e8e6e0', '#f2f0ea', '#2f3b52', '#3a3f47', '#7a2f3a', '#a43a4c', '#2f6b5a', '#c9a23a', '#6b3f8a', '#b65a2a', '#3f6fa8', '#d9d2c2', '#8a8f96', '#1f2226'];
const DRESS = ['#b0233a', '#7a2f8f', '#1f7a6a', '#d0a11e', '#c2452d', '#2f5fa8', '#e3dccb', '#8a1f4f', '#3f8f4a'];
const SKIN = ['#c99a7a', '#b98566', '#d8ab8c', '#a8714f'];
const PANTS = ['#23262c', '#2f3b52', '#4a4f57', '#6b6253', '#1b1c1f'];

const CAR_MIX = ['saloon', 'saloon', 'saloon', 'sedan', 'sedan', 'sedan', 'hatch', 'hatch', 'hatch', 'wagon', 'wagon', 'minivan', 'minivan', 'van'];
const HAIR = ['#17120f', '#1c1512', '#241a14', '#3a2a1e', '#6b6660'];
const FRAMES = 12; // кадров шага, запечённых из анимации

/**
 * Машины на двух улицах и на парковке, пешеходы на тротуарах.
 * o.roads — { h: { z, x0, x1 }, v: { x, z0, z1 } } (оси улиц и где кончается асфальт модели), o.groundY(x, z) — высота покрытия.
 * Сначала всё собирается из простых фигур; когда догружаются готовые модели (o.carsUrl + o.carsImg, o.walkerUrl), фигуры заменяются ими.
 */
export class Life {
  constructor(o) {
    this.o = o; const rand = o.rand; this.rand = rand; this.group = new THREE.Group(); this.t = 0;
    const R = o.roads; this.R = R; this.W = o.span || 520; // машины ездят в пределах ±W метров и «переезжают» на другой конец
    const gY = o.groundY;
    // ----- машины
    const kinds = { car: carParts('car'), van: carParts('van') }; this.kinds = kinds;
    const moving = [], parked = [];
    // маршруты: по умолчанию две прямые улицы; главная (main) — та, которой уступают на перекрёстке
    const W = this.W, defs = o.routes || [
      { pts: [[-W, R.h.z], [W, R.h.z]], n: o.carsH || 9, main: 1 }, { pts: [[W, R.h.z], [-W, R.h.z]], n: o.carsH || 9, main: 1 },
      { pts: [[R.v.x, -W], [R.v.x, W]], n: o.carsV || 5 }, { pts: [[R.v.x, W], [R.v.x, -W]], n: o.carsV || 5 }];
    this.routes = defs.map((d) => { const rt = makeRoute(d.pts, d.r || 7); rt.main = !!d.main; rt.sx = rt.near(R.v.x, R.h.z)[0]; rt.n = d.n; return rt; });
    this.routes.forEach((rt) => {
      for (let i = 0; i < rt.n; i++) {
        const kind = rand() < 0.16 ? 'van' : 'car';
        moving.push({ rt, kind, s: (i + 0.15 + rand() * 0.7) * (rt.len / rt.n), v0: (rt.main ? 9.5 : 8) + rand() * 3.5, v: 8, jit: (rand() - 0.5) * 0.4, y: null, color: kind === 'van' ? (rand() < 0.75 ? '#eceded' : '#d8c24a') : CAR_COLORS[Math.floor(rand() * CAR_COLORS.length)] });
      }
    });
    (o.parked || []).forEach(([x, z, deg]) => { if (rand() < (o.parkedShare == null ? 0.7 : o.parkedShare)) parked.push({ x, z, rot: (deg + (rand() < 0.5 ? 180 : 0)) * Math.PI / 180, kind: rand() < 0.08 ? 'van' : 'car', color: CAR_COLORS[Math.floor(rand() * CAR_COLORS.length)], y: gY(x, z) }); });
    this.moving = moving; this.parked = parked; this.cars = [...moving, ...parked];
    const bodyMat = new THREE.MeshStandardMaterial({ roughness: 0.42, metalness: 0.25 }); bodyMat.envMapIntensity = 0.7;
    const trimMat = new THREE.MeshStandardMaterial({ vertexColors: true, roughness: 0.5, metalness: 0.1 }); trimMat.envMapIntensity = 0.9;
    this.lightMat = new THREE.MeshBasicMaterial({ vertexColors: true, toneMapped: false });
    this.carMeshes = []; const tmpC = new THREE.Color();
    Object.keys(kinds).forEach((k) => {
      const mv = moving.filter((c) => c.kind === k), all = this.cars.filter((c) => c.kind === k); if (!all.length) return;
      const body = new THREE.InstancedMesh(kinds[k].body, bodyMat, all.length), trim = new THREE.InstancedMesh(kinds[k].trim, trimMat, all.length), lights = new THREE.InstancedMesh(kinds[k].lights, this.lightMat, Math.max(1, mv.length));
      all.forEach((c, i) => { body.setColorAt(i, tmpC.set(c.color)); c.len = kinds[k].len; c.wid = kinds[k].wid; c.parts = [[body, i], [trim, i]]; c.light = i < mv.length ? [lights, i, 1, 1, 1] : null; });
      [body, trim, lights].forEach((m) => { m.frustumCulled = false; this.group.add(m); this.carMeshes.push(m); }); body.receiveShadow = true;
    });
    this.blobMat = new THREE.MeshBasicMaterial({ map: softTex('shadow'), transparent: true, depthWrite: false, opacity: 0.5, toneMapped: false, polygonOffset: true, polygonOffsetFactor: -2, polygonOffsetUnits: -2 });
    const flat = new THREE.PlaneGeometry(1, 1).rotateX(-Math.PI / 2);
    this.carBlobs = new THREE.InstancedMesh(flat, this.blobMat, this.cars.length); this.carBlobs.frustumCulled = false; this.carBlobs.renderOrder = 1; this.group.add(this.carBlobs);
    this.beamMat = new THREE.MeshBasicMaterial({ map: softTex('beam'), transparent: true, depthWrite: false, opacity: 0, blending: THREE.AdditiveBlending, toneMapped: false, polygonOffset: true, polygonOffsetFactor: -3, polygonOffsetUnits: -3 });
    this.beams = new THREE.InstancedMesh(flat, this.beamMat, Math.max(1, moving.length)); this.beams.frustumCulled = false; this.beams.renderOrder = 2; this.group.add(this.beams);
    this._at = {};
    // ----- люди
    const people = []; const paths = (o.paths || []).map(([ax, az, bx, bz, n]) => {
      const len = Math.hypot(bx - ax, bz - az), m = Math.max(2, Math.ceil(len)), ys = new Float32Array(m + 1);
      for (let i = 0; i <= m; i++) ys[i] = gY(ax + (bx - ax) * i / m, az + (bz - az) * i / m);
      return { ax, az, bx, bz, len, ys, m, n };
    });
    const pick = (arr) => arr[Math.floor(rand() * arr.length)];
    const person = (extra) => {
      const dress = rand() < 0.4, top = dress ? pick(DRESS) : pick(CLOTHES);
      return { s: 0.93 + rand() * 0.13, dress, top, legs: dress ? '#3b2f2a' : pick(PANTS), skin: pick(SKIN), arms: rand() < 0.5, scarf: dress && rand() < 0.6, hair: pick(HAIR), ph: rand() * 6.28, ...extra };
    };
    paths.forEach((p, pi) => { for (let i = 0; i < p.n; i++) people.push(person({ path: pi, t: rand() * p.len, dir: rand() < 0.5 ? 1 : -1, sp: 1.05 + rand() * 0.5, lat: (rand() - 0.5) * 1.3 })); });
    (o.standing || []).forEach(([x, z, deg]) => people.push(person({ x, z, y: gY(x, z), rot: deg * Math.PI / 180, sp: 0 })));
    people.forEach((p) => { p.scarfCol = p.scarf ? (rand() < 0.5 ? '#f1eee6' : p.top) : null; });
    this.people = people; this.paths = paths;
    const pm = () => new THREE.MeshStandardMaterial({ roughness: 0.9, metalness: 0 });
    const np = Math.max(1, people.length);
    this.pTorso = new THREE.InstancedMesh(new THREE.BoxGeometry(0.24, 1, 0.4), pm(), np);
    this.pLegs = new THREE.InstancedMesh(new THREE.BoxGeometry(0.16, 0.84, 0.15).translate(0, -0.42, 0), pm(), np * 2);
    this.pArms = new THREE.InstancedMesh(new THREE.BoxGeometry(0.11, 0.6, 0.11).translate(0, -0.3, 0), pm(), np * 2);
    this.pHead = new THREE.InstancedMesh(new THREE.SphereGeometry(0.118, 8, 6), pm(), np);
    this.pBlob = new THREE.InstancedMesh(flat, this.blobMat, np); this.pBlob.renderOrder = 1;
    people.forEach((p, i) => {
      this.pTorso.setColorAt(i, tmpC.set(p.top)); this.pHead.setColorAt(i, tmpC.set(p.scarfCol || p.skin));
      for (let k = 0; k < 2; k++) { this.pLegs.setColorAt(i * 2 + k, tmpC.set(p.legs)); this.pArms.setColorAt(i * 2 + k, tmpC.set(p.arms ? p.top : p.skin)); }
    });
    this.simple = [this.pTorso, this.pLegs, this.pArms, this.pHead];
    [...this.simple, this.pBlob].forEach((m) => { m.frustumCulled = false; this.group.add(m); });
    this._m = new THREE.Matrix4(); this._q = new THREE.Quaternion(); this._q2 = new THREE.Quaternion(); this._p = new V3(); this._s = new V3(); this._e = new THREE.Euler();
    this._placeParked(); this.update(0);
    // готовые модели догружаются отдельно; если не загрузились — остаются простые фигуры
    const wait = o.wait || (() => {});
    if (o.carsUrl && o.carsImg) { wait(1); this._loadCars(o.carsUrl, o.carsImg).catch(() => {}).then(() => wait(-1)); }
    if (o.walkerUrl) { wait(1); this._loadWalker(o.walkerUrl).catch(() => {}).then(() => wait(-1)); }
  }

  /* ---------- машины-модели: геометрия из cars.json, окраски — плитки из cars.png ---------- */
  async _loadCars(url, imgUrl) {
    const [data, img] = await Promise.all([fetch(url).then((r) => r.json()), new Promise((res, rej) => { const im = new Image(); im.onload = () => res(im); im.onerror = rej; im.src = imgUrl; })]);
    const T = data.tile, texs = new Map(), types = new Map(data.cars.map((c) => [c.k, c])), rand = this.rand;
    const tex = (i) => {
      if (!texs.has(i)) { const cv = document.createElement('canvas'); cv.width = cv.height = T; cv.getContext('2d').drawImage(img, (i % data.cols) * T, Math.floor(i / data.cols) * T, T, T, 0, 0, T, T); const t = new THREE.CanvasTexture(cv); t.colorSpace = THREE.SRGBColorSpace; t.anisotropy = 4; t.wrapS = t.wrapT = THREE.RepeatWrapping; const m = new THREE.MeshStandardMaterial({ map: t, roughness: 0.5, metalness: 0.12, flatShading: true }); m.envMapIntensity = 0.6; texs.set(i, m); }
      return texs.get(i);
    };
    const geos = new Map(); types.forEach((c, k) => { const g = new THREE.BufferGeometry(); g.setAttribute('position', new THREE.BufferAttribute(new Float32Array(c.pos), 3)); g.setAttribute('uv', new THREE.BufferAttribute(new Float32Array(c.uv), 2)); g.computeVertexNormals(); geos.set(k, g); });
    const lg = paint([[box(0.03, 0.1, 0.3, 1, 0.47, 0.62), '#fff4d6'], [box(0.03, 0.1, 0.3, 1, 0.47, -0.62), '#fff4d6'], [box(0.03, 0.09, 0.3, -1, 0.52, 0.62), '#ff2418'], [box(0.03, 0.09, 0.3, -1, 0.52, -0.62), '#ff2418']]);
    const lights = new THREE.InstancedMesh(lg, this.lightMat, Math.max(1, this.moving.length));
    const groups = new Map();
    this.cars.forEach((c) => { const k = c.kind === 'van' && types.has('van') ? 'van' : CAR_MIX[Math.floor(rand() * (CAR_MIX.length - 1))]; const ty = types.get(k) || data.cars[0]; c.type = ty.k; c.tile = ty.tiles[Math.floor(rand() * ty.tiles.length)]; c.len = ty.len; c.wid = ty.wid; const key = c.type + ':' + c.tile; if (!groups.has(key)) groups.set(key, []); groups.get(key).push(c); });
    this.carMeshes.forEach((m) => { this.group.remove(m); }); this.carMeshes = [lights];
    groups.forEach((list) => {
      const mesh = new THREE.InstancedMesh(geos.get(list[0].type), tex(list[0].tile), list.length); mesh.frustumCulled = false; mesh.receiveShadow = true; this.group.add(mesh); this.carMeshes.push(mesh);
      list.forEach((c, i) => { c.parts = [[mesh, i]]; });
    });
    this.moving.forEach((c, i) => { c.light = [lights, i, c.len / 2 + 0.015, c.type === 'van' || c.type === 'minivan' ? 1.7 : 1.28, c.wid / 2]; });
    this.parked.forEach((c) => { c.light = null; });
    lights.frustumCulled = false; this.group.add(lights);
    this._placeParked(); this.update(0);
  }

  /* ---------- пешеход-модель: скелетная анимация шага запекается в FRAMES кадров, люди рисуются копиями нужного кадра ---------- */
  async _loadWalker(url) {
    const gltf = await (this.o.loadGltf ? this.o.loadGltf(url) : new GLTFLoader().loadAsync(url)); let sm = null; gltf.scene.traverse((o) => { if (o.isSkinnedMesh) sm = o; }); if (!sm || !gltf.animations.length) return;
    const clip = gltf.animations[0], mixer = new THREE.AnimationMixer(gltf.scene); mixer.clipAction(clip).play();
    const pos = sm.geometry.attributes.position, n = pos.count, v = new V3(), frames = [];
    const bone = (re) => sm.skeleton.bones.filter((b) => re.test(b.name)), wp = (b) => b.getWorldPosition(new V3());
    let fwd = new V3();
    for (let f = 0; f < FRAMES; f++) {
      mixer.setTime(clip.duration * f / FRAMES); gltf.scene.updateMatrixWorld(true); sm.skeleton.update();
      const arr = new Float32Array(n * 3);
      for (let i = 0; i < n; i++) { v.fromBufferAttribute(pos, i); sm.applyBoneTransform(i, v); v.applyMatrix4(sm.matrixWorld); arr[i * 3] = v.x; arr[i * 3 + 1] = v.y; arr[i * 3 + 2] = v.z; }
      frames.push(arr);
      bone(/leg_joint_._5/).forEach((b) => { if (b.parent) fwd.add(wp(b).sub(wp(b.parent))); }); // от щиколотки к носку — «вперёд»
    }
    // приводим к единому виду: рост 1, ступни на нуле, взгляд вдоль +X
    fwd.y = 0; const ang = fwd.lengthSq() > 1e-6 ? Math.atan2(fwd.z, fwd.x) : 0, cs = Math.cos(ang), sn = Math.sin(ang);
    let y0 = 1e9, y1 = -1e9, cx = 0, cz = 0; const a0 = frames[0]; for (let i = 0; i < n; i++) { y0 = Math.min(y0, a0[i * 3 + 1]); y1 = Math.max(y1, a0[i * 3 + 1]); cx += a0[i * 3] / n; cz += a0[i * 3 + 2] / n; }
    const k = 1 / (y1 - y0);
    frames.forEach((arr) => { for (let i = 0; i < n; i++) { const x = (arr[i * 3] - cx) * k, z = (arr[i * 3 + 2] - cz) * k; arr[i * 3] = x * cs + z * sn; arr[i * 3 + 1] = (arr[i * 3 + 1] - y0) * k; arr[i * 3 + 2] = -x * sn + z * cs; } });
    // части тела по ведущей кости: 0 кожа, 1 верх одежды, 2 брюки/юбка, 3 обувь, 4 предплечье, 5 волосы/платок, 6 голень
    const si = sm.geometry.attributes.skinIndex, sw = sm.geometry.attributes.skinWeight, part = new Float32Array(n), b0 = frames[0]; let hTop = 0, hBot = 9;
    const lead = new Array(n);
    for (let i = 0; i < n; i++) { let bi = 0, bw = -1; for (let j = 0; j < 4; j++) { const w = sw.getComponent(i, j); if (w > bw) { bw = w; bi = si.getComponent(i, j); } } lead[i] = sm.skeleton.bones[bi].name; if (/neck_joint_2|head/i.test(lead[i])) { hTop = Math.max(hTop, b0[i * 3 + 1]); hBot = Math.min(hBot, b0[i * 3 + 1]); } }
    for (let i = 0; i < n; i++) {
      const nm = lead[i], y = b0[i * 3 + 1], x = b0[i * 3];
      part[i] = /leg_joint_._5/.test(nm) ? 3 : /leg_joint_._3/.test(nm) ? (y < 0.07 ? 3 : 6) : /leg_joint/.test(nm) ? 2 : /arm_joint_._3/.test(nm) ? 4 : /arm_joint/.test(nm) ? 1 : /neck_joint_2|head/i.test(nm) ? (y > hBot + (hTop - hBot) * 0.62 || x < -0.012 ? 5 : 0) : /neck/i.test(nm) ? 0 : 1;
    }
    const index = sm.geometry.index, np = Math.max(1, this.people.length);
    const mat = new THREE.MeshStandardMaterial({ roughness: 0.88, metalness: 0 });
    mat.onBeforeCompile = (sh) => {
      sh.vertexShader = sh.vertexShader.replace('#include <common>', '#include <common>\nattribute float aPart; attribute vec3 iA; attribute vec3 iB; attribute vec3 iC; attribute vec3 iD; attribute vec2 iF; varying vec3 vPart;')
        .replace('#include <begin_vertex>', '#include <begin_vertex>\nvPart = aPart < 0.5 ? iC : aPart < 1.5 ? iA : aPart < 2.5 ? iB : aPart < 3.5 ? vec3(0.06) : aPart < 4.5 ? mix(iC, iA, iF.x) : aPart < 5.5 ? iD : mix(iB, iC * 0.8, iF.y);');
      sh.fragmentShader = sh.fragmentShader.replace('#include <common>', '#include <common>\nvarying vec3 vPart;').replace('#include <color_fragment>', '#include <color_fragment>\ndiffuseColor.rgb *= vPart;');
    };
    const partAttr = new THREE.BufferAttribute(part, 1);
    this.walk = frames.map((arr) => {
      const g = new THREE.BufferGeometry(); g.setAttribute('position', new THREE.BufferAttribute(arr, 3)); g.setAttribute('aPart', partAttr); g.setIndex(index); g.computeVertexNormals();
      const at = {}; [['iA', 3], ['iB', 3], ['iC', 3], ['iD', 3], ['iF', 2]].forEach(([nm, sz]) => { at[nm] = new THREE.InstancedBufferAttribute(new Float32Array(np * sz), sz); at[nm].setUsage(THREE.DynamicDrawUsage); g.setAttribute(nm, at[nm]); });
      const mesh = new THREE.InstancedMesh(g, mat, np); mesh.frustumCulled = false; mesh.count = 0; mesh.instanceMatrix.setUsage(THREE.DynamicDrawUsage); this.group.add(mesh);
      return { mesh, at };
    });
    // у каждого человека свои цвета частей
    const c = new THREE.Color(), col = (hex) => { c.set(hex); return [c.r, c.g, c.b]; };
    this.people.forEach((p) => { p.cA = col(p.top); p.cB = col(p.dress ? p.top : p.legs); p.cC = col(p.skin); p.cD = col(p.scarfCol || p.hair); p.cF = [p.dress || !p.arms ? 0 : 1, p.dress ? 1 : 0]; p.h = (p.dress ? 1.6 : 1.72) * p.s; });
    // для стоящих — кадр, где ноги ближе всего друг к другу
    let best = 0, bd = 1e9; frames.forEach((arr, f) => { let mn = 9, mx = -9; for (let i = 0; i < n; i++) if (part[i] === 3) { mn = Math.min(mn, arr[i * 3]); mx = Math.max(mx, arr[i * 3]); } if (mx - mn < bd) { bd = mx - mn; best = f; } }); this.idleFrame = best;
    this.simple.forEach((m) => { m.visible = false; });
    this.update(0);
  }

  _set(mesh, i, x, y, z, rotY, sx = 1, sy = 1, sz = 1) {
    this._q.setFromAxisAngle(V3_UP, rotY); this._m.compose(this._p.set(x, y, z), this._q, this._s.set(sx, sy, sz)); mesh.setMatrixAt(i, this._m);
  }

  _placeParked() {
    const all = this.moving.length;
    this.parked.forEach((c, i) => {
      c.parts.forEach(([m, j]) => { this._set(m, j, c.x, c.y, c.z, c.rot); m.instanceMatrix.needsUpdate = true; });
      this._set(this.carBlobs, all + i, c.x, c.y + 0.03, c.z, c.rot, c.len + 1.0, 1, c.wid + 0.9);
    });
  }

  /** dayK: 1 днём … 0 ночью */
  setLight(dayK) {
    const nk = 1 - dayK; this.lightMat.color.setScalar(0.75 + nk * 3.2); this.beamMat.opacity = 0.55 * clamp(nk * 1.6 - 0.25, 0, 1); this.blobMat.opacity = 0.2 + 0.32 * dayK;
  }

  update(dt) {
    this.t += dt; const mv = this.moving;
    // машины: держим дистанцию, притормаживаем перед поворотом, на перекрёстке второстепенная улица уступает
    const box = 6.2, gY = this.o.groundY, A = this._at;
    const mainBusy = (ahead) => mv.some((c) => c.rt.main && (Math.abs(c.s - c.rt.sx) < box + 2.5 || (c.rt.sx - c.s > 0 && c.rt.sx - c.s < box + c.v * ahead)));
    const sideInBox = mv.some((c) => !c.rt.main && Math.abs(c.s - c.rt.sx) < box + 1);
    for (let i = 0; i < mv.length; i++) {
      const c = mv[i], rt = c.rt; let target = c.v0; const len = c.len;
      let gap = 1e9; for (let j = 0; j < mv.length; j++) { const d = mv[j]; if (d === c || d.rt !== rt) continue; let g = d.s - c.s; if (g < 0) g += rt.len; g -= (len + d.len) / 2; if (g < gap) gap = g; }
      if (gap < 22) target = Math.min(target, Math.max(0, (gap - 2.6) * 0.9));
      for (let j = 0; j < rt.turns.length; j++) { const t0 = rt.turns[j][0] - c.s; if (t0 < 26 && c.s < rt.turns[j][1]) target = Math.min(target, 4.6 + Math.max(0, t0) * 0.28); }
      const toLine = rt.sx - c.s - box - len / 2 - 1.2; // до стоп-линии
      if (toLine > -0.5 && toLine < 34 && (rt.main ? sideInBox : mainBusy(3.4))) target = Math.min(target, toLine < 0.4 ? 0 : Math.sqrt(2 * 2.6 * toLine));
      const dv = target - c.v; c.v += clamp(dv, -5.5 * dt, 2.2 * dt); if (c.v < 0.02 && target === 0) c.v = 0;
      c.s += c.v * dt; if (c.s > rt.len) { c.s -= rt.len; c.y = null; }
      rt.at(c.s, 1.95 + c.jit, A); const x = A.x, z = A.z, rot = A.rot, gy = gY(x, z);
      c.y = c.y == null ? gy : c.y + (gy - c.y) * Math.min(1, dt * 7); const y = c.y; // асфальт модели чуть выше снимка — въезжаем плавно
      for (let j = 0; j < c.parts.length; j++) this._set(c.parts[j][0], c.parts[j][1], x, y, z, rot);
      if (c.light) this._set(c.light[0], c.light[1], x, y, z, rot, c.light[2], c.light[3], c.light[4]);
      this._set(this.carBlobs, i, x, y + 0.03, z, rot, len + 1.0, 1, c.wid + 0.9);
      this._set(this.beams, i, x + A.fx * (len / 2 + 5), y + 0.05, z + A.fz * (len / 2 + 5), rot, 12, 1, 5.5);
    }
    for (let i = 0; i < this.carMeshes.length; i++) this.carMeshes[i].instanceMatrix.needsUpdate = true;
    this.carBlobs.instanceMatrix.needsUpdate = this.beams.instanceMatrix.needsUpdate = true;
    // люди
    const P = this.people, q = this._q, q2 = this._q2, m = this._m, p = this._p, s = this._s, e = this._e, walk = this.walk;
    if (walk) for (let f = 0; f < walk.length; f++) walk[f].mesh.count = 0;
    for (let i = 0; i < P.length; i++) {
      const h = P[i]; let x, y, z, rot, sw = 0;
      if (h.sp > 0) {
        const pa = this.paths[h.path]; h.t += h.dir * h.sp * dt; if (h.t > pa.len) { h.t = pa.len; h.dir = -1; } else if (h.t < 0) { h.t = 0; h.dir = 1; }
        const u = h.t / pa.len, dx = (pa.bx - pa.ax) / pa.len, dz = (pa.bz - pa.az) / pa.len;
        x = pa.ax + (pa.bx - pa.ax) * u - dz * h.lat; z = pa.az + (pa.bz - pa.az) * u + dx * h.lat; y = pa.ys[Math.min(pa.m, Math.round(u * pa.m))];
        rot = Math.atan2(-dz * h.dir, dx * h.dir); h.ph += h.sp * dt * 4.4; sw = Math.sin(h.ph) * 0.55;
      } else { x = h.x; y = h.y; z = h.z; rot = h.rot; sw = Math.sin(this.t * 0.7 + h.ph) * 0.04; }
      q.identity(); m.compose(p.set(x, y + 0.03, z), q, s.set(1.1, 1, 1.1)); this.pBlob.setMatrixAt(i, m);
      if (walk) { // модель: полный цикл шага — два шага, 4,4 рад фазы на шаг
        const fr = h.sp > 0 ? Math.floor(((h.ph / (2 * Math.PI) / 1.0) % 1) * walk.length) % walk.length : this.idleFrame, w = walk[fr], j = w.mesh.count++;
        q.setFromAxisAngle(V3_UP, rot); m.compose(p.set(x, y, z), q, s.set(h.h, h.h, h.h)); w.mesh.setMatrixAt(j, m);
        w.at.iA.setXYZ(j, h.cA[0], h.cA[1], h.cA[2]); w.at.iB.setXYZ(j, h.cB[0], h.cB[1], h.cB[2]); w.at.iC.setXYZ(j, h.cC[0], h.cC[1], h.cC[2]); w.at.iD.setXYZ(j, h.cD[0], h.cD[1], h.cD[2]); w.at.iF.setXY(j, h.cF[0], h.cF[1]);
        continue;
      }
      const k = h.s, cs = Math.cos(rot), sn = Math.sin(rot);
      const at = (lx, ly, lz) => p.set(x + (lx * cs + lz * sn) * k, y + ly * k, z + (-lx * sn + lz * cs) * k);
      q.setFromAxisAngle(V3_UP, rot);
      if (h.dress) { m.compose(at(0, 0.9, 0), q, s.set(1.2 * k, 1.13 * k, 1.12 * k)); } else m.compose(at(0, 1.16, 0), q, s.set(k, 0.6 * k, k));
      this.pTorso.setMatrixAt(i, m);
      m.compose(at(0, 1.6, 0), q, s.set(k, k, k)); this.pHead.setMatrixAt(i, m);
      for (let j = 0; j < 2; j++) {
        const sd = j ? 1 : -1; e.set(0, rot, sw * sd, 'YXZ'); q2.setFromEuler(e); m.compose(at(0, 0.86, 0.09 * sd), q2, s.set(k, k, k)); this.pLegs.setMatrixAt(i * 2 + j, m);
        e.set(0, rot, -sw * sd * 0.75, 'YXZ'); q2.setFromEuler(e); m.compose(at(0, 1.43, 0.255 * sd), q2, s.set(k, k, k)); this.pArms.setMatrixAt(i * 2 + j, m);
      }
    }
    this.pBlob.instanceMatrix.needsUpdate = true;
    if (walk) for (let f = 0; f < walk.length; f++) { const w = walk[f]; w.mesh.instanceMatrix.needsUpdate = true; w.at.iA.needsUpdate = w.at.iB.needsUpdate = w.at.iC.needsUpdate = w.at.iD.needsUpdate = w.at.iF.needsUpdate = true; }
    else this.pTorso.instanceMatrix.needsUpdate = this.pLegs.instanceMatrix.needsUpdate = this.pArms.instanceMatrix.needsUpdate = this.pHead.instanceMatrix.needsUpdate = true;
    return true;
  }
}
const V3_UP = new V3(0, 1, 0);
