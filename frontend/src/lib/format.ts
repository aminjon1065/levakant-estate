/** 441595 → «441 595» (неразрывный пробел). */
export const fmt = (n: number) => Math.round(n).toLocaleString('ru-RU');

/** 80.29 → «80,29». */
export const area = (a: number) => a.toFixed(2).replace('.', ',');
