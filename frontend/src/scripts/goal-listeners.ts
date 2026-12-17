// Слушатель кликов для целей. Подключается из Base.astro только когда задан номер счётчика.
import { goal } from './analytics';
import { isSalesWaLink } from './wa-track';

let installed = false;

/** Один делегированный слушатель кликов (фаза захвата): ссылки на WhatsApp отдела продаж, телефон, фото комнат. */
export function installGoalListeners(): void {
  if (installed) return;
  installed = true;
  document.addEventListener(
    'click',
    (e) => {
      try {
        const t = e.target;
        if (!(t instanceof Element)) return;
        const a = t.closest('a[href]');
        if (a instanceof HTMLAnchorElement) {
          if (isSalesWaLink(a)) goal('wa_click');
          else if ((a.getAttribute('href') ?? '').startsWith('tel:')) goal('phone_click');
        }
        if (t.closest('[data-tour-open]')) goal('tour_open');
      } catch {
        /* учёт не должен мешать переходу */
      }
    },
    true,
  );
}
