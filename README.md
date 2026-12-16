# Retan Plaza — сайт дома и система продаж

Жилой дом на ул. Н. Абдуллоева в Леваканте (застройщик — Retan Group). В репозитории две независимые части: сайт для покупателей и сервер отдела продаж.

| Папка | Что | Подробно |
| --- | --- | --- |
| `frontend/` | сайт для покупателей: Astro, статический HTML, план этажей, квартиры, 3D, «Семейный выбор» | [`frontend/README.md`](frontend/README.md) |
| `backend/` | система продаж: Laravel + Filament — шахматка, цены и рассрочка, пользователи и роли, журнал, API наличия, резервные копии | [`backend/README.md`](backend/README.md) |
| `docs/` | описание системы продаж и план работ | `docs/superpowers/` |
| `brag-output/` | рекламные ролики: планы и исходники | `brag-output/README.md` |
| `start.command` | запуск сайта на Mac двойным щелчком | — |

## Как части связаны

- Сайт берёт живое наличие, цены и условия рассрочки у сервера: `GET /api/v1/inventory`. Адрес сервера — `PUBLIC_CRM_API` в `frontend/.env` (шаблон — `frontend/.env.example`). Без него или если сервер не отвечает, сайт показывает цены из `frontend/src/lib/site.ts`.
- Сервер пускает к API только адреса сайта из `SITE_ORIGINS` в `backend/.env`.
- Список помещений для сервера выгружается из данных сайта: в `frontend/` — `npm run units` (пишет `backend/database/data/units.json`), затем в `backend/` — `php artisan units:import`.

## Быстрый запуск

```bash
cd frontend && npm install && npm run dev        # сайт: http://localhost:4321
```

Сервер запускается через lerd с MySQL — по шагам из раздела «Запуск локально (lerd)» в `backend/README.md`.

Развёртываются части отдельно: сайт — готовой папкой `frontend/dist/` на хостинг, сервер — на поддомен (`crm.<домен>`) по шагам из `backend/README.md`.
