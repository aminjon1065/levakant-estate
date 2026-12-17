// Общие помощники для скриптов страниц.
import { goal } from './analytics';
const root = document.documentElement;

/** Корень сайта и суффикс страниц. На обычном хостинге это «/» и пусто; в превью — относительные пути. */
export const BASE = root.dataset.base || '/';
const IDX = root.dataset.index || '';

/** Адрес внутренней страницы: page('etazh/', '#f=5'). */
export const page = (path: string, query = '') => BASE + path + IDX + query;

export const fmt = (n: number) => Math.round(n).toLocaleString('ru-RU');

export const wa = (text: string) => `https://wa.me/${root.dataset.wa || ''}?text=${encodeURIComponent(text)}`;

/** Параметр из адреса. Состояние страниц хранится после «#»: /etazh/#f=5 — так ссылка работает на любом хостинге. */
export const param = (name: string) => {
  try {
    const fromHash = new URLSearchParams(location.hash.replace(/^#/, '')).get(name);
    return fromHash ?? new URLSearchParams(location.search).get(name);
  } catch {
    return null;
  }
};

// ——— Семейный выбор: список «планировка@этаж» (например b8029@5) хранится в браузере покупателя ———
const KEY = 'lv:fav';

export function favs(): string[] {
  try {
    const v = JSON.parse(localStorage.getItem(KEY) || '[]');
    return Array.isArray(v) ? v.filter((x) => typeof x === 'string') : [];
  } catch {
    return [];
  }
}

export function setFavs(ids: string[]) {
  try {
    localStorage.setItem(KEY, JSON.stringify(ids));
  } catch {
    /* хранилище может быть недоступно — тогда выбор живёт до перезагрузки */
  }
  paintFavCount(ids.length);
}

/** Добавляет или убирает планировку; возвращает true, если она теперь в списке. */
export function toggleFav(id: string): boolean {
  const list = favs();
  const i = list.indexOf(id);
  if (i >= 0) list.splice(i, 1);
  else list.push(id);
  setFavs(list);
  if (i < 0) goal('fav_add');
  return i < 0;
}

export function paintFavCount(n = favs().length) {
  document.querySelectorAll('[data-fav-count]').forEach((el) => {
    el.textContent = String(n);
  });
}
