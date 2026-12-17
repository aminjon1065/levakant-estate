# Retan Plaza — сайт дома и система продаж

Жилой дом на ул. Н. Абдуллоева в Леваканте (застройщик — Retan Group). В репозитории две независимые части: сайт для покупателей и сервер отдела продаж.

Этап 2 системы продаж готов: заявки с сайта и из WhatsApp, клиенты, брони, оформление продажи, «Задачи на сегодня», уведомления в Telegram. Памятка для менеджеров — [`docs/manager-guide.md`](docs/manager-guide.md).

| Папка | Что | Подробно |
| --- | --- | --- |
| `frontend/` | сайт для покупателей: Astro, статический HTML, план этажей, квартиры, 3D, «Семейный выбор» | [`frontend/README.md`](frontend/README.md) |
| `backend/` | система продаж: Laravel + Filament — шахматка, цены и рассрочка, заявки, клиенты, брони, сделки, Telegram, пользователи и роли, журнал, API для сайта, резервные копии | [`backend/README.md`](backend/README.md) |
| `docs/` | памятка менеджера, описание системы продаж и план работ | [`docs/manager-guide.md`](docs/manager-guide.md), `docs/superpowers/` |
| `brag-output/` | рекламные ролики: планы и исходники | `brag-output/README.md` |
| `start.command` | запуск сайта на Mac двойным щелчком | — |

## Как части связаны

- Сайт берёт живое наличие, цены и условия рассрочки у сервера (`GET /api/v1/inventory`) и отправляет ему заявки из форм (`POST /api/v1/leads`). Адрес сервера — `PUBLIC_CRM_API` в `frontend/.env` (шаблон — `frontend/.env.example`). Без него форм нет, все кнопки ведут в WhatsApp, а цены берутся из `frontend/src/lib/site.ts`. Если сервер не отвечает, цены тоже берутся оттуда.
- Сервер пускает к API только адреса сайта из `SITE_ORIGINS` в `backend/.env`.
- Список помещений для сервера выгружается из данных сайта: в `frontend/` — `npm run units` (пишет `backend/database/data/units.json`), затем в `backend/` — `php artisan units:import`.

## Быстрый запуск

```bash
cd frontend && npm install && npm run dev        # сайт: http://localhost:4321
```

Сервер запускается через lerd с MySQL — по шагам из раздела «Запуск локально (lerd)» в `backend/README.md`.

Развёртываются части отдельно: сайт — готовой папкой `frontend/dist/` на хостинг, сервер — на поддомен (`crm.<домен>`) по шагам из `backend/README.md`.
