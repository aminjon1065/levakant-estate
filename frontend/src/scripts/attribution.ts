// Откуда пришёл покупатель: UTM и внешний referrer первого захода (30 дней) и id счётчиков.
// В браузере хранится только { utm, referrer, t } — ничего из того, что покупатель вводит в форму.

const KEY = 'lv:attr';
const TTL = 30 * 86_400_000;
export const UTM_KEYS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'] as const;

export interface Attribution {
  utm: Record<string, string>;
  referrer: string;
}

const EMPTY = (): Attribution => ({ utm: {}, referrer: '' });
const isObj = (v: unknown): v is Record<string, unknown> => typeof v === 'object' && v !== null && !Array.isArray(v);

/** Обрезка по символам, а не по парам UTF-16: разорванная пара ломает JSON на сервере (422 на всю заявку). */
export const cut = (v: string, n: number): string => Array.from(v).slice(0, n).join('');

/** Одиночная половина пары UTF-16 (\p{Cs} с флагом u видит только непарные; без lookbehind — его нет в Safari до 16.4). */
const broken = (v: string): boolean => /\p{Cs}/u.test(v);

/** Целая непустая строка или пусто: значения, обрезанные раньше посреди пары, отбрасываются при чтении. */
const clean = (v: unknown): string => (typeof v === 'string' && v && !broken(v) ? v : '');

/** Сохранённая запись, если она цела и ей меньше 30 дней. Запись, от которой после чистки ничего не осталось, — как её нет. */
function stored(now: number, store: Storage): Attribution | null {
  try {
    const raw = store.getItem(KEY);
    if (!raw) return null;
    const v: unknown = JSON.parse(raw);
    if (!isObj(v) || typeof v.t !== 'number' || now - v.t >= TTL || now < v.t) return null;
    if (!isObj(v.utm) || typeof v.referrer !== 'string') return null;
    const utm: Record<string, string> = {};
    for (const k of UTM_KEYS) {
      const value = clean(v.utm[k]);
      if (value) utm[k] = value;
    }
    const referrer = clean(v.referrer);
    return referrer || Object.keys(utm).length ? { utm, referrer } : null;
  } catch {
    return null;
  }
}

/** Referrer с другого сайта; переходы внутри сайта не считаются. */
function external(referrer: string, url: URL): string {
  try {
    const r = new URL(referrer);
    return /^https?:$/.test(r.protocol) && r.host !== url.host ? cut(referrer, 500) : '';
  } catch {
    return '';
  }
}

/**
 * Первый заход с меткой или с другого сайта запоминается на 30 дней и не перезаписывается.
 * Заход без UTM и без внешнего referrer ничего не пишет — следующий заход с рекламы ещё засчитается.
 */
export function captureAttribution(url: URL, referrer: string, now: number, store: Storage): void {
  if (stored(now, store)) return;
  const utm: Record<string, string> = {};
  for (const k of UTM_KEYS) {
    const v = url.searchParams.get(k)?.trim();
    if (v) utm[k] = cut(v, 100);
  }
  const ref = external(referrer, url);
  if (!ref && !Object.keys(utm).length) return;
  try {
    store.setItem(KEY, JSON.stringify({ utm, referrer: ref, t: now }));
  } catch {
    /* приватный режим или квота — заявка уйдёт без UTM */
  }
}

export function readAttribution(now: number, store: Storage): Attribution {
  return stored(now, store) ?? EMPTY();
}

/** Id посетителя Яндекс Метрики (`_ym_uid`) и GA4 (`_ga=GA1.1.X.Y` → `X.Y`). */
export function analyticsIds(cookie: string): { ym_uid?: string; ga_cid?: string } {
  const jar = new Map<string, string>();
  for (const part of cookie.split(';')) {
    const i = part.indexOf('=');
    if (i > 0) jar.set(part.slice(0, i).trim(), part.slice(i + 1).trim());
  }
  const out: { ym_uid?: string; ga_cid?: string } = {};
  const ym = jar.get('_ym_uid');
  if (ym && /^\d{1,40}$/.test(ym)) out.ym_uid = ym;
  const ga = jar.get('_ga')?.match(/^GA\d+\.\d+\.(\d{1,30}\.\d{1,29})$/);
  if (ga) out.ga_cid = ga[1];
  return out;
}
