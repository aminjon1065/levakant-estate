import { fallbackInventory, type CommercialLot, type Inventory } from '../../src/scripts/inventory';
import { lotRows } from '../../src/scripts/kommercia-view';

const withLots = (lots: CommercialLot[]): Inventory => ({ ...fallbackInventory(), live: true, lots });
const lot = (over: Partial<CommercialLot>): CommercialLot => ({ code: '1-01', floor: '1', number: '1-01', area: 50, dealType: 'sale', price: null, status: 'free', ...over });

it('lists free lots in floor order with prices or on request', () => {
  const inv = { ...fallbackInventory(), live: true, lots: [
    { code: 'B-01', floor: 'B', number: 'B-01', area: 120.5, dealType: 'lease', price: null, status: 'free' },
    { code: '1-02', floor: '1', number: '1-02', area: 80, dealType: 'sale', price: 441595, status: 'free' },
    { code: '1-01', floor: '1', number: '1-01', area: 60, dealType: 'sale', price: 300000, status: 'sold' },
  ] } as Inventory;
  expect(lotRows(inv)).toEqual([
    { code: '1-02', title: '№ 1-02 · 1 этаж', area: '80 м²', deal: 'продажа', price: '441\u00a0595 сомони' },
    { code: 'B-01', title: '№ B-01 · нижний уровень', area: '120,5 м²', deal: 'аренда', price: 'по запросу' },
  ]);
});

it('sorts numbers inside a floor numerically', () => {
  const rows = lotRows(withLots([lot({ code: '1-10', number: '1-10' }), lot({ code: 'B-02', floor: 'B', number: 'B-02' }), lot({ code: '1-02', number: '1-02' }), lot({ code: '1-9', number: '1-9' })]));
  expect(rows.map((r) => r.code)).toEqual(['1-02', '1-9', '1-10', 'B-02']);
});

it('shows only free lots: booked, sold, off-sale and unknown are hidden', () => {
  const statuses = ['reserved', 'sold', 'unavailable', 'unknown'] as const;
  expect(lotRows(withLots(statuses.map((status, i) => lot({ code: `1-0${i}`, number: `1-0${i}`, status }))))).toEqual([]);
});

it('names every deal type; an unknown one stays empty', () => {
  const deals = lotRows(withLots([
    lot({ code: '1-01', number: '1-01', dealType: 'sale' }),
    lot({ code: '1-02', number: '1-02', dealType: 'lease' }),
    lot({ code: '1-03', number: '1-03', dealType: 'sale_or_lease' }),
    lot({ code: '1-04', number: '1-04', dealType: null }),
  ])).map((r) => r.deal);
  expect(deals).toEqual(['продажа', 'аренда', 'продажа или аренда', '']);
});

it('area: comma, up to two decimals, no trailing zeros', () => {
  const areas = lotRows(withLots([
    lot({ code: '1-01', number: '1-01', area: 80.29 }),
    lot({ code: '1-02', number: '1-02', area: 45.1 }),
    lot({ code: '1-03', number: '1-03', area: 99.999 }),
    lot({ code: '1-04', number: '1-04', area: 1200 }),
  ])).map((r) => r.area);
  expect(areas).toEqual(['80,29 м²', '45,1 м²', '100 м²', '1\u00a0200 м²']);
});

it('no lots without live data', () => {
  expect(lotRows(fallbackInventory())).toEqual([]);
});
