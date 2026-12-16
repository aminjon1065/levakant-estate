// Форма заявки: одно окно на сайт (LeadModal.astro), открывается кнопками [data-lead].
// «Отправлено» с номером — только после ответа 201; любой сбой — «Не удалось отправить» и WhatsApp с готовым текстом.
// То, что вводит покупатель, не попадает ни в адрес страницы, ни в консоль, ни в хранилище браузера.
import { waLink } from '../lib/site';
import { codeOf, formatLocal, fullPhone } from '../lib/phone';
import { goal } from './analytics';
import { codeSalesHref } from './wa-track';
import { UTM_KEYS, analyticsIds, readAttribution, type Attribution } from './attribution';

export type LeadType = 'callback' | 'visit' | 'booking' | 'prices' | 'commercial';

export const LEAD_TITLES: Record<LeadType, string> = {
  callback: 'Перезвоните мне',
  visit: 'Записаться на показ',
  booking: 'Забронировать',
  prices: 'Прислать цены и планировки',
  commercial: 'Коммерческое помещение',
};

export interface LeadContext {
  type: LeadType;
  unitCode?: string;
  layout?: string;
  floor?: string;
  note?: string;
}

export interface LeadFields {
  name: string;
  phone: string;
  comment?: string;
  visitAt?: string;
  website?: string;
}

export type LeadResult = { ok: true; number: number } | { ok: false; fields?: Record<string, string[]> };

/** Тело POST /api/v1/leads. */
export function buildPayload(
  ctx: LeadContext,
  fields: LeadFields,
  attr: Attribution,
  ids: { ym_uid?: string; ga_cid?: string },
  page: string,
): Record<string, unknown> {
  const p: Record<string, unknown> = { type: ctx.type, name: fields.name.trim(), phone: fields.phone };
  const comment = fields.comment?.trim();
  if (comment) p.comment = comment;
  if (ctx.unitCode) p.unit_code = ctx.unitCode;
  if (ctx.layout) p.layout = ctx.layout;
  if (ctx.floor) p.floor = String(ctx.floor);
  if (ctx.type === 'visit' && fields.visitAt) p.visit_at = fields.visitAt;
  p.page = page.slice(0, 255);
  if (attr.referrer) p.referrer = attr.referrer.slice(0, 500);
  for (const k of UTM_KEYS) if (attr.utm[k]) p[k] = attr.utm[k].slice(0, 100);
  if (ids.ym_uid) p.ym_uid = ids.ym_uid;
  if (ids.ga_cid) p.ga_cid = ids.ga_cid;
  p.consent = true;
  p.website = fields.website ?? '';
  return p;
}

/** Текст для WhatsApp, если заявка не ушла. */
export function leadWaText(ctx: Pick<LeadContext, 'type' | 'note'>, fields: Pick<LeadFields, 'name' | 'phone' | 'comment'>): string {
  const note = ctx.note?.trim();
  const comment = fields.comment?.trim();
  return `Здравствуйте! ${LEAD_TITLES[ctx.type]}${note ? `: ${note}` : ''}. Имя: ${fields.name.trim()}, телефон: ${fields.phone}.${comment ? ` ${comment}` : ''}`;
}

const isObj = (v: unknown): v is Record<string, unknown> => typeof v === 'object' && v !== null && !Array.isArray(v);

/** Ошибки 422: только непустые списки строк. */
function fieldMessages(errors: Record<string, unknown>): Record<string, string[]> {
  const out: Record<string, string[]> = {};
  for (const [k, v] of Object.entries(errors)) {
    const list = Array.isArray(v) ? v.filter((m): m is string => typeof m === 'string' && m !== '') : [];
    if (list.length) out[k] = list;
  }
  return out;
}

/** Отправка заявки. Никогда не отклоняется: сеть, таймаут, чужой ответ — { ok: false }. */
export async function submitLead(
  api: string,
  payload: Record<string, unknown>,
  opts: { fetchImpl?: typeof fetch; timeoutMs?: number } = {},
): Promise<LeadResult> {
  const ctrl = new AbortController();
  let timer: ReturnType<typeof setTimeout> | undefined;
  const timeout = new Promise<LeadResult>((resolve) => {
    timer = setTimeout(() => {
      ctrl.abort();
      resolve({ ok: false });
    }, opts.timeoutMs ?? 10_000);
  });
  const request = (async (): Promise<LeadResult> => {
    const res = await (opts.fetchImpl ?? fetch)(`${api.replace(/\/+$/, '')}/api/v1/leads`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify(payload),
      signal: ctrl.signal,
    });
    if (res.status === 201) {
      const json: unknown = await res.json();
      const n = isObj(json) ? json.number : null;
      return typeof n === 'number' && Number.isSafeInteger(n) && n > 0 ? { ok: true, number: n } : { ok: false };
    }
    if (res.status === 422) {
      const json: unknown = await res.json();
      return isObj(json) && isObj(json.errors) ? { ok: false, fields: fieldMessages(json.errors) } : { ok: false };
    }
    return { ok: false };
  })().catch((): LeadResult => ({ ok: false }));
  try {
    return await Promise.race([request, timeout]);
  } finally {
    clearTimeout(timer);
  }
}

