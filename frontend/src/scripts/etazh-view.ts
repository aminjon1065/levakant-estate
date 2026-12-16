// Чистые помощники страницы плана этажа: статусы, рассрочка, склонение.
import { unit, type Inventory, type PublicStatus, type UnitInfo } from './inventory';

/** Класс зоны на плане. Свободная и неизвестная выглядят как раньше — без класса. */
export function zoneClass(status: PublicStatus): string {
  return status === 'reserved' || status === 'sold' || status === 'unavailable' ? `is-${status}` : '';
}

/** «1 месяц», «2 месяца», «5 месяцев». */
export function monthsLabel(n: number): string {
  const m100 = n % 100;
  const m10 = n % 10;
  const word = m100 >= 11 && m100 <= 14 ? 'месяцев' : m10 === 1 ? 'месяц' : m10 >= 2 && m10 <= 4 ? 'месяца' : 'месяцев';
  return `${n} ${word}`;
}

/** «до 1 месяца», «до 6 месяцев»: число с формой родительного падежа (без «до»). */
export function monthsGen(n: number): string {
  return `${n} ${n % 10 === 1 && n % 100 !== 11 ? 'месяца' : 'месяцев'}`;
}

/** Первый взнос и ежемесячный платёж — та же формула, что в lib/data. */
export function installmentFor(price: number | null, inst: Inventory['installment']) {
  if (price === null) return null;
  const months = Math.max(...inst.months);
  return {
    first: (price * inst.downMin) / 100,
    monthly: Math.round((price * (100 - inst.downMin)) / 100 / months),
    months,
    down: inst.downMin,
  };
}

/** Статус и цена помещения: данные сервера, иначе цена по ставке этажа из сборки. */
export function unitView(inv: Inventory, code: string, floorKey: string, total: number): UnitInfo {
  const rate = inv.rates[floorKey];
  if (rate == null) return inv.units[code] ?? { status: 'unknown', price: null };
  return unit(inv, code, Math.round(total * rate));
}

export function countFree(inv: Inventory, codes: string[]): number {
  return codes.filter((c) => inv.units[c]?.status === 'free').length;
}

/** Самая низкая цена среди помещений списка, без учёта статуса; null — цены нет ни у одного. */
export function lowestPrice(inv: Inventory, codes: string[], floorKey: string, total: number): number | null {
  const prices = codes.map((c) => unitView(inv, c, floorKey, total).price).filter((p): p is number => p !== null);
  return prices.length ? Math.min(...prices) : null;
}

/** Срок рассрочки: выбор пользователя, если он был и срок ещё предлагается, иначе самый длинный. */
export function pickTerm(months: number[], current: number | null, touched = false): number | null {
  if (!months.length) return null;
  return touched && current !== null && months.includes(current) ? current : Math.max(...months);
}

/** Настройка ползунка первого взноса: шаг 5, но 100% достижимо всегда. */
export function downSlider(downMin: number): { min: number; step: number } {
  const min = Math.min(Math.max(Math.round(downMin), 0), 100);
  return { min, step: (100 - min) % 5 === 0 ? 5 : 1 };
}

/** Значение взноса в границах ползунка. */
export function clampDown(value: number, downMin: number): number {
  return Math.min(100, Math.max(value, downSlider(downMin).min));
}
