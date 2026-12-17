// @vitest-environment happy-dom
import { LEAD_TITLES, buildPayload, leadWaText, phoneError, submitLead } from '../../src/scripts/lead-form';

const ctx = { type: 'booking', unitCode: '5-07', note: '2-комн., 5 этаж' } as const;

it('returns the number only after 201', async () => {
  const f = vi.fn().mockResolvedValue(new Response('{"number":123}', { status: 201 }));
  expect(await submitLead('https://crm', {}, { fetchImpl: f })).toEqual({ ok: true, number: 123 });
  expect(f.mock.calls[0][0]).toBe('https://crm/api/v1/leads');
});
it('passes field errors on 422 and fails on anything else', async () => {
  const bad = vi.fn().mockResolvedValue(new Response('{"errors":{"phone":["Проверьте номер телефона"]}}', { status: 422 }));
  expect(await submitLead('https://crm', {}, { fetchImpl: bad })).toEqual({ ok: false, fields: { phone: ['Проверьте номер телефона'] } });
  const down = vi.fn().mockResolvedValue(new Response('', { status: 500 }));
  expect(await submitLead('https://crm', {}, { fetchImpl: down })).toEqual({ ok: false });
});
it('gives up after the timeout', async () => {
  const hang = vi.fn((_: string, o: RequestInit) => new Promise((_, rej) => o.signal!.addEventListener('abort', () => rej(new Error('abort')))));
  expect(await submitLead('https://crm', {}, { fetchImpl: hang as any, timeoutMs: 20 })).toEqual({ ok: false });
});
it('builds the WhatsApp fallback text', () => {
  expect(leadWaText(ctx, { name: 'Фарход', phone: '+992 93 123 45 67', comment: 'после 18:00' }))
    .toBe('Здравствуйте! Забронировать: 2-комн., 5 этаж. Имя: Фарход, телефон: +992 93 123 45 67. после 18:00');
});
it('sends everything the server needs', () => {
  const p = buildPayload(ctx, { name: 'Фарход', phone: '+992931234567', website: '' },
    { utm: { utm_source: 'instagram' }, referrer: 'https://instagram.com/' }, { ym_uid: '1' }, '/kvartira/b6329/');
  expect(p).toMatchObject({ type: 'booking', unit_code: '5-07', name: 'Фарход', phone: '+992931234567', utm_source: 'instagram',
    referrer: 'https://instagram.com/', ym_uid: '1', page: '/kvartira/b6329/', consent: true, website: '' });
});

describe('submitLead never rejects', () => {
  const reply = (body: string, status: number) => vi.fn().mockResolvedValue(new Response(body, { status }));
  it.each([
    ['network error', vi.fn().mockRejectedValue(new TypeError('Failed to fetch'))],
    ['fetch throws synchronously', vi.fn(() => { throw new Error('boom'); })],
    ['429 throttled', reply('{"message":"Too Many Attempts."}', 429)],
    ['201 with a non-JSON body', reply('<html>', 201)],
    ['201 without a number', reply('{"id":5}', 201)],
    ['422 without errors', reply('{"message":"x"}', 422)],
    ['422 with a non-JSON body', reply('oops', 422)],
    ['302 redirect page', reply('', 302)],
  ])('%s → ok: false', async (_, f) => {
    await expect(submitLead('https://crm', {}, { fetchImpl: f as any })).resolves.toEqual({ ok: false });
  });
  it('times out even if fetch ignores the abort signal', async () => {
    const deaf = vi.fn(() => new Promise<Response>(() => {}));
    expect(await submitLead('https://crm', {}, { fetchImpl: deaf, timeoutMs: 20 })).toEqual({ ok: false });
  });
  it('keeps only string messages from 422 errors', async () => {
    const f = reply('{"errors":{"name":["Укажите имя",5],"x":"bad","phone":[]}}', 422);
    expect(await submitLead('https://crm', {}, { fetchImpl: f })).toEqual({ ok: false, fields: { name: ['Укажите имя'] } });
  });
  it('posts JSON to the API without a trailing slash', async () => {
    const f = vi.fn().mockResolvedValue(new Response('{"number":7}', { status: 201 }));
    await submitLead('https://crm/', { type: 'callback' }, { fetchImpl: f });
    const [url, init] = f.mock.calls[0];
    expect(url).toBe('https://crm/api/v1/leads');
    expect(init.method).toBe('POST');
    expect(init.headers).toMatchObject({ 'Content-Type': 'application/json', Accept: 'application/json' });
    expect(JSON.parse(init.body)).toEqual({ type: 'callback' });
  });
});

