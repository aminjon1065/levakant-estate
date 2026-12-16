// Делает из готовой сборки (dist) копию с относительными адресами — dist-preview.
// Такая копия открывается из любой папки и без сервера: её можно показать как превью.
// На боевой хостинг выкладывается обычный dist.
import { cp, readdir, readFile, rm, writeFile } from 'node:fs/promises';
import { join, relative, sep } from 'node:path';

const SRC = 'dist';
const OUT = 'dist-preview';
const SEARCH_NOTE = 'Превью сайта Retan Plaza, дом в Леваканте: главная, выбор квартиры на плане этажа, страницы квартир, семейный выбор';

await rm(OUT, { recursive: true, force: true });
await cp(SRC, OUT, { recursive: true });

async function walk(dir) {
  const out = [];
  for (const e of await readdir(dir, { withFileTypes: true })) {
    const p = join(dir, e.name);
    if (e.isDirectory()) out.push(...(await walk(p)));
    else out.push(p);
  }
  return out;
}

/** «/etazh/#f=5» → «../etazh/index.html#f=5»; «/img/a.webp» → «../img/a.webp». */
function rel(url, prefix) {
  const m = url.match(/^\/([^#?]*)([#?].*)?$/);
  if (!m) return url;
  let path = m[1];
  const tail = m[2] || '';
  const last = path.split('/').pop();
  const isPage = path === '' || path.endsWith('/') || !last.includes('.');
  if (isPage) path = path === '' ? 'index.html' : path.replace(/\/?$/, '/index.html');
  return prefix + path + tail;
}

const files = await walk(OUT);
let pages = 0;
const leftovers = [];

for (const file of files) {
  const depth = relative(OUT, file).split(sep).length - 1;
  const prefix = depth === 0 ? './' : '../'.repeat(depth);

  if (file.endsWith('.html')) {
    let s = await readFile(file, 'utf8');
    s = s.replace(/\b(href|src|poster)=(["'])(\/(?!\/)[^"']*)\2/g, (_, attr, q, url) => `${attr}=${q}${rel(url, prefix)}${q}`);
    s = s.replace(/url\((["']?)(\/(?!\/)[^"')]*)\1\)/g, (_, q, url) => `url(${q}${rel(url, prefix)}${q})`);
    s = s.replace('data-base="/"', `data-base="${prefix}"`).replace('data-index=""', 'data-index="index.html"');
    if (depth === 0 && file.endsWith('index.html') && !s.includes('claude:search')) {
      s = s.replace('</title>', `</title><meta name="claude:search" content="${SEARCH_NOTE}">`);
    }
    await writeFile(file, s);
    pages++;
    const bad = s.match(/(?:href|src)=["']\/(?!\/)[^"']*/g);
    if (bad) leftovers.push(`${file}: ${bad.slice(0, 3).join(', ')}`);
  } else if (file.endsWith('.css')) {
    let s = await readFile(file, 'utf8');
    s = s.replace(/url\((["']?)(\/(?!\/)[^"')]*)\1\)/g, (_, q, url) => `url(${q}${rel(url, prefix)}${q})`);
    await writeFile(file, s);
  } else if (file.endsWith('.js')) {
    const s = await readFile(file, 'utf8');
    if (/["'`]\/(assets|img)\//.test(s)) leftovers.push(`${file}: абсолютный адрес в скрипте`);
  }
}

console.log(`dist-preview: ${pages} страниц, ${files.length} файлов`);
if (leftovers.length) {
  console.error('Остались абсолютные адреса:\n' + leftovers.join('\n'));
  process.exit(1);
}
