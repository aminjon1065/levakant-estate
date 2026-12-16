# Retan CRM — сервер продаж Retan Plaza

Laravel 13 + Filament 5: админка продаж (шахматка, цены, рассрочка, пользователи, журнал) и открытый API наличия для сайта. Сайт (Astro, статический) лежит в корне репозитория и читает `GET /api/v1/inventory`. Описание системы и решения — `../docs/superpowers/specs/2026-12-16-sales-system-design.md`.

Минимальные версии: PHP 8.3 (локально стоит 8.5, но код и зависимости должны работать на 8.3: не используйте синтаксис и функции только для 8.4+), MySQL 8. В `composer.json` PHP закреплён как `8.3.0` (`config.platform`), поэтому `composer` подбирает пакеты, которые работают на 8.3.

## Запуск локально (lerd)

Нужен [lerd](https://github.com/geodro/lerd) с сервисом `mysql` (в нём базы `retan_crm` и `retan_crm_testing`). Команды PHP и Composer запускайте в `backend/` — шимы lerd сами идут в контейнер.

```bash
cd backend
composer install
cp .env.example .env            # в .env поставьте APP_ENV=local и APP_DEBUG=true (шаблон рассчитан на сервер)
php artisan key:generate
php artisan migrate
php artisan db:seed --class=ProjectSeeder
php artisan units:import        # 18 планировок × этажи → помещения из database/data/units.json
php artisan crm:user you@example.com --role=director   # спросит пароль
php artisan test                # весь набор тестов (на MySQL, не на SQLite)
```

Шаблон `.env.example` по умолчанию боевой (`APP_ENV=production`, `APP_DEBUG=false`), чтобы забытая правка не открыла посетителям ошибки. Для разработки замените на `local` и `true`: только в режиме `local` работает демо-наполнение. Тесты от `APP_ENV` в `.env` не зависят (`phpunit.xml` ставит `testing`).

Адрес сайта lerd — в `APP_URL` файла `.env`; админка — `/admin`. Чтобы сайт показывал живое наличие, в `.env` сайта (`frontend/.env`) укажите `PUBLIC_CRM_API=<APP_URL>` (см. `frontend/README.md`).

`database/data/units.json` собирается из данных сайта командой `npm run units` в папке `frontend/`; после правки планировок пересоберите файл и снова запустите `php artisan units:import`.

## Роли

- **Руководитель (`director`)** — всё: шахматка и список помещений, смена статусов, цены, ставки за м² по этажам и условия рассрочки («Цены и условия»), массовое изменение цен, журнал действий, пользователи. Единственная роль, которая меняет цены и статусы. Двухфакторный вход обязателен: при первом входе руководителя приложение направляет в профиль, где нужно подключить приложение-аутентификатор (и сохранить коды восстановления); пока это не сделано, остальная админка недоступна.
- **Менеджер (`manager`)** — смотрит шахматку и помещения, но ничего не меняет (в этапе 1; заявки и брони появятся в этапе 2). Журнал, цены и настройки рассрочки ему недоступны.
- **Администратор (`admin`)** — только пользователи (создание, изменение, удаление). К продажам доступа нет: после входа его перенаправляют в раздел «Пользователи».

## Развёртывание на Hostinger

Hostinger не держит постоянных процессов, поэтому очередь разбирается задачей планировщика раз в минуту, а планировщик запускает cron.

### 1. Подготовка

1. Создайте поддомен для админки, например `crm.<домен>`, и укажите его корнем папку **`backend/public`** (а не корень репозитория). Если Hostinger разрешает корнем поддомена только папку внутри `public_html`, используйте запасной вариант — см. «Если корень поддомена нельзя выбрать» ниже.
2. В панели Hostinger выберите PHP не ниже **8.3** (Дополнительно → Конфигурация PHP). Расширения (по `composer check-platform-reqs --no-dev`): `ctype`, `dom`, `fileinfo`, `filter`, `hash`, `iconv`, `intl`, `json`, `libxml`, `mbstring`, `openssl`, `pcre`, `session`, `tokenizer`, `xmlreader`, `zip` (нужно резервным копиям), плюс `pdo_mysql` для базы.
3. Создайте базу MySQL и пользователя. Из приложения база доступна по **`127.0.0.1:3306`** (адрес вида `srvNNNN.hstgr.io` нужен только для подключений снаружи).
4. Выложите репозиторий на сервер (по SSH `git clone` в папку выше `public_html`, либо через Git в панели) и войдите по SSH.

#### Если корень поддомена нельзя выбрать

Репозиторий лежит выше `public_html` (например `~/retan/backend`), а поддомен смотрит в `~/domains/<домен>/public_html/crm` (папка поддомена). Сделайте так, чтобы эта папка вела на `backend/public`:

```bash
cd ~/domains/<домен>/public_html
rmdir crm 2>/dev/null; ln -s ~/retan/backend/public crm     # символическая ссылка
```

Либо задайте поддомену корнем `backend/public` напрямую, если панель позволяет (Сайты → Поддомены → Папка). Проверка: `https://crm.<домен>/admin` показывает форму входа, `https://crm.<домен>/.env` и `https://crm.<домен>/composer.json` отвечают 404, а `https://crm.<домен>/api/v1/inventory` отдаёт JSON. Если `.env` открывается, поддомен смотрит не туда: исправьте до запуска. Если ссылка не работает (сервер не следует по ссылкам), оставьте копию `backend/public` в `public_html/crm` и в её `index.php` исправьте два пути (`../vendor/autoload.php` и `../bootstrap/app.php`) на путь к `backend`.

### 2. Проверка совместимости

Перед установкой (и после каждого обновления зависимостей):

```bash
cd ~/<путь>/backend
php -v                           # должна быть версия 8.3 или новее
composer check-platform-reqs --no-dev   # все строки должны быть success
```

Резервной копии нужны программа `mysqldump` и разрешённые в PHP `proc_open` и `exec`. Проверьте: `which mysqldump` (должен быть путь) и `php -r "echo function_exists('proc_open') ? 'ok' : 'disabled';"` (в панели Hostinger функции не должны быть в списке `disable_functions`). Если `mysqldump` не найден в PATH, найдите его (`ls /usr/bin | grep -i dump`, `find / -name 'mysqldump*' 2>/dev/null`) и задайте папку в `.env`: `DB_DUMP_BINARY_PATH=/usr/bin`. Если программы нет совсем или `proc_open` отключён, напишите в поддержку Hostinger.

Если в SSH `php -v` показывает старую версию, а в панели выбрана 8.3, вызывайте PHP по полному пути. Найти его: `ls /opt/alt/` (папки вида `php83`) и `which -a php`; обычно это `/opt/alt/php83/usr/bin/php`. Тогда все команды ниже — `/opt/alt/php83/usr/bin/php artisan …`, и в cron — тот же путь.

### 3. Установка

```bash
composer install --no-dev --optimize-autoloader
cp .env.example .env            # шаблон уже боевой: APP_ENV=production, APP_DEBUG=false — не меняйте
php artisan key:generate
```

Откройте `.env` и заполните (подсказки — в комментариях `.env.example`):

| Ключ | Что |
| --- | --- |
| `APP_ENV=production`, `APP_DEBUG=false` | рабочий режим, ошибки посетителям не показываются |
| `APP_KEY` | создаёт `key:generate`; **сохраните копию отдельно** — без него не расшифровать данные, закрытые ключом приложения (в том числе секреты двухфакторного входа) |
| `APP_URL=https://crm.<домен>` | адрес админки |
| `SESSION_SECURE_COOKIE=true` | cookie входа только по https |
| `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | база MySQL |
| `SITE_URL` | адрес сайта, например `https://retanplaza.tj` |
| `SITE_ORIGINS` | адреса сайта, которым разрешено читать API (CORS), через запятую: `https://retanplaza.tj,https://www.retanplaza.tj` |
| `CRM_PROJECT=retan-plaza` | проект (дом) в базе |
| `BACKUP_DISKS` | диски резервных копий через запятую (по умолчанию `local`) |
| `BACKUP_ARCHIVE_PASSWORD`, `BACKUP_NOTIFY_EMAIL` | пароль архива и почта для уведомлений о копиях (см. ниже) |
| `TRUSTED_PROXIES` | пусто, пока перед сервером нет своего прокси/CDN |
| `MAIL_*` | SMTP почты домена — нужен для уведомлений о копиях |

Дальше:

```bash
php artisan migrate --force
php artisan db:seed --class=ProjectSeeder --force
php artisan units:import
php artisan crm:user <почта> --role=director     # спросит пароль
php artisan storage:link                         # планы лотов из storage/app/public доступны по /storage
php artisan optimize
```

`ProjectSeeder` и `units:import` можно запускать повторно, они не затирают правки руководителя: проект, ставки за м² и условия рассрочки создаются только если их нет, а импорт обновляет лишь размеры и расположение квартир (площадь, планировку, сторону, позицию), но не цены, статусы и новые поля. Команда `units:import` в конце печатает отчёт (создано, обновлено, без изменений, пропавшие из файла).

**Первый вход руководителя:** откройте `https://crm.<домен>/admin`, войдите созданными почтой и паролем — система потребует настроить двухфакторный вход (приложение-аутентификатор: Google Authenticator, Authy и т. п.). Сохраните коды восстановления.

### 4. Cron (планировщик и очередь)

В панели Hostinger: Дополнительно → Cron-задачи → добавить задачу «каждую минуту» с командой:

```
* * * * * cd ~/<путь-до-репозитория>/backend && php artisan schedule:run >> /dev/null 2>&1
```

Если нужен полный путь к PHP (см. шаг 2), замените `php` на `/opt/alt/php83/usr/bin/php`. Путь к домашней папке проверьте командой `pwd` в SSH (например `/home/u123456789/domains/<домен>/…`) и подставьте вместо `~/<путь…>`.

Планировщик (`routes/console.php`, время — `Asia/Dushanbe`) выполняет:

| Когда | Что |
| --- | --- |
| каждую минуту | `queue:work --stop-when-empty --max-time=50` — разобрать очередь (`database`), без наложения запусков (блокировка живёт 5 минут, чтобы оборванный процесс не остановил очередь надолго) |
| 03:00 | `backup:run` — резервная копия |
| 03:30 | `backup:clean` — очистка копий по правилам хранения (см. «Резервные копии») |
| 09:00 | `backup:monitor` — проверка, что свежая копия есть; иначе письмо на `BACKUP_NOTIFY_EMAIL` |

`activitylog:clean` в расписании **нет и не должно быть**: журнал действий хранится всегда. Чтобы случайный запуск этой команды вручную ничего не стёр, в `config/activitylog.php` стоит `delete_records_older_than_days = 36500` (100 лет).

### 5. Обновление

```bash
cd ~/<путь>/backend
git pull
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan optimize
```

Если менялись планировки на сайте: в папке `frontend/` — `npm run units`, закоммитьте `backend/database/data/units.json`, на сервере после `git pull` — `php artisan units:import`.

После смены `.env` выполните `php artisan optimize:clear && php artisan optimize` (кэш конфигурации хранит старые значения).

## Резервные копии

Копия — один zip: дамп базы и папка `storage/app/public` (планы лотов). Код хранится в git, `.env` в копию не попадает (храните его отдельно). Копия создаётся в 03:00, очистка идёт в 03:30 (`backup.cleanup` в `config/backup.php`). Хранение: все копии — 30 дней; после этого остаётся по одной копии в день ещё 16 дней, затем по одной в неделю 8 недель, по одной в месяц 4 месяца и по одной в год 2 года. Дополнительно общий размер копий на диске ограничен 5000 МБ: если он превышен, удаляются самые старые копии. Проверка свежести (`backup:monitor`) идёт каждый день в 09:00; если копии нет или она старше суток, письмо уходит на `BACKUP_NOTIFY_EMAIL` (пока адрес пуст, оповещений нет, поэтому задайте его до запуска).

- Куда: диски из `BACKUP_DISKS` (через запятую). `local` — это `storage/app/private/Retan CRM/`; из интернета он недоступен (корень сайта — только `backend/public`). Копия на том же сервере не спасает от потери сервера, поэтому добавьте второй диск вне него: S3-совместимое хранилище (диск `s3` в `config/filesystems.php`, ключи `AWS_*` в `.env`), пример `BACKUP_DISKS=local,s3`.
- Копия вне сервера (S3-совместимое хранилище: AWS S3, Backblaze B2, Cloudflare R2, Wasabi и др.; драйвер `league/flysystem-aws-s3-v3` уже установлен). Создайте бакет и ключ доступа с правом записи и чтения только в этот бакет, затем в `.env`: `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`, для не-AWS провайдеров ещё `AWS_ENDPOINT` (адрес из панели провайдера, с `https://`) и при необходимости `AWS_USE_PATH_STYLE_ENDPOINT=true`, и `BACKUP_DISKS=local,s3`. Проверка при развёртывании: `php artisan config:clear && php artisan backup:run --only-to-disk=s3`, затем `php artisan backup:list` — в списке должен появиться диск `s3` со свежей копией (и файл виден в бакете).
- Шифрование: задайте `BACKUP_ARCHIVE_PASSWORD` — архив будет зашифрован (AES-256). Храните пароль отдельно от сервера: потерянный пароль означает недоступную копию. Начиная с этапа 2 в копии будут данные клиентов, поэтому пароль стоит задать до запуска.
- Уведомления: письмо об успехе или ошибке уходит на `BACKUP_NOTIFY_EMAIL` (нужны рабочие `MAIL_*`). Пока адрес пуст, письма не отправляются.
- Вручную: `php artisan backup:run` (только база — `--only-db`), список — `php artisan backup:list`, проверка и очистка — `php artisan backup:monitor`, `php artisan backup:clean`.

### Как восстановить из копии

1. Скачайте нужный zip (из `storage/app/private/Retan CRM/` или с внешнего диска). Если задан `BACKUP_ARCHIVE_PASSWORD`, при распаковке понадобится пароль: `unzip -P '<пароль>' файл.zip -d restore/` (для AES-архива лучше 7-Zip: `7z x файл.zip`).
2. В распакованной папке: `db-dumps/mysql-<база>.sql` — дамп базы, `storage/app/public/...` (путь внутри архива зависит от места установки) — файлы планов.
3. Остановите приём изменений (`php artisan down`), затем: `mysql -h 127.0.0.1 -u <пользователь> -p <база> < db-dumps/mysql-<база>.sql`.
4. Скопируйте файлы обратно в `backend/storage/app/public/`, выполните `php artisan storage:link` (если ссылки ещё нет), `php artisan optimize:clear`, `php artisan up`.
5. Проверьте вход и шахматку. Если восстанавливаете на новом сервере — сначала шаги 2–3 развёртывания (без `ProjectSeeder` и `units:import`), `.env` перенесите с прежнего сервера (особенно `APP_KEY`).

## Telegram-бот

1. Создайте бота у @BotFather, впишите в `.env`: `TELEGRAM_BOT_TOKEN`, `TELEGRAM_BOT_USERNAME` (без @), `TELEGRAM_GROUP_CHAT_ID`, `TELEGRAM_WEBHOOK_SECRET` (любая длинная случайная строка).
2. Зарегистрируйте вебхук: `php artisan telegram:webhook`.
3. Руководитель и менеджер привязывают личный чат в админке: Telegram → Привязать.

## Журналы и диагностика

- Журнал приложения: `storage/logs/laravel.log` (при `LOG_STACK=single`); ошибки сервера смотрите там. Уровень — `LOG_LEVEL`.
- Журнал действий пользователей (смена цен, статусов, пользователей) — в админке, раздел «Журнал изменений» (только руководитель).
- Очередь: ошибки заданий — таблица `failed_jobs`, `php artisan queue:failed`.
- Журналы веб-сервера — в панели Hostinger (Сайты → Журналы).
- Проверка работы: `https://crm.<домен>/up` отвечает 200; `php artisan schedule:list` показывает расписание.

## Настройка прокси

`TRUSTED_PROXIES` (читается из `.env` через `config/crm.php` при каждом запросе) — адреса прокси перед приложением (IP или сети через запятую либо `*`). По умолчанию пусто: приложение не доверяет заголовкам `X-Forwarded-*`, и посетитель не может подделать свой IP (от него зависит ограничение частоты запросов к API). Указывайте только адреса своих прокси или CDN.