describe('buildPayload', () => {
  const none = { utm: {}, referrer: '' };
  it('sends the floor as a string, the layout and the visit time only for a visit', () => {
    const visit = buildPayload({ type: 'visit', layout: 'b6329', floor: '5', note: 'x' }, { name: ' Фарход ', phone: '+992931234567', comment: '  ', visitAt: '2026-12-20T15:00' }, none, {}, '/');
    expect(visit).toEqual({ type: 'visit', name: 'Фарход', phone: '+992931234567', layout: 'b6329', floor: '5', visit_at: '2026-12-20T15:00', page: '/', consent: true, website: '' });
    const call = buildPayload({ type: 'callback' }, { name: 'А', phone: '+79161234567', comment: ' после 18:00 ', visitAt: '2026-12-20T15:00' }, none, {}, '/');
    expect(call).not.toHaveProperty('visit_at');
    expect(call.comment).toBe('после 18:00');
  });
  it('passes only known utm keys and the analytics ids', () => {
    const p = buildPayload({ type: 'prices' }, { name: 'А', phone: '+79161234567' },
      { utm: { utm_campaign: 'winter', foo: 'bar' }, referrer: '' }, { ym_uid: '1', ga_cid: '2.3' }, '/');
    expect(p).toMatchObject({ utm_campaign: 'winter', ym_uid: '1', ga_cid: '2.3' });
    expect(p).not.toHaveProperty('foo');
    expect(p).not.toHaveProperty('referrer');
  });
});

it('titles every lead type', () => {
  expect(LEAD_TITLES).toEqual({
    callback: 'Перезвоните мне',
    visit: 'Записаться на показ',
    booking: 'Забронировать',
    prices: 'Прислать цены и планировки',
    commercial: 'Коммерческое помещение',
  });
  expect(leadWaText({ type: 'callback' }, { name: 'А', phone: '+7 9161234567' })).toBe('Здравствуйте! Перезвоните мне. Имя: А, телефон: +7 9161234567.');
});

it('explains what is wrong with the phone', () => {
  expect(phoneError('+992', '')).toBe('Укажите номер телефона');
  expect(phoneError('+992', '93 123 45 67')).toBe('');
  expect(phoneError('+992', '8931234567')).toBe('Проверьте номер: 9 цифр, например 93 123 45 67');
  expect(phoneError('+992', '89161234567')).toBe('Похоже на номер России или Казахстана — выберите код +7');
  expect(phoneError('+992', '79161234567')).toBe('Похоже на номер России или Казахстана — выберите код +7');
  expect(phoneError('+7', '9161234567')).toBe('');
  expect(phoneError('+7', '123')).toBe('Проверьте номер телефона');
});

// ——— запасной WhatsApp: текст с именем и телефоном не лежит в разметке ———
import { initLeadForms } from '../../src/scripts/lead-form';
import { installWaTracking } from '../../src/scripts/wa-track';

function mountDialog() {
  document.documentElement.dataset.wa = '992935785555';
  document.body.innerHTML = `
    <button data-lead="booking" data-unit="5-07" data-note="2-комн.">Бронь</button>
    <dialog id="lead">
      <button data-lead-close></button>
      <span data-lead-title></span><p data-lead-note></p>
      <form data-lead-form>
        <input id="lead-name" /><select id="lead-code"><option value="+992">+992</option></select><span data-lead-code></span>
        <input id="lead-phone" /><textarea id="lead-comment"></textarea>
        <div data-lead-visit hidden><input id="lead-visit" /></div>
        <input id="lead-website" />
        <div data-lead-fail hidden><button type="button" data-lead-wa>WA</button></div>
        <button type="submit" data-lead-submit><span data-lead-submit-text></span></button>
      </form>
      <div data-lead-done hidden><p data-lead-done-text></p><b data-lead-number></b><button data-lead-done-close></button></div>
    </dialog>`;
  const dlg = document.getElementById('lead') as HTMLDialogElement;
  dlg.showModal = function () { (this as any).setAttribute('open', ''); };
  return dlg;
}
const flush = () => new Promise((r) => setTimeout(r, 0));