// ——— окно ———

const TJ = '+992';
const INTL = /^\s*(\+|00)/;
/** Поле сервера → поле окна. */
const FIELD_INPUT: Record<string, string> = { name: 'lead-name', phone: 'lead-phone', comment: 'lead-comment', visit_at: 'lead-visit' };

const pad = (n: number) => String(n).padStart(2, '0');
/** Сейчас по Душанбе (UTC+5) в формате datetime-local: показ назначается по времени отдела продаж. */
function dushanbeNow(): string {
  const d = new Date(Date.now() + 5 * 3_600_000);
  return `${d.getUTCFullYear()}-${pad(d.getUTCMonth() + 1)}-${pad(d.getUTCDate())}T${pad(d.getUTCHours())}:${pad(d.getUTCMinutes())}`;
}
/** «2026-12-20T15:00» → «20.12.2026 15:00». */
const visitText = (v: string) => `${v.slice(8, 10)}.${v.slice(5, 7)}.${v.slice(0, 4)} ${v.slice(11, 16)}`;

/** Что не так с номером в поле; пустая строка — номер годится. */
export function phoneError(code: string, value: string): string {
  if (!value.trim()) return 'Укажите номер телефона';
  if (fullPhone(code, value)) return '';
  if (code !== TJ) return 'Проверьте номер телефона';
  const d = value.replace(/\D+/g, '');
  // 11 цифр с 7 или 8 в начале — российский или казахский номер при выбранном +992
  return d.length === 11 && /^[78]/.test(d) ? 'Похоже на номер России или Казахстана — выберите код +7' : 'Проверьте номер: 9 цифр, например 93 123 45 67';
}

function contextOf(el: HTMLElement): LeadContext {
  const d = el.dataset;
  const type = (d.lead && Object.prototype.hasOwnProperty.call(LEAD_TITLES, d.lead) ? d.lead : 'callback') as LeadType;
  return { type, unitCode: d.unit || undefined, layout: d.layout || undefined, floor: d.floor || undefined, note: d.note || undefined };
}

function attribution(): Attribution {
  try {
    return readAttribution(Date.now(), localStorage);
  } catch {
    return { utm: {}, referrer: '' };
  }
}

function counterIds(): { ym_uid?: string; ga_cid?: string } {
  try {
    return analyticsIds(document.cookie);
  } catch {
    return {};
  }
}

