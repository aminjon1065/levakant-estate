import { fallbackInventory, parseInventory } from '../../src/scripts/inventory';
import { countFree, installmentFor, clampDown, downSlider, lowestPrice, monthsGen, monthsLabel, pickTerm, unitView, zoneClass } from '../../src/scripts/etazh-view';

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

test('самая низкая цена среди помещений, независимо от статуса', () => {
  expect(lowestPrice(live, ['5-10', '5-11', '5-13'], '5', 80.29)).toBe(441595);
  expect(lowestPrice(live, ['5-12', '5-99'], '5', 80.29)).toBe(Math.round(80.29 * 6000));
  expect(lowestPrice(live, ['4-01'], '4', 80.29)).toBeNull();
  expect(lowestPrice(live, [], '5', 80.29)).toBeNull();
});

test('срок: выбор пользователя сохраняется, иначе самый длинный', () => {
  expect(pickTerm([24, 6, 12], 12, true)).toBe(12);
  expect(pickTerm([6, 12], 24, true)).toBe(12);
  expect(pickTerm([12, 24, 36], 24)).toBe(36);
  expect(pickTerm([12, 24, 36], 24, true)).toBe(24);
  expect(pickTerm([12, 24], 36, true)).toBe(24);
  expect(pickTerm([6, 12], null)).toBe(12);
  expect(pickTerm([], 24)).toBeNull();
});

test('месяцы в родительном падеже для «до N»', () => {
  expect(monthsGen(1)).toBe('1 месяца');
  expect(monthsGen(6)).toBe('6 месяцев');
  expect(monthsGen(11)).toBe('11 месяцев');
  expect(monthsGen(21)).toBe('21 месяца');
  expect(monthsGen(24)).toBe('24 месяцев');
});

test('ползунок взноса: 100% достижимо при любом минимуме', () => {
  expect(downSlider(30)).toEqual({ min: 30, step: 5 });
  expect(downSlider(33)).toEqual({ min: 33, step: 1 });
  expect(downSlider(100)).toEqual({ min: 100, step: 5 });
  expect(downSlider(1)).toEqual({ min: 1, step: 1 });
  expect(clampDown(30, 33)).toBe(33);
  expect(clampDown(150, 30)).toBe(100);
  expect(clampDown(50, 30)).toBe(50);
});
