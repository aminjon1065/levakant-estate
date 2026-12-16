// @vitest-environment happy-dom
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { WA_ALPHABET, clickPayload, installWaTracking, makeCode, withCode } from '../../src/scripts/wa-track';

const SALES = '992935785555';
const API = 'https://crm.test';

it('makes four-character codes without look-alikes', () => {
  let i = 0;
  const code = makeCode(() => [0, 0.5, 0.99, 0.2][i++ % 4]);
  expect(code).toHaveLength(4);
  expect([...code].every((ch) => WA_ALPHABET.includes(ch))).toBe(true);
  expect(WA_ALPHABET).not.toMatch(/[0O1IL5S2Z8B]/);
});

it('adds the code to the message text', () => {
  const href = withCode('https://wa.me/992935785555?text=' + encodeURIComponent('Здравствуйте!'), 'R7K3');
  expect(new URL(href).searchParams.get('text')).toBe('Здравствуйте!\nКод: R7K3');
  expect(new URL(withCode('https://wa.me/992935785555', 'R7K3')).searchParams.get('text')).toBe('Код: R7K3');
});

it('describes the click without personal data', () => {
  document.body.innerHTML = '<div data-layout="b6329" data-unit="5-07"><a id="w" href="https://wa.me/1">WA</a></div>';
  expect(clickPayload('R7K3', document.getElementById('w')!, '/kvartira/b6329/', { utm_source: 'instagram' })).toEqual({
    code: 'R7K3',
    page: '/kvartira/b6329/',
    unit_code: '5-07',
    layout: 'b6329',
    utm_source: 'instagram',
  });
});

it('cuts long values by code points, not UTF-16 units', () => {
  document.body.innerHTML = '<a id="w" href="https://wa.me/1">WA</a>';
  const emoji = '😀'.repeat(300);
  const p = clickPayload('R7K3', document.getElementById('w')!, '/' + emoji, { utm_source: emoji });
  expect(Array.from(p.page)).toHaveLength(255);
  expect(Array.from(p.utm_source)).toHaveLength(100);
  expect(() => encodeURIComponent(p.page + p.utm_source)).not.toThrow();
});

let beacon: ReturnType<typeof vi.fn>;
const sent = async () => JSON.parse(await (beacon.mock.calls[0][1] as Blob).text());
const click = (el: Element, init: MouseEventInit = {}) => {
  const e = new MouseEvent('click', { bubbles: true, cancelable: true, ...init });
  el.dispatchEvent(e);
  return e;
};
const textOf = (a: Element) => new URL(a.getAttribute('href')!).searchParams.get('text');
let installed = false;

beforeEach(() => {
  document.documentElement.dataset.wa = SALES;
  localStorage.clear();
  beacon = vi.fn(() => true);
  Object.defineProperty(navigator, 'sendBeacon', { value: beacon, configurable: true });
  if (!installed) {
    installWaTracking(API);
    installed = true;
  }
});
afterEach(() => {
  document.body.innerHTML = '';
});

it('codes the sales link and sends the click record', async () => {
  document.body.innerHTML = `<div data-unit="5-07" data-layout="b6329"><a id="w" href="https://wa.me/${SALES}?text=${encodeURIComponent('Привет')}">WA</a></div>`;
  localStorage.setItem('lv:attr', JSON.stringify({ utm: { utm_source: 'instagram' }, referrer: '', t: Date.now() }));
  const a = document.getElementById('w')!;
  const e = click(a);
  expect(e.defaultPrevented).toBe(false);
  expect(textOf(a)).toMatch(/^Привет\nКод: [A-Z0-9]{4}$/);
  expect(beacon).toHaveBeenCalledTimes(1);
  expect(beacon.mock.calls[0][0]).toBe(API + '/api/v1/wa-clicks');
  const body = await sent();
  expect(Object.keys(body).sort()).toEqual(['code', 'layout', 'page', 'unit_code', 'utm_source']);
  expect(textOf(a)).toContain('Код: ' + body.code);
  expect(JSON.stringify(body)).not.toContain('Привет');
});

it('does not stack codes when the same link is clicked again', () => {
  document.body.innerHTML = `<a id="w" href="https://wa.me/${SALES}?text=${encodeURIComponent('Привет')}">WA</a>`;
  const a = document.getElementById('w')!;
  click(a);
  click(a);
  expect(textOf(a)!.match(/Код:/g)).toHaveLength(1);
  expect(new URL(a.getAttribute('data-wa-base')!).searchParams.get('text')).toBe('Привет');
});

it('takes a rewritten href as the new base (stale data-wa-base)', () => {
  document.body.innerHTML = `<a id="w" href="https://wa.me/${SALES}?text=old">WA</a>`;
  const a = document.getElementById('w')!;
  click(a);
  a.setAttribute('href', `https://wa.me/${SALES}?text=new`);
  click(a);
  expect(textOf(a)).toMatch(/^new\nКод: /);
});

it('leaves the share link without a number untouched', () => {
  document.body.innerHTML = '<a id="s" href="https://wa.me/?text=hi">share</a>';
  const a = document.getElementById('s')!;
  click(a);
  expect(a.getAttribute('href')).toBe('https://wa.me/?text=hi');
  expect(beacon).not.toHaveBeenCalled();
});

it('codes the link even for modified clicks and never blocks it', () => {
  document.body.innerHTML = `<a id="w" href="https://wa.me/${SALES}">WA</a>`;
  const a = document.getElementById('w')!;
  const e = click(a, { ctrlKey: true });
  expect(e.defaultPrevented).toBe(false);
  expect(textOf(a)).toMatch(/^Код: /);
});

it('survives a missing or failing sendBeacon and broken storage', () => {
  document.body.innerHTML = `<a id="w" href="https://wa.me/${SALES}">WA</a>`;
  const a = document.getElementById('w')!;
  Object.defineProperty(navigator, 'sendBeacon', { value: undefined, configurable: true });
  expect(() => click(a)).not.toThrow();
  Object.defineProperty(navigator, 'sendBeacon', { value: () => { throw new Error('x'); }, configurable: true });
  const spy = vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => { throw new Error('denied'); });
  expect(() => click(a)).not.toThrow();
  spy.mockRestore();
  expect(textOf(a)).toMatch(/Код: /);
});
