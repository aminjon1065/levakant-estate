// Единое место для названия, контактов и условий продажи.
// Всё, что здесь меняется, меняется на всём сайте.

export const SITE = {
  name: 'Retan Plaza',
  wordmark: 'RETAN',
  city: 'Левакант',
  address: 'ул. Н. Абдуллоева, г. Левакант, Хатлонская область, Республика Таджикистан',
  developer: 'Retan Group',
  project: 'ООО «Архитектура и Дизайн», Душанбе, 2026',
  handover: 'IV кв. 2028',
  // Номер из материалов проекта (бриф ролика). Подтвердить перед запуском.
  phone: '+992 93 578 5555',
  whatsapp: '992935785555',
  hours: 'пн–сб, 9:00–18:00',
};

/** Номера счётчиков. Пусто — счётчик не подключается и на страницах его кода нет. */
export const ANALYTICS = { metrika: '', ga4: '' };

/** Цена за м² по плану этажа, сомони. */
export const PRICE_PER_M2 = { typ: 5500, f9: 5800, ph: 6200 } as const;

/** Рассрочка от застройщика. */
export const INSTALLMENT = {
  downMin: 30, // минимальный первый взнос, %
  months: [6, 12, 18, 24],
  fullPayDiscount: 5, // скидка при оплате сразу, %
};

/** Срок брони по умолчанию, дней (живое значение приходит из API наличия). */
export const BOOKING_DAYS = 7;

export const waLink = (text: string) =>
  `https://wa.me/${SITE.whatsapp}?text=${encodeURIComponent(text)}`;
