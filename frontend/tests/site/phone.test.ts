import { COUNTRY_CODES, codeOf, formatLocal, fullPhone } from '../../src/lib/phone';

it('builds full numbers for Tajikistan', () => {
  expect(fullPhone('+992', '93 123 45 67')).toBe('+992931234567');
  expect(fullPhone('+992', '93 123')).toBeNull();
  expect(formatLocal('+992', '931234567')).toBe('93 123 45 67');
});
it('builds full numbers for other countries', () => {
  expect(fullPhone('+7', '916 123-45-67')).toBe('+79161234567');
  expect(fullPhone('+971', '50 123 4567')).toBe('+971501234567');
  expect(fullPhone('+1', '12')).toBeNull();
});
it('needs 8–15 digits in total, as the server does', () => {
  expect(fullPhone('+1', '123456')).toBeNull(); // 6 местных, но всего 7
  expect(fullPhone('+44', '123456')).toBe('+44123456');
  expect(fullPhone('+49', '1234567890123')).toBe('+491234567890123'); // 15
  expect(fullPhone('+998', '1234567890123')).toBeNull(); // 16
  expect(fullPhone('+44', '12345678901234')).toBeNull(); // 14 местных
  expect(fullPhone('+992', '93 123 45 678')).toBeNull();
  expect(fullPhone('+992', '')).toBeNull();
  expect(fullPhone('992', '931234567')).toBeNull();
});
it('accepts a pasted international number and drops trunk prefixes', () => {
  expect(fullPhone('+992', '+992 93 123 45 67')).toBe('+992931234567');
  expect(fullPhone('+992', '992931234567')).toBe('+992931234567');
  expect(fullPhone('+992', '00992 93 123 45 67')).toBe('+992931234567');
  expect(fullPhone('+7', '+7 916 123 45 67')).toBe('+79161234567');
  expect(fullPhone('+7', '8 916 123-45-67')).toBe('+79161234567');
  expect(fullPhone('+7', '7 701 123 45 67')).toBe('+77011234567');
  expect(fullPhone('+44', '07911 123456')).toBe('+447911123456');
  expect(fullPhone('+7', '+380 50 123 4567')).toBeNull();
  expect(fullPhone('+992', '+7 916 123 45 67')).toBeNull();
});
it('masks as the buyer types', () => {
  expect(formatLocal('+992', '')).toBe('');
  expect(formatLocal('+992', '93')).toBe('93');
  expect(formatLocal('+992', '931')).toBe('93 1');
  expect(formatLocal('+992', '93 123 45 678')).toBe('9312345678'); // лишняя цифра не теряется
  expect(formatLocal('+992', '+992 93 123 45 67')).toBe('93 123 45 67');
  expect(formatLocal('+7', '916 123-45-67')).toBe('9161234567');
  expect(formatLocal('+7', '+7 (916) 123-45-67')).toBe('9161234567');
});
// Как в окне: маска применяется после каждого символа, затем номер собирается целиком
const typeInto = (code: string, text: string) => [...text].reduce((v, ch) => formatLocal(code, v + ch), '');
const digits = (s: string) => s.replace(/\D+/g, '');

it('never drops a digit the buyer typed or pasted', () => {
  for (const s of ['89161234567', '79161234567', '8 93 123 45 67', '93 123 45 678', '9161234567890123']) {
    expect(digits(formatLocal('+992', s))).toBe(digits(s));
    expect(digits(typeInto('+992', s))).toBe(digits(s));
    expect(fullPhone('+992', typeInto('+992', s))).toBeNull();
  }
  expect(formatLocal('+992', '89161234567')).toBe('89161234567');
  expect(fullPhone('+992', formatLocal('+992', '89161234567'))).toBeNull();
});
it('types a number character by character', () => {
  expect(typeInto('+992', '931234567')).toBe('93 123 45 67');
  expect(fullPhone('+992', typeInto('+992', '931234567'))).toBe('+992931234567');
  expect(fullPhone('+992', typeInto('+992', '8 93 123 45 67'))).toBeNull();
  // «992…» набран по цифре: код в начале узнаётся, когда набраны все 12 цифр
  expect(typeInto('+992', '992931234567')).toBe('93 123 45 67');
  expect(fullPhone('+992', typeInto('+992', '992931234567'))).toBe('+992931234567');
  expect(fullPhone('+7', typeInto('+7', '8 916 123-45-67'))).toBe('+79161234567');
});
it('keeps every digit when the country changes', () => {
  const tj = typeInto('+992', '931234567');
  expect(formatLocal('+7', tj)).toBe('931234567');
  expect(formatLocal('+992', formatLocal('+7', tj))).toBe('93 123 45 67');
  const ru = typeInto('+992', '89161234567');
  expect(digits(formatLocal('+7', ru))).toBe('89161234567');
  expect(fullPhone('+7', formatLocal('+7', ru))).toBe('+79161234567');
});
it('recognises the country of a pasted full number', () => {
  expect(codeOf('+7 916 123 45 67')).toBe('+7');
  expect(codeOf('+992931234567')).toBe('+992');
  expect(codeOf('00971 50 123 4567')).toBe('+971');
  expect(codeOf('+380 50 123 4567')).toBeNull();
  expect(codeOf('93 123 45 67')).toBeNull();
});
it('lists Tajikistan first', () => {
  expect(COUNTRY_CODES[0]).toEqual({ code: '+992', label: 'Таджикистан' });
  expect(COUNTRY_CODES.map((c) => c.code)).toEqual(['+992', '+7', '+998', '+996', '+993', '+90', '+971', '+82', '+1', '+44', '+49']);
  expect(COUNTRY_CODES.find((c) => c.code === '+7')?.label).toBe('Россия, Казахстан');
  expect(COUNTRY_CODES.find((c) => c.code === '+1')?.label).toBe('США, Канада');
});
