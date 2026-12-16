// Единый источник данных о доме: планировки и зоны квартир на планах.
// Файл levakant-data.json выгружен из проекта (модель Archicad + эскизный проект).
import raw from '../data/levakant-data.json';
import { PRICE_PER_M2, INSTALLMENT } from './site';

export type PlanKey = 'typ' | 'f9' | 'ph';

export interface Layout {
  id: string;
  r: number; // комнат
  title: string; // «2-комнатная»
  short: string;
  total: number; // общая площадь, м²
  as: string; // площадь строкой, «80,29»
  fl: string; // «Этажи 2–9»
  flShort: string;
  fk: PlanKey[]; // на каких планах встречается
  per: string; // «2 квартиры» на этаже
  side: string;
  ph: boolean;
  ar: number; // ширина / высота картинки плана
  labels: { n: string; a: string; x: number; y: number }[];
  list: { n: string; a: string }[];
  wm: number; // ширина плана в метрах
  note: string | null;
}

export interface Zone {
  id: string;
  x: number;
  y: number;
  w: number;
  h: number;
  poly: string;
  cx: number;
  cy: number;
}

const d = raw as any;

export const layouts: Layout[] = (d.order as string[]).map((id) => d.L[id] as Layout);
export const layoutById = (id: string) => d.L[id] as Layout;
export const zones = d.P as Record<PlanKey, Zone[]>;

export const PLANS: Record<PlanKey, { pxm: number; label: string; meta: string; img: string; alt: string; firstFloor: string }> = {
  typ: { pxm: PRICE_PER_M2.typ, label: 'Этажи 2–8', meta: 'типовой план этажей 2–8', img: '/img/plans/floor-typ.webp', alt: 'План типового этажа', firstFloor: '5' },
  f9: { pxm: PRICE_PER_M2.f9, label: '9 этаж', meta: 'план 9 этажа', img: '/img/plans/floor-f9.webp', alt: 'План 9 этажа', firstFloor: '9' },
  ph: { pxm: PRICE_PER_M2.ph, label: 'Мансарда', meta: 'план мансардного уровня', img: '/img/plans/floor-ph.webp', alt: 'План мансардного уровня', firstFloor: 'M' },
};

/** Жилые этажи сверху вниз. mark — отметка пола из модели, railH — высота строки лифта в px (пропорциональна высоте этажа). */
export const FLOORS: { key: string; n: string; title: string; plan: PlanKey; mark: string; railH: number }[] = [
  { key: 'M', n: 'М', title: 'Мансардный уровень', plan: 'ph', mark: '+29,40', railH: 44 },
  { key: '9', n: '9', title: '9 этаж', plan: 'f9', mark: '+26,25', railH: 44 },
  { key: '8', n: '8', title: '8 этаж', plan: 'typ', mark: '+23,10', railH: 44 },
  { key: '7', n: '7', title: '7 этаж', plan: 'typ', mark: '+19,95', railH: 44 },
  { key: '6', n: '6', title: '6 этаж', plan: 'typ', mark: '+16,80', railH: 44 },
  { key: '5', n: '5', title: '5 этаж', plan: 'typ', mark: '+13,65', railH: 44 },
  { key: '4', n: '4', title: '4 этаж', plan: 'typ', mark: '+10,50', railH: 44 },
  { key: '3', n: '3', title: '3 этаж', plan: 'typ', mark: '+7,35', railH: 44 },
  { key: '2', n: '2', title: '2 этаж', plan: 'typ', mark: '+4,30', railH: 43 },
];

export const COMMERCE_FLOORS = [
  { n: '1', mark: '0,00', railH: 60 },
  { n: '−1', mark: '−4,20', railH: 59 },
];

/** Полосы этажей на рендере главного фасада, в % от высоты кадра (измерены по рядам окон). */
export const HERO_BANDS: { key: string; n: string; top: number; h: number; aria: string }[] = [
  { key: 'M', n: 'М', top: 9.8, h: 8.25, aria: 'Мансардный уровень' },
  { key: '9', n: '9', top: 18.05, h: 8.3, aria: '9 этаж' },
  { key: '8', n: '8', top: 26.35, h: 8.25, aria: '8 этаж' },
  { key: '7', n: '7', top: 34.6, h: 8.25, aria: '7 этаж' },
  { key: '6', n: '6', top: 42.85, h: 8.3, aria: '6 этаж' },
  { key: '5', n: '5', top: 51.15, h: 8.3, aria: '5 этаж' },
  { key: '4', n: '4', top: 59.45, h: 8.25, aria: '4 этаж' },
  { key: '3', n: '3', top: 67.7, h: 7.9, aria: '3 этаж' },
  { key: '2', n: '2', top: 75.6, h: 6.6, aria: '2 этаж' },
];

export const price = (total: number, plan: PlanKey) => Math.round(total * PLANS[plan].pxm);
export const monthly = (p: number) => Math.round((p * (100 - INSTALLMENT.downMin)) / 100 / Math.max(...INSTALLMENT.months));
export const minPrice = (l: Layout) => Math.min(...l.fk.map((k) => price(l.total, k)));

/** Самая низкая цена среди квартир на плане. */
export const planFrom = (plan: PlanKey) => Math.min(...zones[plan].map((z) => price(layoutById(z.id).total, plan)));

// ——— Страница квартиры ———

/** На каких этажах встречается планировка. */
export const floorsOf = (l: Layout) => FLOORS.filter((f) => l.fk.includes(f.plan));

/** Короткое описание расположения — для страницы квартиры. */
export function sideText(l: Layout) {
  let caption = 'Окна в торце дома';
  let lead = 'Квартира в торце дома.';
  if (l.side.startsWith('Сторона улицы')) {
    caption = '↓ Окна на улицу Н. Абдуллоева';
    lead = 'Окна выходят на улицу Н. Абдуллоева.';
  } else if (l.side.startsWith('Дворовая')) {
    caption = '↑ Окна во двор';
    lead = 'Окна выходят во двор.';
  }
  if (l.side.includes('угловая')) lead += ' Квартира угловая — окна на две стороны.';
  lead += l.per.startsWith('1 ') ? ' На этаже одна такая квартира.' : ' На этаже две такие квартиры.';
  return { caption, lead };
}
