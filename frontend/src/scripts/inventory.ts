// Живое наличие и цены с сервера продаж. Любая ошибка → запасные данные из сборки.
import { zones, layoutById } from '../lib/data';
import { PLAN_FLOORS, unitCode } from '../lib/units';
import { PRICE_PER_M2, INSTALLMENT, BOOKING_DAYS } from '../lib/site';

export type PublicStatus = 'free' | 'reserved' | 'sold' | 'unavailable' | 'unknown';

export interface UnitInfo {
  status: PublicStatus;
  price: number | null;
}

export interface CommercialLot {
  code: string;
  floor: string;
  number: string;
  area: number;
  dealType: 'sale' | 'lease' | 'sale_or_lease' | null;
  price: number | null;
  status: PublicStatus;
}

export interface Inventory {
  live: boolean;
  /** срок брони, дней */
  bookingDays: number;
  /** коммерческие помещения */
  lots: CommercialLot[];
  units: Record<string, UnitInfo>;
  /** ключ этажа → ставка квартир, сомони за м² */
  rates: Record<string, number | null>;
  installment: { downMin: number; months: number[]; fullPayDiscount: number };
}

/** «1 день», «3 дня», «7 дней». */
export function daysText(n: number): string {
  const m100 = n % 100;
  const m10 = n % 10;
  const word = m100 >= 11 && m100 <= 14 ? 'дней' : m10 === 1 ? 'день' : m10 >= 2 && m10 <= 4 ? 'дня' : 'дней';
  return `${n} ${word}`;
}

export const INVENTORY_NOTE = 'Наличие уточняйте в отделе продаж';

const DEAL_TYPES = ['sale', 'lease', 'sale_or_lease'] as const;
const STATUSES: readonly PublicStatus[] = ['free', 'reserved', 'sold', 'unavailable'];
const LABELS: Record<PublicStatus, string> = {
  free: 'Свободна',
  reserved: 'Забронирована',
  sold: 'Продана',
  unavailable: 'Не в продаже',
  unknown: '',
};
export const statusLabel = (s: PublicStatus): string => LABELS[s] ?? '';

const isObj = (v: unknown): v is Record<string, unknown> => typeof v === 'object' && v !== null && !Array.isArray(v);
const num = (v: unknown): number | null => (typeof v === 'number' && Number.isFinite(v) ? v : null);

export function parseInventory(json: unknown): Inventory | null {
  if (!isObj(json)) return null;
  const { units, rates, installment } = json;
  if (!Array.isArray(units) || !isObj(rates) || !isObj(rates.apartment) || !isObj(installment)) return null;
  const downMin = num(installment.down_min);
  const discount = num(installment.full_pay_discount);
  const months = installment.months;
  if (downMin === null || discount === null || !Array.isArray(months) || !months.every((m) => num(m) !== null)) return null;

  const parsedUnits: Record<string, UnitInfo> = {};
  const lots: CommercialLot[] = [];
  for (const u of units) {
    if (!isObj(u) || typeof u.code !== 'string') continue;
    const status = STATUSES.includes(u.status as PublicStatus) ? (u.status as PublicStatus) : 'unknown';
    parsedUnits[u.code] = { status, price: num(u.price) };
    if (u.type !== 'commercial') continue;
    const area = num(u.area);
    if (typeof u.floor !== 'string' || typeof u.number !== 'string' || area === null) continue;
    const dealType = DEAL_TYPES.find((d) => d === u.deal_type) ?? null;
    lots.push({ code: u.code, floor: u.floor, number: u.number, area, dealType, price: num(u.price), status });
  }
  const days = json.booking_days;
  const bookingDays = typeof days === 'number' && Number.isInteger(days) && days >= 1 && days <= 90 ? days : BOOKING_DAYS;
  const parsedRates: Record<string, number | null> = {};
  for (const [k, v] of Object.entries(rates.apartment)) parsedRates[k] = num(v);

  return { live: true, bookingDays, lots, units: parsedUnits, rates: parsedRates, installment: { downMin, months: months as number[], fullPayDiscount: discount } };
}

export function fallbackInventory(): Inventory {
  const rates: Record<string, number | null> = {};
  for (const { key, plan } of PLAN_FLOORS) rates[key] = PRICE_PER_M2[plan];
  return { live: false, bookingDays: BOOKING_DAYS, lots: [], units: {}, rates, installment: { downMin: INSTALLMENT.downMin, months: [...INSTALLMENT.months], fullPayDiscount: INSTALLMENT.fullPayDiscount } };
}

export function unit(inv: Inventory, code: string, fallbackPrice: number): UnitInfo {
  return inv.units[code] ?? { status: 'unknown', price: fallbackPrice };
}

