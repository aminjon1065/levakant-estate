import raw from '../../src/data/levakant-data.json';
import { FLOORS } from '../../src/lib/data';
import { PLAN_FLOORS, unitCode, buildUnits } from '../../src/lib/units';

const units = buildUnits(raw as any);
const by = (code: string) => units.find((u) => u.code === code)!;

test('codes', () => {
  expect(unitCode('5', 9)).toBe('5-10');
  expect(unitCode('M', 0)).toBe('M-01');
});
test('120 apartments, 14 per floor 2–9, 8 in the mansard', () => {
  expect(units).toHaveLength(120);
  for (const k of ['2', '3', '4', '5', '6', '7', '8', '9']) expect(units.filter((u) => u.floor === k)).toHaveLength(14);
  expect(units.filter((u) => u.floor === 'M')).toHaveLength(8);
  expect(new Set(units.map((u) => u.code)).size).toBe(120);
  units.forEach((u) => expect(u.code).toMatch(/^(M|[2-9])-\d{2}$/));
});
test('known units', () => {
  expect(by('5-10')).toMatchObject({ layout: 'b8029', area: 80.29, rooms: 2, plan: 'typ', zone: 9 });
  expect(by('M-05')).toMatchObject({ layout: 'd13356', area: 133.56, rooms: 4, plan: 'ph' });
});
test('same floor→plan rule as the site', () => {
  expect(PLAN_FLOORS).toEqual(FLOORS.map((f) => ({ key: f.key, plan: f.plan })));
});
