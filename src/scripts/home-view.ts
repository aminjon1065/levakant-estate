// Чистые помощники главной и «Семейного выбора»: подписи этажей, «от» по комнатам, тексты рассрочки.
import { monthsGen } from './etazh-view';
import type { Inventory } from './inventory';

/**
 * Подпись этажа на фасаде. Живые данные: «5 этаж · свободно 12 из 14 · от 193 160 сомони»;
 * свободных нет: «5 этаж · свободных нет»; без данных сервера — подпись из сборки как есть.
 */
export function floorTag(
  name: string,
  count: number,
  stats: { free: number | null; minFreePrice: number | null },
  live: boolean,
  fallback: string,
  fmt: (n: number) => string,
): string {
  if (!live || stats.free === null) return fallback;
  if (stats.free === 0) return `${name} · свободных нет`;
  const from = stats.minFreePrice === null ? '' : ` · от ${fmt(stats.minFreePrice)} сомони`;
  return `${name} · свободно ${stats.free} из ${count}${from}`;
}

/** Минимальная цена свободной квартиры с этим числом комнат по всем этажам; null — свободных нет. */
export function freeFromByRooms(inv: Inventory, rooms: number, roomsOf: (code: string) => number | undefined): number | null {
  let min: number | null = null;
  for (const [code, u] of Object.entries(inv.units)) {
    if (u.status !== 'free' || u.price === null || roomsOf(code) !== rooms) continue;
    if (min === null || u.price < min) min = u.price;
  }
  return min;
}

/** Тексты рассрочки главной из настроек сервера; null — сроков нет, остаются тексты сборки. */
export function installmentTexts(inst: Inventory['installment']) {
  if (!inst.months.length) return null;
  const max = Math.max(...inst.months);
  return {
    hero: `Рассрочка без переплаты до ${monthsGen(max)}, первый взнос от ${inst.downMin}%.`,
    heroMonths: `рассрочка до ${max} мес.`,
    pay: `Без переплаты и без банка: первый взнос от ${inst.downMin}%, остаток — равными платежами до ${monthsGen(max)}.`,
    discount: `−${inst.fullPayDiscount}%`,
    discountText: `Скидка ${inst.fullPayDiscount}% от цены квартиры. Цена фиксируется в договоре.`,
  };
}

/** Строка наличия в «Семейном выборе». */
export const familyLine = (free: number): string => (free > 0 ? `Свободно ${free}` : 'На этаже нет свободных');

/**
 * Минимальная цена среди всех свободных квартир (все этажи); null — нет данных сервера или свободных нет.
 * Коммерческие лоты не учитываются: isApartment — коды квартир из данных сайта.
 */
export function minFreeAll(inv: Inventory, isApartment: (code: string) => boolean): number | null {
  if (!inv.live) return null;
  const prices = Object.entries(inv.units)
    .filter(([code, u]) => isApartment(code) && u.status === 'free' && u.price !== null)
    .map(([, u]) => u.price as number);
  return prices.length ? Math.min(...prices) : null;
}

/**
 * Что показать в карточке «Семейного выбора». price === null — оставить цену из сборки.
 * Свободных нет — самая низкая цена остаётся, приглушённой.
 */
export function familyItem(
  live: boolean,
  here: { free: number | null; minFreePrice: number | null },
  lowest: number | null,
): { price: number | null; muted: boolean; line: string | null } {
  if (!live || here.free === null) return { price: null, muted: false, line: null };
  const line = familyLine(here.free);
  return here.free > 0 ? { price: here.minFreePrice, muted: false, line } : { price: lowest, muted: true, line };
}
