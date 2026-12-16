// Коды помещений и список квартир для сервера продаж.
// Без runtime-импортов: скрипт scripts/make-units.ts запускается напрямую через Node.
import type { PlanKey } from './data';

/** Жилые этажи сверху вниз и план каждого (то же правило, что FLOORS на сайте). */
export const PLAN_FLOORS: readonly { key: string; plan: PlanKey }[] = [
  { key: 'M', plan: 'ph' },
  { key: '9', plan: 'f9' },
  ...['8', '7', '6', '5', '4', '3', '2'].map((key) => ({ key, plan: 'typ' as PlanKey })),
];

export interface UnitRow {
  code: string;
  floor: string;
  plan: PlanKey;
  zone: number;
  layout: string;
  area: number;
  rooms: number;
  side: string;
}

/** Код помещения: `{этаж}-{номер зоны на плане, с 01}`. */
export const unitCode = (floorKey: string, zoneIndex: number): string =>
  `${floorKey}-${String(zoneIndex + 1).padStart(2, '0')}`;

export function buildUnits(raw: {
  L: Record<string, { total: number; r: number; side: string }>;
  P: Record<PlanKey, { id: string }[]>;
}): UnitRow[] {
  const rows: UnitRow[] = [];
  for (const { key, plan } of PLAN_FLOORS) {
    raw.P[plan].forEach((z, zone) => {
      const l = raw.L[z.id];
      rows.push({ code: unitCode(key, zone), floor: key, plan, zone, layout: z.id, area: l.total, rooms: l.r, side: l.side });
    });
  }
  return rows;
}
