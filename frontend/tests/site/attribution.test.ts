import { analyticsIds, captureAttribution, readAttribution } from '../../src/scripts/attribution';

class MemoryStorage implements Storage {
  [name: string]: any;
  private m = new Map<string, string>();
  get length() {
    return this.m.size;
  }
  clear() {
    this.m.clear();
  }
  getItem(k: string) {
    return this.m.has(k) ? this.m.get(k)! : null;
  }
  key(i: number) {
    return [...this.m.keys()][i] ?? null;
  }
  removeItem(k: string) {
    this.m.delete(k);
  }
  setItem(k: string, v: string) {
    this.m.set(k, String(v));
  }
}

const day = 86_400_000;

it('keeps the first visit for 30 days', () => {
  const store = new MemoryStorage();
  captureAttribution(new URL('https://x/?utm_source=instagram&utm_medium=cpc'), 'https://instagram.com/', 0, store);
  captureAttribution(new URL('https://x/?utm_source=google'), '', 10 * day, store);
  expect(readAttribution(10 * day, store)).toEqual({ utm: { utm_source: 'instagram', utm_medium: 'cpc' }, referrer: 'https://instagram.com/' });
  captureAttribution(new URL('https://x/?utm_source=google'), '', 31 * day, store);
  expect(readAttribution(31 * day, store).utm).toEqual({ utm_source: 'google' });
});
it('reads analytics ids from cookies', () => {
  expect(analyticsIds('_ym_uid=1700000000123; _ga=GA1.1.555.666')).toEqual({ ym_uid: '1700000000123', ga_cid: '555.666' });
});

it('stores only utm, an external referrer and the time', () => {
  const store = new MemoryStorage();
  captureAttribution(new URL('https://retan.tj/etazh/?utm_source=fb&utm_term=%20кв%20&name=x&phone=1'), 'https://retan.tj/', 5, store);
  expect(JSON.parse(store.getItem('lv:attr')!)).toEqual({ utm: { utm_source: 'fb', utm_term: 'кв' }, referrer: '', t: 5 });
});
it('a plain visit does not lock out a later ad visit', () => {
  const store = new MemoryStorage();
  captureAttribution(new URL('https://retan.tj/'), '', 0, store);
  captureAttribution(new URL('https://retan.tj/'), 'https://retan.tj/etazh/', day, store);
  expect(store.getItem('lv:attr')).toBeNull();
  captureAttribution(new URL('https://retan.tj/?utm_source=instagram'), '', 2 * day, store);
  expect(readAttribution(3 * day, store)).toEqual({ utm: { utm_source: 'instagram' }, referrer: '' });
});
it('forgets attribution after 30 days', () => {
  const store = new MemoryStorage();
  captureAttribution(new URL('https://x/'), 'https://google.com/', 0, store);
  expect(readAttribution(29 * day, store).referrer).toBe('https://google.com/');
  expect(readAttribution(31 * day, store)).toEqual({ utm: {}, referrer: '' });
});
it('works without storage and with broken data', () => {
  const broken = new MemoryStorage();
  broken.getItem = () => {
    throw new Error('SecurityError');
  };
  broken.setItem = () => {
    throw new Error('QuotaExceededError');
  };
  expect(() => captureAttribution(new URL('https://x/?utm_source=a'), '', 0, broken)).not.toThrow();
  expect(readAttribution(0, broken)).toEqual({ utm: {}, referrer: '' });

  const junk = new MemoryStorage();
  junk.setItem('lv:attr', '{not json');
  expect(readAttribution(0, junk)).toEqual({ utm: {}, referrer: '' });
  junk.setItem('lv:attr', JSON.stringify({ utm: { utm_source: 5, evil: 'x' }, referrer: 7, t: 0 }));
  expect(readAttribution(0, junk)).toEqual({ utm: {}, referrer: '' });
  captureAttribution(new URL('https://x/?utm_source=a'), '', 0, junk);
  expect(readAttribution(0, junk).utm).toEqual({ utm_source: 'a' });
});
it('ignores missing and malformed analytics cookies', () => {
  expect(analyticsIds('')).toEqual({});
  expect(analyticsIds('a=1; _ga=GA1.2.123.456')).toEqual({ ga_cid: '123.456' });
  expect(analyticsIds('_ym_uid=abc; _ga=junk')).toEqual({});
});

// ——— обрезка по символам: разорванная пара UTF-16 ломает JSON на сервере ———
const lone = /\p{Cs}/u;

it('cuts utm and referrer by code points when an emoji sits at the limit', () => {
  const store = new MemoryStorage();
  const utm = 'a'.repeat(99) + '😀' + 'tail';
  const host = 'https://google.com/';
  const referrer = host + 'r'.repeat(499 - host.length) + '😀' + 'tail';
  captureAttribution(new URL('https://x/?utm_source=' + encodeURIComponent(utm)), referrer, 0, store);
  const a = readAttribution(0, store);
  expect(a.utm.utm_source).toBe('a'.repeat(99) + '😀');
  expect(a.referrer).toBe(host + 'r'.repeat(499 - host.length) + '😀');
  expect(lone.test(store.getItem('lv:attr')!)).toBe(false);
  expect(lone.test(JSON.parse(store.getItem('lv:attr')!).utm.utm_source)).toBe(false);
});

it('drops stored values with a broken surrogate pair, keeps the rest', () => {
  const store = new MemoryStorage();
  store.setItem('lv:attr', JSON.stringify({ utm: { utm_source: 'a\uD83D', utm_medium: 'cpc', utm_term: '\uDE00x' }, referrer: 'https://g.com/\uD83D', t: 0 }));
  expect(readAttribution(day, store)).toEqual({ utm: { utm_medium: 'cpc' }, referrer: '' });
});

it('a record left empty after healing lets the next ad visit be captured', () => {
  const store = new MemoryStorage();
  store.setItem('lv:attr', JSON.stringify({ utm: { utm_source: 'a\uD83D' }, referrer: '', t: 0 }));
  expect(readAttribution(day, store)).toEqual({ utm: {}, referrer: '' });
  captureAttribution(new URL('https://x/?utm_source=google'), '', day, store);
  expect(readAttribution(day, store)).toEqual({ utm: { utm_source: 'google' }, referrer: '' });
});