interface Slot {
  code: string;
  status: PublicStatus;
  price: number | null;
}

/** Помещения этажа по плану сборки; данные сервера подставляются по коду. */
function floorSlots(inv: Inventory, floorKey: string, layoutId?: string): Slot[] {
  const floor = PLAN_FLOORS.find((f) => f.key === floorKey);
  if (!floor) return [];
  const slots: Slot[] = [];
  zones[floor.plan].forEach((z, i) => {
    if (layoutId && z.id !== layoutId) return;
    const code = unitCode(floorKey, i);
    const live = inv.units[code];
    if (live) {
      slots.push({ code, status: live.status, price: live.price });
      return;
    }
    const rate = inv.rates[floorKey];
    const area = layoutById(z.id)?.total;
    slots.push({ code, status: 'unknown', price: rate == null || typeof area !== 'number' ? null : Math.round(area * rate) });
  });
  return slots;
}

function summarize(inv: Inventory, slots: Slot[]) {
  const prices = (list: Slot[]) => list.map((s) => s.price).filter((p): p is number => p !== null);
  const free = slots.filter((s) => s.status === 'free');
  const pool = inv.live ? free : slots;
  const p = prices(pool);
  return {
    count: slots.length,
    free: inv.live ? free.length : null,
    minFreePrice: p.length ? Math.min(...p) : null,
    firstFreeCode: inv.live ? (free[0]?.code ?? null) : null,
  };
}

export function layoutOnFloor(inv: Inventory, layoutId: string, floorKey: string) {
  return summarize(inv, floorSlots(inv, floorKey, layoutId));
}

export function floorStats(inv: Inventory, floorKey: string) {
  const { count, free, minFreePrice } = summarize(inv, floorSlots(inv, floorKey));
  return { count, free, minFreePrice };
}

// ——— загрузка ———

const CACHE_KEY = 'lv:inv';
const CACHE_MS = 30_000;

export interface LoadOptions {
  api?: string;
  fetchImpl?: typeof fetch;
  timeoutMs?: number;
  storage?: Pick<Storage, 'getItem' | 'setItem'>;
  now?: () => number;
}

let shared: Promise<Inventory> | null = null;

/** Только для тестов. */
export function resetInventory(): void {
  shared = null;
}

function defaultStorage(): LoadOptions['storage'] {
  try {
    return typeof sessionStorage === 'undefined' ? undefined : sessionStorage;
  } catch {
    return undefined;
  }
}

async function fetchJson(url: string, fetchImpl: typeof fetch, timeoutMs: number): Promise<unknown> {
  const ctrl = new AbortController();
  let timer: ReturnType<typeof setTimeout> | undefined;
  const timeout = new Promise<never>((_, reject) => {
    timer = setTimeout(() => {
      ctrl.abort();
      reject(new Error('timeout'));
    }, timeoutMs);
  });
  try {
    const request = (async () => {
      const res = await fetchImpl(url, { headers: { Accept: 'application/json' }, signal: ctrl.signal });
      if (!res.ok) throw new Error(`HTTP ${res.status}`);
      return res.json();
    })();
    request.catch(() => {});
    return await Promise.race([request, timeout]);
  } finally {
    clearTimeout(timer);
  }
}

async function load(opts: LoadOptions): Promise<Inventory> {
  const api = (opts.api ?? import.meta.env.PUBLIC_CRM_API ?? '').trim();
  if (!api) return fallbackInventory();
  const now = opts.now ?? Date.now;
  const storage = opts.storage ?? defaultStorage();

  try {
    const cached = storage?.getItem(CACHE_KEY);
    if (cached) {
      const { t, data } = JSON.parse(cached);
      if (typeof t === 'number' && now() - t < CACHE_MS) {
        const inv = parseInventory(data);
        if (inv) return inv;
      }
    }
  } catch {
    /* хранилище недоступно или повреждено — идём в сеть */
  }

  try {
    const url = `${api.replace(/\/+$/, '')}/api/v1/inventory`;
    const data = await fetchJson(url, opts.fetchImpl ?? fetch, opts.timeoutMs ?? 5000);
    const inv = parseInventory(data);
    if (!inv) return fallbackInventory();
    try {
      storage?.setItem(CACHE_KEY, JSON.stringify({ t: now(), data }));
    } catch {
      /* квота или приватный режим — не критично */
    }
    return inv;
  } catch {
    return fallbackInventory();
  }
}

/** Без аргументов — один общий промис на страницу; с аргументами — всегда новый запрос. */
export function loadInventory(opts?: LoadOptions): Promise<Inventory> {
  if (opts) return load(opts);
  return (shared ??= load({}));
}
