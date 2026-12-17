// Цели Яндекс Метрики и GA4. Ничего не бросает и ничего не делает, пока счётчики не подключены.
// В цели не попадает то, что вводит покупатель: имя, телефон, комментарий.

export type GoalName =
  | 'lead_callback'
  | 'lead_visit'
  | 'lead_booking'
  | 'lead_prices'
  | 'lead_commercial'
  | 'wa_click'
  | 'phone_click'
  | 'model_open'
  | 'tour_open'
  | 'fav_add';

type Counter = (...args: unknown[]) => unknown;

export function goal(name: GoalName, params?: Record<string, string>): void {
  try {
    const w = window as unknown as { ym?: unknown; gtag?: unknown };
    const id = Number(document.documentElement.dataset.ym);
    if (typeof w.ym === 'function' && document.documentElement.dataset.ym && Number.isFinite(id)) {
      try {
        (w.ym as Counter)(id, 'reachGoal', name, params);
      } catch {
        /* счётчик не должен мешать сайту */
      }
    }
    if (typeof w.gtag === 'function') {
      try {
        (w.gtag as Counter)('event', name, params);
      } catch {
        /* то же */
      }
    }
  } catch {
    /* то же */
  }
}
