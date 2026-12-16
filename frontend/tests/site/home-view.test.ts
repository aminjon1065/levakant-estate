import { fallbackInventory, parseInventory } from '../../src/scripts/inventory';
import { floorTag, installmentTexts, freeFromByRooms, familyLine } from '../../src/scripts/home-view';

const fmt = (n: number) => String(n);
const inst = { downMin: 30, months: [6, 12, 18, 24], fullPayDiscount: 5 };

test('подпись этажа на фасаде: живые данные, нет свободных, без сервера', () => {
  const was = '5 этаж · 14 квартир · от 193 160 сомони';
  expect(floorTag('5 этаж', 14, { free: 12, minFreePrice: 193160 }, true, was, fmt)).toBe('5 этаж · свободно 12 из 14 · от 193160 сомони');
  expect(floorTag('5 этаж', 14, { free: 0, minFreePrice: null }, true, was, fmt)).toBe('5 этаж · свободных нет');
  expect(floorTag('5 этаж', 14, { free: 3, minFreePrice: null }, true, was, fmt)).toBe('5 этаж · свободно 3 из 14');
  expect(floorTag('5 этаж', 14, { free: null, minFreePrice: 1 }, false, was, fmt)).toBe(was);
});

test('тексты рассрочки из данных сервера', () => {
  const t = installmentTexts(inst)!;
  expect(t.hero).toBe('Рассрочка без переплаты до 24 месяцев, первый взнос от 30%.');
  expect(t.heroMonths).toBe('рассрочка до 24 мес.');
  expect(t.pay).toBe('Без переплаты и без банка: первый взнос от 30%, остаток — равными платежами до 24 месяцев.');
  expect(t.discount).toBe('−5%');
  expect(t.discountText).toBe('Скидка 5% от цены квартиры. Цена фиксируется в договоре.');
  expect(installmentTexts({ ...inst, months: [1, 11, 21] })!.hero).toContain('до 21 месяца');
  expect(installmentTexts({ ...inst, months: [] })).toBeNull();
});

const live = parseInventory({
  installment: { down_min: 30, months: [6, 12, 18, 24], full_pay_discount: 5 },
  rates: { apartment: { '5': 5500 } },
  units: [
    { code: '5-01', status: 'free', price: 300000 },
    { code: '5-02', status: 'sold', price: 100000 },
    { code: '5-03', status: 'free', price: 250000 },
  ],
})!;

test('«от» по числу комнат: только свободные, нет свободных — null', () => {
  const rooms = (code: string) => (code === '5-01' ? 1 : code === '5-02' ? 1 : code === '5-03' ? 2 : 4);
  expect(freeFromByRooms(live, 1, rooms)).toBe(300000);
  expect(freeFromByRooms(live, 2, rooms)).toBe(250000);
  expect(freeFromByRooms(live, 4, rooms)).toBeNull();
});

test('строка наличия в семейном выборе', () => {
  expect(familyLine(2)).toBe('Свободно 2');
  expect(familyLine(0)).toBe('На этаже нет свободных');
});

import { minFreeAll, familyItem } from '../../src/scripts/home-view';

test('минимум по всем свободным квартирам', () => {
  const isApt = (code: string) => code.startsWith('5-');
  expect(minFreeAll(live, isApt)).toBe(250000);
  expect(minFreeAll(fallbackInventory(), isApt)).toBeNull();
  const none = parseInventory({ installment: { down_min: 30, months: [6], full_pay_discount: 5 }, rates: { apartment: {} }, units: [{ code: '5-01', status: 'sold', price: 1 }] })!;
  expect(minFreeAll(none, isApt)).toBeNull();
});

test('минимум «от» игнорирует свободные коммерческие лоты дешевле любой квартиры', () => {
  const rooms: Record<string, number> = { '5-01': 1, '5-03': 2 };
  const inv = parseInventory({
    installment: { down_min: 30, months: [6], full_pay_discount: 5 },
    rates: { apartment: {} },
    units: [
      { code: '1-01', status: 'free', price: 10000 },
      { code: '5-01', status: 'free', price: 300000 },
      { code: '5-03', status: 'free', price: 250000 },
    ],
  })!;
  expect(minFreeAll(inv, (code) => rooms[code] !== undefined)).toBe(250000);
});

test('решение по карточке семейного выбора', () => {
  expect(familyItem(false, { free: null, minFreePrice: null }, 1)).toEqual({ price: null, muted: false, line: null });
  expect(familyItem(true, { free: 2, minFreePrice: 300 }, 100)).toEqual({ price: 300, muted: false, line: 'Свободно 2' });
  expect(familyItem(true, { free: 0, minFreePrice: null }, 100)).toEqual({ price: 100, muted: true, line: 'На этаже нет свободных' });
  expect(familyItem(true, { free: 0, minFreePrice: null }, null)).toEqual({ price: null, muted: true, line: 'На этаже нет свободных' });
  expect(familyItem(true, { free: 3, minFreePrice: null }, 100)).toEqual({ price: null, muted: false, line: 'Свободно 3' });
});
