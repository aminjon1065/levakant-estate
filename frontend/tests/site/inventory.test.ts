import { daysText, fallbackInventory, floorStats, layoutOnFloor, loadInventory, parseInventory, resetInventory, statusLabel, unit } from '../../src/scripts/inventory';

const api = (over: Record<string, any> = {}) => ({
  installment: { down_min: 30, months: [6, 12, 18, 24], full_pay_discount: 5 },
  rates: { apartment: { '5': 5500, '9': 5800, M: 6200 }, commercial: { '1': null } },
  units: [
    { code: '5-10', status: 'sold', price: 441595 },
    { code: '5-13', status: 'free', price: 441595 },
    { code: '5-07', status: 'weird', price: 193160 },
  ],
  ...over,
});

test('parses live data', () => {
  const inv = parseInventory(api())!;
  expect(inv.live).toBe(true);
  expect(inv.units['5-13']).toEqual({ status: 'free', price: 441595 });
  expect(inv.units['5-07'].status).toBe('unknown');
  expect(inv.rates['5']).toBe(5500);
  expect(inv.installment).toEqual({ downMin: 30, months: [6, 12, 18, 24], fullPayDiscount: 5 });
  expect(parseInventory({})).toBeNull();
});
test('rejects malformed payloads and skips bad entries', () => {
  expect(parseInventory(null)).toBeNull();
  expect(parseInventory(api({ units: 'x' }))).toBeNull();
  expect(parseInventory(api({ rates: undefined }))).toBeNull();
  expect(parseInventory(api({ installment: { down_min: 'a' } }))).toBeNull();
  const inv = parseInventory(api({ units: [{ status: 'free', price: 1 }, null, 7, { code: '5-13', status: 'free', price: 'x' }] }))!;
  expect(Object.keys(inv.units)).toEqual(['5-13']);
  expect(inv.units['5-13']).toEqual({ status: 'free', price: null });
});
test('fallback uses build prices', () => {
  const inv = fallbackInventory();
  expect([inv.live, inv.rates['5'], inv.rates['9'], inv.rates['M']]).toEqual([false, 5500, 5800, 6200]);
});
test('missing code is unknown, never free', () =>
  expect(unit(parseInventory(api())!, '9-99', 123)).toEqual({ status: 'unknown', price: 123 }));
test('counts a layout on a floor', () => {
  expect(layoutOnFloor(parseInventory(api())!, 'b8029', '5')).toEqual({ count: 2, free: 1, minFreePrice: 441595, firstFreeCode: '5-13' });
  expect(layoutOnFloor(fallbackInventory(), 'b8029', '5')).toEqual({ count: 2, free: null, minFreePrice: 441595, firstFreeCode: null });
});
test('floor stats with live data', () => {
  const s = floorStats(parseInventory(api())!, '5');
  expect(s.free).toBe(1);
  expect(s.minFreePrice).toBe(441595);
  expect(s.count).toBeGreaterThanOrEqual(4);
  expect(floorStats(fallbackInventory(), '5').free).toBeNull();
});
test('labels', () => expect(['free', 'sold', 'unknown'].map((s) => statusLabel(s as any))).toEqual(['Свободна', 'Продана', '']));

