// Телефон в форме заявки: код страны выбирается списком, номер вводится без кода.
// Правило то же, что у сервера (App\Support\Phone): «+» и 8–15 цифр, у Таджикистана — +992 и ровно 9 цифр.

export const COUNTRY_CODES: { code: string; label: string }[] = [
  { code: '+992', label: 'Таджикистан' },
  { code: '+7', label: 'Россия, Казахстан' },
  { code: '+998', label: 'Узбекистан' },
  { code: '+996', label: 'Кыргызстан' },
  { code: '+993', label: 'Туркменистан' },
  { code: '+90', label: 'Турция' },
  { code: '+971', label: 'ОАЭ' },
  { code: '+82', label: 'Корея' },
  { code: '+1', label: 'США, Канада' },
  { code: '+44', label: 'Великобритания' },
  { code: '+49', label: 'Германия' },
];

const TJ = '992';
const digitsOf = (s: string) => s.replace(/\D+/g, '');

const INTL = /^\s*(\+|00)/;

/** Цифры номера без кода страны. Номер, вставленный целиком («+992 93…», «00992…», «992931234567»), теряет код. */
function local(cc: string, input: string): string {
  let d = digitsOf(input);
  if (INTL.test(input)) {
    d = d.replace(/^00/, '');
    if (d.startsWith(cc)) d = d.slice(cc.length);
  } else if (cc === TJ && d.length === 12 && d.startsWith(TJ)) {
    d = d.slice(TJ.length);
  }
  return d;
}

/** Код страны из номера, вставленного целиком: «+7 916…» → «+7»; без «+» или «00» в начале — null. */
export function codeOf(input: string): string | null {
  if (!INTL.test(input)) return null;
  const d = digitsOf(input).replace(/^00/, '');
  const hit = COUNTRY_CODES.filter((c) => d.startsWith(c.code.slice(1))).sort((a, b) => b.code.length - a.code.length)[0];
  return hit ? hit.code : null;
}

/**
 * Номер для поля ввода: +992 — «93 123 45 67», остальные — только цифры.
 * Цифры не отбрасываются никогда: если для +992 их больше 9, они показываются подряд без маски —
 * fullPhone такой номер не примет, и покупатель увидит подсказку, а не чужой номер.
 */
export function formatLocal(code: string, input: string): string {
  const cc = digitsOf(code);
  const d = local(cc, input);
  if (cc !== TJ || d.length > 9) return d;
  return [d.slice(0, 2), d.slice(2, 5), d.slice(5, 7), d.slice(7, 9)].filter(Boolean).join(' ');
}

/** Полный номер «+992931234567» или null, если сервер его не примет. */
export function fullPhone(code: string, input: string): string | null {
  if (!/^\+\d{1,3}$/.test(code)) return null;
  const cc = code.slice(1);
  // Номер с другим кодом страны («+380…» при выбранном +7) — не этот номер
  if (INTL.test(input) && !digitsOf(input).replace(/^00/, '').startsWith(cc)) return null;
  let d = local(cc, input);
  if (cc === TJ) return d.length === 9 ? code + d : null;
  // Привычные префиксы внутри страны: «0» (07911…, 0532…) и «8» у +7 (8 916…) — в международном номере их нет
  d = d.replace(/^0+/, '');
  if (cc === '7' && d.length === 11 && /^[78]/.test(d)) d = d.slice(1);
  const total = cc.length + d.length;
  return d.length >= 6 && d.length <= 13 && total >= 8 && total <= 15 ? code + d : null;
}