/** Подключает окно #lead к кнопкам [data-lead] (data-lead — тип, data-unit, data-layout, data-floor, data-note). */
export function initLeadForms(api: string): void {
  const dlg = document.getElementById('lead') as HTMLDialogElement | null;
  if (!dlg) return;
  const q = <T extends Element>(sel: string) => dlg.querySelector<T>(sel)!;
  const form = q<HTMLFormElement>('[data-lead-form]');
  const titleEl = q<HTMLElement>('[data-lead-title]');
  const noteEl = q<HTMLElement>('[data-lead-note]');
  const nameIn = q<HTMLInputElement>('#lead-name');
  const codeSel = q<HTMLSelectElement>('#lead-code');
  const codeShown = q<HTMLElement>('[data-lead-code]');
  const phoneIn = q<HTMLInputElement>('#lead-phone');
  const commentIn = q<HTMLTextAreaElement>('#lead-comment');
  const visitRow = q<HTMLElement>('[data-lead-visit]');
  const visitIn = q<HTMLInputElement>('#lead-visit');
  const trap = q<HTMLInputElement>('#lead-website');
  const submitBtn = q<HTMLButtonElement>('[data-lead-submit]');
  const submitText = q<HTMLElement>('[data-lead-submit-text]');
  const fail = q<HTMLElement>('[data-lead-fail]');
  const failWa = q<HTMLButtonElement>('[data-lead-wa]');
  const done = q<HTMLElement>('[data-lead-done]');
  const doneText = q<HTMLElement>('[data-lead-done-text]');
  const doneNumber = q<HTMLElement>('[data-lead-number]');
  const doneClose = q<HTMLButtonElement>('[data-lead-done-close]');

  let ctx: LeadContext = { type: 'callback' };
  let pending = false;
  let showingDone = false;
  let opener: HTMLElement | null = null;
  // Текст для WhatsApp хранится только здесь: ни в адресе, ни в атрибутах — счётчики и вебвизор его не увидят
  let waText: string | null = null;

  const errEl = (inputId: string) => dlg.querySelector<HTMLElement>(`#${inputId}-err`);
  const setError = (inputId: string, msg: string) => {
    const input = dlg.querySelector<HTMLElement>(`#${inputId}`);
    const el = errEl(inputId);
    if (el) el.textContent = msg;
    input?.setAttribute('aria-invalid', String(Boolean(msg)));
    input?.closest('.lf__f')?.classList.toggle('is-bad', Boolean(msg));
  };
  const clearErrors = () => Object.values(FIELD_INPUT).forEach((id) => setError(id, ''));
  /** Показывает ошибки под полями и ставит курсор в первое; возвращает, нашлось ли поле хоть для одной. */
  const showErrors = (errs: Record<string, string>): boolean => {
    const shown = Object.entries(FIELD_INPUT).filter(([k, id]) => errs[k] && !(id === 'lead-visit' && visitRow.hidden));
    shown.forEach(([k, id]) => setError(id, errs[k]));
    if (shown.length) dlg.querySelector<HTMLElement>(`#${shown[0][1]}`)?.focus();
    return shown.length > 0;
  };

  const syncCode = () => {
    const tj = codeSel.value === TJ;
    codeShown.textContent = codeSel.value;
    phoneIn.placeholder = tj ? '93 123 45 67' : 'Номер телефона';
    if (!INTL.test(phoneIn.value)) phoneIn.value = formatLocal(codeSel.value, phoneIn.value);
  };
  /** Номер, введённый целиком с «+» или «00»: выбираем страну по коду, в поле остаётся номер без кода. */
  const resolveIntl = () => {
    const c = codeOf(phoneIn.value);
    if (!c) return;
    codeSel.value = c;
    syncCode();
    phoneIn.value = formatLocal(c, phoneIn.value);
  };
  /** Маска при вводе; курсор остаётся после той же цифры. */
  const mask = () => {
    const v = phoneIn.value;
    const caret = phoneIn.selectionStart ?? v.length;
    const before = v.slice(0, caret).replace(/\D+/g, '').length;
    const next = formatLocal(codeSel.value, v);
    if (next === v) return;
    phoneIn.value = next;
    let i = 0;
    for (let seen = 0; i < next.length && seen < before; i++) if (/\d/.test(next[i])) seen++;
    try {
      phoneIn.setSelectionRange(i, i);
    } catch {
      /* поле не в фокусе */
    }
  };

  const setPending = (on: boolean) => {
    pending = on;
    submitBtn.disabled = on;
    submitText.textContent = on ? 'Отправляем…' : 'Отправить';
    form.setAttribute('aria-busy', String(on));
  };
  /** После сбоя главная кнопка — WhatsApp, «Отправить ещё раз» остаётся запасной. */
  const setFail = (on: boolean) => {
    if (!on) waText = null;
    fail.hidden = !on;
    form.classList.toggle('is-failed', on);
    if (!pending) submitText.textContent = on ? 'Отправить ещё раз' : 'Отправить';
  };

  const showForm = () => {
    showingDone = false;
    done.hidden = true;
    form.hidden = false;
    setFail(false);
    clearErrors();
  };

  const paintContext = () => {
    titleEl.textContent = LEAD_TITLES[ctx.type];
    noteEl.textContent = ctx.note ?? '';
    noteEl.hidden = !ctx.note;
    const visit = ctx.type === 'visit';
    visitRow.hidden = !visit;
    visitIn.disabled = !visit;
    if (visit) visitIn.min = dushanbeNow();
    setFail(false);
    clearErrors();
  };

  const open = (next: LeadContext) => {
    // Пока заявка уходит или на экране «Отправлено», окно показывает их, а не новую форму
    if (!pending && !showingDone) {
      ctx = next;
      paintContext();
    }
    if (!dlg.open) dlg.showModal();
    (showingDone ? doneText : pending ? submitBtn : nameIn).focus();
  };

  // Кнопки могут меняться на лету (этаж, наличие) — читаем data-атрибуты в момент нажатия
  document.addEventListener('click', (e) => {
    const btn = e.target instanceof Element ? e.target.closest<HTMLElement>('[data-lead]') : null;
    if (!btn) return;
    e.preventDefault();
    const next = contextOf(btn);
    if (typeof dlg.showModal !== 'function') {
      // Старый браузер без <dialog> — сразу в WhatsApp
      location.href = waLink(`Здравствуйте! ${LEAD_TITLES[next.type]}${next.note ? `: ${next.note}` : ''}.`);
      return;
    }
    opener = btn;
    open(next);
  });

  q<HTMLButtonElement>('[data-lead-close]').addEventListener('click', () => dlg.close());
  doneClose.addEventListener('click', () => dlg.close());
  // Нажатие мимо окна закрывает его; выделение текста, начатое внутри, — нет
  let downOutside = false;
  dlg.addEventListener('pointerdown', (e) => (downOutside = e.target === dlg));
  dlg.addEventListener('click', (e) => {
    if (downOutside && e.target === dlg) dlg.close();
    downOutside = false;
  });
  dlg.addEventListener('close', () => {
    if (!pending && showingDone) showForm();
    if (opener && (!document.activeElement || document.activeElement === document.body)) opener.focus({ preventScroll: true });
  });

  codeSel.addEventListener('change', () => {
    syncCode();
    setError('lead-phone', '');
    phoneIn.focus();
  });
  phoneIn.addEventListener('input', (e) => {
    setError('lead-phone', '');
    if (INTL.test(phoneIn.value)) {
      if ((e as InputEvent).inputType === 'insertFromPaste') resolveIntl();
      return; // «+…» набирают целиком — разбираем при уходе из поля
    }
    mask();
  });
  phoneIn.addEventListener('blur', () => {
    if (INTL.test(phoneIn.value)) resolveIntl();
  });
  nameIn.addEventListener('input', () => setError('lead-name', ''));
  commentIn.addEventListener('input', () => setError('lead-comment', ''));
  visitIn.addEventListener('input', () => setError('lead-visit', ''));

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (pending) return;
    if (INTL.test(phoneIn.value)) resolveIntl();
    clearErrors();
    setFail(false);

    const sent = ctx;
    const code = codeSel.value;
    const name = nameIn.value.trim();
    const phone = fullPhone(code, phoneIn.value);
    const visitAt = sent.type === 'visit' ? visitIn.value : '';
    const errs: Record<string, string> = {};
    if (!name) errs.name = 'Укажите имя';
    const phoneMsg = phoneError(code, phoneIn.value);
    if (phoneMsg) errs.phone = phoneMsg;
    if (sent.type === 'visit') {
      if (!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/.test(visitAt)) errs.visit_at = 'Выберите день и время показа';
      else if (visitAt.slice(0, 16) < dushanbeNow()) errs.visit_at = 'Выберите время позже текущего';
    }
    if (Object.keys(errs).length) {
      showErrors(errs);
      return;
    }

    const fields: LeadFields = { name, phone: phone!, comment: commentIn.value, visitAt: visitAt.slice(0, 16), website: trap.value };
    setPending(true);
    const res = await submitLead(api, buildPayload(sent, fields, attribution(), counterIds(), location.pathname));
    setPending(false);

    if (res.ok) {
      waText = null;
      goal(`lead_${sent.type}`, sent.unitCode ? { unit: sent.unitCode } : undefined);
      form.reset();
      syncCode();
      doneNumber.textContent = String(res.number);
      showingDone = true;
      form.hidden = true;
      done.hidden = false;
      if (dlg.open) doneText.focus();
      return;
    }
    const errors = Object.fromEntries(Object.entries(res.fields ?? {}).map(([k, v]) => [k, v[0]]));
    if (showErrors(errors)) return;

    const shownPhone = `${code} ${formatLocal(code, phone!.slice(code.length))}`;
    const comment = [visitAt ? `Удобное время показа: ${visitText(visitAt)}.` : '', commentIn.value.trim()].filter(Boolean).join(' ');
    setFail(true);
    waText = leadWaText(sent, { name, phone: shownPhone, comment });
    if (dlg.open) failWa.focus();
  });

  failWa.addEventListener('click', () => {
    if (waText === null) return;
    const href = codeSalesHref(waLink(waText), opener ?? failWa);
    goal('wa_click');
    window.open(href, '_blank', 'noopener');
  });

  syncCode();
}
