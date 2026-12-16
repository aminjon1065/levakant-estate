import { fallbackInventory, parseInventory } from '../../src/scripts/inventory';
import { countFree, installmentFor, monthsLabel, unitView, zoneClass } from '../../src/scripts/etazh-view';

const live = parseInventory({
  installment: { down_min: 30, months: [6, 12, 18, 24], full_pay_discount: 5 },
  rates: { apartment: { '5': 6000, '4': null } },
  units: [
    { code: '5-10', status: 'sold', price: 441595 },
    { code: '5-11', status: 'free', price: 500000 },
    { code: '5-12', status: 'reserved', price: null },
    { code: '5-13', status: 'free', price: 441595 },
  ],
})!;

test('класс зоны только для не свободных статусов', () => {
  expect(zoneClass('reserved')).toBe('is-reserved');
  expect(zoneClass('sold')).toBe('is-sold');
  expect(zoneClass('unavailable')).toBe('is-unavailable');
  expect(zoneClass('free')).toBe('');
  expect(zoneClass('unknown')).toBe('');
});

test('месяцы со склонением', () => {
  expect(monthsLabel(1)).toBe('1 месяц');
  expect(monthsLabel(2)).toBe('2 месяца');
  expect(monthsLabel(5)).toBe('5 месяцев');
  expect(monthsLabel(11)).toBe('11 месяцев');
  expect(monthsLabel(12)).toBe('12 месяцев');
  expect(monthsLabel(21)).toBe('21 месяц');
  expect(monthsLabel(24)).toBe('24 месяца');
  expect(monthsLabel(36)).toBe('36 месяцев');
});

test('взнос и платёж считаются как на сайте', () => {
  expect(installmentFor(441595, { downMin: 30, months: [6, 12, 18, 24], fullPayDiscount: 5 })).toEqual({ first: 132478.5, monthly: 12880, months: 24, down: 30 });
  expect(installmentFor(null, fallbackInventory().installment)).toBeNull();
});

test('данные помещения: сервер, иначе сборка по ставке этажа', () => {
  expect(unitView(live, '5-10', '5', 80.29)).toEqual({ status: 'sold', price: 441595 });
  expect(unitView(live, '5-99', '5', 80.29)).toEqual({ status: 'unknown', price: Math.round(80.29 * 6000) });
  expect(unitView(live, '4-01', '4', 80.29)).toEqual({ status: 'unknown', price: null });
  expect(unitView(fallbackInventory(), '5-10', '5', 80.29)).toEqual({ status: 'unknown', price: 441595 });
});

test('свободных по списку кодов', () => {
  expect(countFree(live, ['5-10', '5-11', '5-12', '5-13', '5-99'])).toBe(2);
  expect(countFree(live, [])).toBe(0);
});
