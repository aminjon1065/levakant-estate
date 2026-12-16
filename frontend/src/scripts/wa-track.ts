// Код клика: при переходе в WhatsApp к тексту сообщения дописывается «Код: XXXX», а на сервер
// уходит запись о клике (код, страница, квартира, UTM). Менеджер по коду из чата видит источник.
// Текст сообщения на сервер не отправляется. Клик никогда не блокируется.

import { UTM_KEYS, readAttribution } from './attribution';

/** Без похожих знаков (0/O, 1/I/L, 5/S, 2/Z, 8/B) — код диктуют и переписывают вручную. */
export const WA_ALPHABET = 'ACDEFGHJKMNPQRTUVWXY34679';

export function makeCode(rand: () => number = Math.random): string {
  let code = '';
  for (let i = 0; i < 4; i++) code += WA_ALPHABET[Math.min(Math.floor(rand() * WA_ALPHABET.length), WA_ALPHABET.length - 1)];
  return code;
}

/** Дописывает «Код: X» к параметру text (без text — создаёт его). */
export function withCode(href: string, code: string): string {
  const hashAt = href.indexOf('#');
  const hash = hashAt >= 0 ? href.slice(hashAt) : '';
  const rest = hashAt >= 0 ? href.slice(0, hashAt) : href;
  const qAt = rest.indexOf('?');
  const base = qAt >= 0 ? rest.slice(0, qAt) : rest;
  const params = new URLSearchParams(qAt >= 0 ? rest.slice(qAt + 1) : '');
  const text = params.get('text');
  params.set('text', (text ? text + '\n' : '') + 'Код: ' + code);
  const query = Array.from(params, ([k, v]) => `${encodeURIComponent(k)}=${encodeURIComponent(v)}`).join('&');
  return `${base}?${query}${hash}`;
}

/** Обрезка по символам, а не по парам UTF-16: разорванная пара ломает JSON на сервере. */
const cut = (v: string, n: number) => Array.from(v).slice(0, n).join('');

export function clickPayload(code: string, link: Element, page: string, utm: Record<string, string>): Record<string, string> {
  const out: Record<string, string> = { code, page: cut(page, 255) };
  const unit = link.closest('[data-unit]')?.getAttribute('data-unit');
  const layout = link.closest('[data-layout]')?.getAttribute('data-layout');
  if (unit) out.unit_code = cut(unit, 10);
  if (layout) out.layout = cut(layout, 20);
  for (const k of UTM_KEYS) if (typeof utm[k] === 'string' && utm[k]) out[k] = cut(utm[k], 100);
  return out;
}

function currentUtm(): Record<string, string> {
  try {
    return readAttribution(Date.now(), localStorage).utm;
  } catch {
    return {};
  }
}

/** Ссылка на номер отдела продаж: https://wa.me/{номер} и дальше «?», «#» или конец адреса. */
export function isSalesWaLink(a: HTMLAnchorElement): boolean {
  const wa = document.documentElement.dataset.wa;
  if (!wa) return false;
  const sales = `https://wa.me/${wa}`;
  const href = a.getAttribute('href') ?? '';
  if (!href.startsWith(sales)) return false;
  return href.length === sales.length || /[?#]/.test(href[sales.length]);
}

function onClick(api: string, e: Event): void {
  const target = e.target;
  if (!(target instanceof Element)) return;
  const a = target.closest('a[href]');
  if (!a) return;
  // Только ссылки на номер отдела продаж; «Отправить семье» (wa.me/?text=…) не трогаем
  if (!isSalesWaLink(a as HTMLAnchorElement)) return;
  const href = a.getAttribute('href') ?? '';

  // Страница могла переписать ссылку после прошлого клика — тогда текущий адрес и есть основа
  const base = a.hasAttribute('data-wa-coded') && href === a.getAttribute('data-wa-coded') ? (a.getAttribute('data-wa-base') ?? href) : href;
  const code = makeCode();
  const coded = withCode(base, code);
  a.setAttribute('data-wa-base', base);
  a.setAttribute('data-wa-coded', coded);
  a.setAttribute('href', coded);

  const json = JSON.stringify(clickPayload(code, a, location.pathname, currentUtm()));
  if (typeof navigator.sendBeacon === 'function') navigator.sendBeacon(api + '/api/v1/wa-clicks', new Blob([json], { type: 'text/plain;charset=UTF-8' }));
}

let trackingApi: string | null = null;

/** Для переходов в WhatsApp, которые страница делает сама (без ссылки в разметке): если учёт включён,
 *  добавляет к адресу свежий код и отправляет запись о клике. Никогда не бросает; без учёта возвращает адрес как есть. */
export function codeSalesHref(href: string, source: Element): string {
  try {
    if (trackingApi === null) return href;
    const code = makeCode();
    const coded = withCode(href, code);
    const json = JSON.stringify(clickPayload(code, source, location.pathname, currentUtm()));
    if (typeof navigator.sendBeacon === 'function') navigator.sendBeacon(trackingApi + '/api/v1/wa-clicks', new Blob([json], { type: 'text/plain;charset=UTF-8' }));
    return coded;
  } catch {
    return href;
  }
}

/** Фаза захвата: адрес меняется до того, как браузер откроет ссылку (в том числе при Ctrl/⌘-клике). */
export function installWaTracking(api: string): void {
  trackingApi = api;
  document.addEventListener(
    'click',
    (e) => {
      try {
        onClick(api, e);
      } catch {
        /* учёт не должен мешать переходу в WhatsApp */
      }
    },
    true,
  );
}