describe('loadInventory', () => {
  const store = () => { const m = new Map<string, string>(); return { getItem: (k: string) => m.get(k) ?? null, setItem: (k: string, v: string) => void m.set(k, v) }; };
  const ok = () => vi.fn(async () => new Response(JSON.stringify(api())));
  beforeEach(() => resetInventory());
  test('no api configured → fallback, no request', async () => {
    const f = ok();
    expect((await loadInventory({ api: '', fetchImpl: f, storage: store() })).live).toBe(false);
    expect(f).not.toHaveBeenCalled();
  });
  test('network error → fallback', async () =>
    expect((await loadInventory({ api: 'https://x', fetchImpl: vi.fn(async () => { throw new Error(); }), storage: store() })).live).toBe(false));
  test('non-2xx → fallback', async () =>
    expect((await loadInventory({ api: 'https://x', fetchImpl: vi.fn(async () => new Response('{}', { status: 500 })), storage: store() })).live).toBe(false));
  test('hanging server → fallback after timeout', async () =>
    expect((await loadInventory({ api: 'https://x', fetchImpl: vi.fn(() => new Promise<Response>(() => {})), timeoutMs: 50, storage: store() })).live).toBe(false));
  test('caches for 30 s', async () => {
    const f = ok(); const s = store(); let t = 0;
    await loadInventory({ api: 'https://x', fetchImpl: f, storage: s, now: () => t });
    t = 29_000; await loadInventory({ api: 'https://x', fetchImpl: f, storage: s, now: () => t });
    expect(f).toHaveBeenCalledTimes(1);
    t = 31_000; await loadInventory({ api: 'https://x', fetchImpl: f, storage: s, now: () => t });
    expect(f).toHaveBeenCalledTimes(2);
  });
  test('requests the inventory url and tolerates trailing slashes', async () => {
    const f = ok();
    await loadInventory({ api: 'https://x///', fetchImpl: f, storage: store() });
    expect(f.mock.calls[0][0]).toBe('https://x/api/v1/inventory');
  });
  test('throwing storage does not break loading', async () => {
    const bad = { getItem: () => { throw new Error('denied'); }, setItem: () => { throw new Error('quota'); } };
    expect((await loadInventory({ api: 'https://x', fetchImpl: ok(), storage: bad })).live).toBe(true);
  });
  test('calls without options share one promise', () => {
    expect(loadInventory()).toBe(loadInventory());
  });
});

describe('booking term and commercial lots', () => {
  const lot = (over: Record<string, any> = {}) => ({ code: 'B-01', type: 'commercial', floor: 'B', number: 'B-01', area: 120.5, status: 'free', price: null, deal_type: 'lease', ...over });
  const withUnits = (...extra: any[]) => parseInventory(api({ units: [...api().units, ...extra] }))!;

  test('reads the booking term and falls back to 7', () => {
    expect(parseInventory(api({ booking_days: 10 }))!.bookingDays).toBe(10);
    expect(parseInventory(api())!.bookingDays).toBe(7);
    expect(parseInventory(api({ booking_days: 'x' }))!.bookingDays).toBe(7);
    for (const bad of [0, 91, 2.5, null]) expect(parseInventory(api({ booking_days: bad }))!.bookingDays).toBe(7);
    expect(parseInventory(api({ booking_days: 90 }))!.bookingDays).toBe(90);
    expect(fallbackInventory().bookingDays).toBe(7);
  });
  test('collects commercial lots', () => {
    const inv = withUnits(lot());
    expect(inv.lots).toEqual([{ code: 'B-01', floor: 'B', number: 'B-01', area: 120.5, dealType: 'lease', price: null, status: 'free' }]);
    expect(fallbackInventory().lots).toEqual([]);
  });
  test('skips bad lots and normalises odd fields', () => {
    const inv = withUnits(lot({ code: 1 }), lot({ code: 'B-02', floor: 3 }), lot({ code: 'B-03', number: null }), lot({ code: 'B-04', area: 'x' }),
      lot({ code: 'B-05', deal_type: 'weird', status: 'odd', price: 'x' }), lot({ code: 'B-06', deal_type: 'sale_or_lease', price: 900000 }));
    expect(inv.lots.map((l) => l.code)).toEqual(['B-05', 'B-06']);
    expect(inv.lots[0]).toMatchObject({ dealType: null, status: 'unknown', price: null });
    expect(inv.lots[1]).toMatchObject({ dealType: 'sale_or_lease', price: 900000 });
  });
  test('words days in Russian', () => {
    expect([1, 3, 7, 14, 21].map(daysText)).toEqual(['1 день', '3 дня', '7 дней', '14 дней', '21 день']);
    expect([2, 4, 5, 11, 12, 13, 20, 22, 101, 111, 112, 114, 121].map(daysText)).toEqual(
      ['2 дня', '4 дня', '5 дней', '11 дней', '12 дней', '13 дней', '20 дней', '22 дня', '101 день', '111 дней', '112 дней', '114 дней', '121 день']);
  });
});