async function failSubmit(dlg: HTMLDialogElement) {
  vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response('', { status: 500 })));
  (document.querySelector('[data-lead]') as HTMLElement).click();
  (dlg.querySelector('#lead-name') as HTMLInputElement).value = 'Фарход';
  (dlg.querySelector('#lead-phone') as HTMLInputElement).value = '931234567';
  (dlg.querySelector('[data-lead-form]') as HTMLFormElement).dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
  await flush();
  await flush();
}

describe('WhatsApp fallback', () => {
  afterEach(() => {
    vi.unstubAllGlobals();
    vi.restoreAllMocks();
  });

  it('keeps the typed name and phone out of the DOM and opens WhatsApp on click', async () => {
    const dlg = mountDialog();
    initLeadForms('https://crm.test');
    const open = vi.fn();
    vi.stubGlobal('open', open);
    await failSubmit(dlg);
    expect((dlg.querySelector('[data-lead-fail]') as HTMLElement).hidden).toBe(false);
    for (const el of Array.from(dlg.querySelectorAll('*'))) {
      for (const a of Array.from(el.attributes)) {
        expect(a.value).not.toContain('?text=');
        expect(a.value).not.toContain('Фарход');
        expect(a.value).not.toContain('931234567');
      }
    }
    (dlg.querySelector('[data-lead-wa]') as HTMLElement).click();
    expect(open).toHaveBeenCalledTimes(1);
    const [href, target, features] = open.mock.calls[0];
    expect(target).toBe('_blank');
    expect(features).toBe('noopener');
    const u = new URL(href);
    expect(u.origin + u.pathname).toBe('https://wa.me/992935785555');
    expect(u.searchParams.get('text')).toBe(
      leadWaText({ type: 'booking', note: '2-комн.' }, { name: 'Фарход', phone: '+992 93 123 45 67', comment: '' }),
    );
  });

  it('adds a click code when WhatsApp tracking is on', async () => {
    const dlg = mountDialog();
    initLeadForms('https://crm.test');
    installWaTracking('https://crm.test');
    const beacon = vi.fn();
    Object.assign(navigator, { sendBeacon: beacon });
    const open = vi.fn();
    vi.stubGlobal('open', open);
    await failSubmit(dlg);
    (dlg.querySelector('[data-lead-wa]') as HTMLElement).click();
    const text = new URL(open.mock.calls[0][0]).searchParams.get('text')!;
    expect(text).toMatch(/\nКод: [A-Z0-9]{4}$/);
    expect(beacon).toHaveBeenCalled();
    expect(beacon.mock.calls[0][0]).toBe('https://crm.test/api/v1/wa-clicks');
  });
});

describe('buildPayload cuts by code points', () => {
  const lone = /\p{Cs}/u;
  it('never splits an emoji at the page, referrer or utm limit', () => {
    const page = '/' + 'p'.repeat(253) + '😀' + 'tail';
    const referrer = 'https://g.com/' + 'r'.repeat(485) + '😀' + 'tail';
    const utm = 'u'.repeat(99) + '😀' + 'tail';
    const p = buildPayload({ type: 'callback' }, { name: 'А', phone: '+79161234567' },
      { utm: { utm_source: utm, utm_term: utm }, referrer }, {}, page);
    expect(p.page).toBe('/' + 'p'.repeat(253) + '😀');
    expect(p.referrer).toBe('https://g.com/' + 'r'.repeat(485) + '😀');
    expect(p.utm_source).toBe('u'.repeat(99) + '😀');
    expect(p.utm_term).toBe('u'.repeat(99) + '😀');
    for (const v of Object.values(p)) if (typeof v === 'string') expect(lone.test(v)).toBe(false);
  });
});
