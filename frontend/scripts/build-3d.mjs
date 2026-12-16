// Собирает 3D-движок (three.js + наш код) в один файл public/3d/lv3d.js.
// Файл большой, поэтому страницы подключают его только когда посетитель открывает 3D.
import { build } from 'esbuild';

const out = await build({
  entryPoints: ['src/three/engine.src.js'],
  outfile: 'public/3d/lv3d.js',
  bundle: true,
  minify: true,
  format: 'iife',
  globalName: 'LV3D',
  target: 'es2020',
  legalComments: 'none',
  metafile: true,
});
const size = Object.values(out.metafile.outputs)[0].bytes;
console.log(`public/3d/lv3d.js: ${(size / 1024).toFixed(0)} КБ`);
