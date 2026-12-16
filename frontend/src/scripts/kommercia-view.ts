// Чистые помощники страницы коммерческих помещений: какие лоты показать и как их подписать.
import { fmt } from '../lib/format';
import type { CommercialLot, Inventory } from './inventory';

export interface LotRow {
  code: string;
  /** «№ 1-02 · 1 этаж» */
  title: string;
  /** «120,5 м²» */
  area: string;
  /** «продажа», «аренда», «продажа или аренда»; пусто — вид сделки не указан */
  deal: string;
  /** «441 595 сомони» или ON_REQUEST */
  price: string;
}

export const ON_REQUEST = 'по запросу';

/** Коммерческие этажи сверху вниз: 1 этаж, затем нижний уровень (−1). */
const FLOOR_ORDER = ['1', 'B'];
const FLOOR_TITLES: Record<string, string> = { '1': '1 этаж', B: 'нижний уровень' };

const DEALS: Record<NonNullable<CommercialLot['dealType']>, string> = {
  sale: 'продажа',
  lease: 'аренда',
  sale_or_lease: 'продажа или аренда',
};

/** «1-02» раньше «1-10». */
const byNumber = new Intl.Collator('ru', { numeric: true });

const floorRank = (floor: string) => {
  const i = FLOOR_ORDER.indexOf(floor);
  return i < 0 ? FLOOR_ORDER.length : i;
};

/** 80 → «80 м²», 120.5 → «120,5 м²»: не больше двух знаков после запятой, без лишних нулей. */
const lotArea = (a: number) => `${a.toLocaleString('ru-RU', { maximumFractionDigits: 2 })} м²`;

/** Свободные лоты для списка на странице: 1 этаж, потом нижний уровень, внутри — по номеру. */
export function lotRows(inv: Inventory): LotRow[] {
  return inv.lots
    .filter((l) => l.status === 'free')
    .sort((a, b) => floorRank(a.floor) - floorRank(b.floor) || byNumber.compare(a.number, b.number))
    .map((l) => ({
      code: l.code,
      title: `№ ${l.number} · ${FLOOR_TITLES[l.floor] ?? `${l.floor} этаж`}`,
      area: lotArea(l.area),
      deal: l.dealType ? DEALS[l.dealType] : '',
      price: l.price === null ? ON_REQUEST : `${fmt(l.price)} сомони`,
    }));
}
