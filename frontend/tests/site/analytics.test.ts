// @vitest-environment happy-dom
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { goal } from '../../src/scripts/analytics';
import { installGoalListeners } from '../../src/scripts/goal-listeners';
import { isSalesWaLink } from '../../src/scripts/wa-track';

const SALES = '992935785555';

beforeEach(() => {
  document.documentElement.dataset.wa = SALES;
  document.documentElement.dataset.ym = '123';
});
afterEach(() => {
  delete (window as any).ym;
  delete (window as any).gtag;
  delete document.documentElement.dataset.ym;
  document.body.innerHTML = '';
  vi.restoreAllMocks();
});

it('reports a goal to both counters', () => {
  const ym = vi.fn();
  const gtag = vi.fn();
  Object.assign(window, { ym, gtag });
  goal('lead_booking', { unit: '5-07' });
  expect(ym).toHaveBeenCalledWith(123, 'reachGoal', 'lead_booking', { unit: '5-07' });
  expect(gtag).toHaveBeenCalledWith('event', 'lead_booking', { unit: '5-07' });
});

it('does nothing without counters', () => {
  delete (window as any).ym;
  delete (window as any).gtag;
  delete document.documentElement.dataset.ym;
  expect(() => goal('wa_click')).not.toThrow();
});

it('survives a non-numeric data-ym, a non-function ym and throwing counters', () => {
  const gtag = vi.fn();
  Object.assign(window, { ym: vi.fn(), gtag });
  document.documentElement.dataset.ym = 'abc';
  expect(() => goal('wa_click')).not.toThrow();
  expect((window as any).ym).not.toHaveBeenCalled();
  expect(gtag).toHaveBeenCalled();

  Object.assign(window, { ym: 'nope' });
  document.documentElement.dataset.ym = '5';
  expect(() => goal('wa_click')).not.toThrow();

  Object.assign(window, {
    ym: () => {
      throw new Error('x');
    },
    gtag: () => {
      throw new Error('y');
    },
  });
  expect(() => goal('wa_click')).not.toThrow();
});

it('still reports to gtag when ym throws', () => {
  const gtag = vi.fn();
  Object.assign(window, {
    ym: () => {
      throw new Error('x');
    },
    gtag,
  });
  goal('phone_click');
  expect(gtag).toHaveBeenCalledWith('event', 'phone_click', undefined);
});

function link(href: string): HTMLAnchorElement {
  const a = document.createElement('a');
  a.setAttribute('href', href);
  document.body.append(a);
  return a;
}

it('recognises only links to the sales number', () => {
  expect(isSalesWaLink(link(`https://wa.me/${SALES}`))).toBe(true);
  expect(isSalesWaLink(link(`https://wa.me/${SALES}?text=hi`))).toBe(true);
  expect(isSalesWaLink(link(`https://wa.me/${SALES}#x`))).toBe(true);
  expect(isSalesWaLink(link(`https://wa.me/${SALES}9`))).toBe(false);
  expect(isSalesWaLink(link('https://wa.me/?text=hi'))).toBe(false);
});

it('fires wa_click and phone_click, but not for the family share link', () => {
  const ym = vi.fn();
  Object.assign(window, { ym });
  installGoalListeners();
  const wa = link(`https://wa.me/${SALES}?text=hi`);
  const share = link('https://wa.me/?text=hi');
  const tel = link('tel:+992935785555');
  const inner = document.createElement('span');
  tel.append(inner);
  const ev = (el: Element) => el.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
  ev(share);
  expect(ym).not.toHaveBeenCalled();
  ev(wa);
  expect(ym).toHaveBeenLastCalledWith(123, 'reachGoal', 'wa_click', undefined);
  const notPrevented = ev(inner);
  expect(ym).toHaveBeenLastCalledWith(123, 'reachGoal', 'phone_click', undefined);
  expect(notPrevented).toBe(true);
});

it('fires tour_open for [data-tour-open]', () => {
  const ym = vi.fn();
  Object.assign(window, { ym });
  installGoalListeners();
  const b = document.createElement('button');
  b.setAttribute('data-tour-open', '2');
  document.body.append(b);
  b.dispatchEvent(new MouseEvent('click', { bubbles: true }));
  expect(ym).toHaveBeenLastCalledWith(123, 'reachGoal', 'tour_open', undefined);
});
