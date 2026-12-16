# Система продаж, этап 1: помещения, шахматка, цены, живое наличие — план реализации

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Сервер на Laravel + Filament в `backend/`, где руководитель ведёт 120 квартир и коммерческие лоты, ставки за м² и статусы, а менеджеры видят шахматку. Сайт Astro показывает живые статусы и цены из публичного API.

**Architecture:** Laravel 13 + Filament 5 + MySQL в папке `backend/` того же репозитория. Помещения импортируются из данных сайта (`levakant-data.json` → `backend/database/data/units.json`). Цена хранится в `units.price` и пересчитывается при любом изменении ставки, площади или своей цены. Публичный `GET /api/v1/inventory` отдаёт без персональных данных. Сайт остаётся статическим: модуль `src/scripts/inventory.ts` берёт данные в браузере, при сбое показывает данные сборки.

**Tech Stack:** PHP 8.3+ (локально 8.5 через lerd), Laravel 13.x, Filament 5.x, spatie/laravel-activitylog 5.x, spatie/laravel-backup, Pest, MySQL 8; Astro 7, TypeScript, Vitest.

**Spec:** `docs/superpowers/specs/2026-12-16-sales-system-design.md` (этап 1 из раздела «Этапы»). Этапы 2 и 3 получат свои планы после этого.

## Global Constraints

- Сервер — только в `backend/`; сайт остаётся в корне, `output: 'static'` в `astro.config.mjs` не меняется.
- `backend/composer.json`: `"php": "^8.3"` и `"config": {"platform": {"php": "8.3.0"}}` — Hostinger может не иметь PHP 8.5.
- Hostinger без постоянных процессов: очередь `database`, разбирается из планировщика (`queue:work --stop-when-empty`), cron `* * * * * php artisan schedule:run`.
- База — MySQL 8 (сервис lerd `mysql`), рабочая `retan_crm`, тестовая `retan_crm_testing`. Тесты гоняются на MySQL, не на SQLite.
- `config/app.php`: `locale` = `ru`, `fallback_locale` = `ru`, `timezone` = `Asia/Dushanbe`. Весь интерфейс админки — по-русски.
- Деньги — целые сомони (`unsignedBigInteger`), ставки — целые сомони за м², площади — `decimal(8,2)`. Округление — до целого, половина вверх (`round()` в PHP, `Math.round` в JS).
- Ключи этажей: `M, 9, 8, 7, 6, 5, 4, 3, 2, 1, B` (`B` — нижний уровень −1). Код помещения: `{ключ этажа}-{NN}`, NN — номер зоны на плане этажа по порядку в `levakant-data.json` (`P.typ`, `P.f9`, `P.ph`), с 01. Код не меняется никогда.
- Демо-ставки (квартиры): этажи 2–8 — 5500, 9 — 5800, M — 6200. Коммерция: ставки `null` → цена `null` («по запросу»), пока руководитель не задаст.
- Рассрочка по умолчанию: первый взнос 30 %, сроки `[6, 12, 18, 24]`, скидка при полной оплате 5 %; коэффициент террасы 0.
- Публичные статусы: `free`, `reserved`, `sold`, `unavailable`; `leased` отдаётся как `sold`.
- Секреты (база, будущий Telegram) — только в `backend/.env`, не в репозитории.
- Коммиты — от имени пользователя (настроенный git), без строки `Co-Authored-By`, сообщения по-русски, ветка `feature/sales-system`.
- Команды PHP/Composer запускаются в `backend/` через шимы lerd (`php`, `composer`); `php artisan test` — весь набор тестов сервера.

## Review Focus

1. **Сервер недоступен или отвечает медленно** — сайт за 5 секунд показывает всё по данным сборки, без пустых цен и сломанных карточек, с пометкой «Наличие уточняйте в отделе продаж». Тест: задача 13, `loadInventory` с зависшим `fetch`.
2. **В ответе API нет кода помещения** (не импортировано, опечатка) — помещение показывается со статусом `unknown`, а не «свободно». Тест: задача 13, `unit(inv, '9-99', …)`.
3. **Предпросмотр массового изменения устарел** (кто-то поменял ставку между предпросмотром и «Применить») — применение пересчитывает от текущих ставок в транзакции. Тест: задача 7.
4. **Повторный импорт после правок руководителя** или файл без какой-то квартиры — свои цены, статусы, номера сохраняются; квартиры, которых нет в файле, не удаляются, а попадают в отчёт. Тест: задача 5.
5. **Процент на этаже без ставки** (коммерция) — ставка остаётся `null`, ничего не падает; своя цена меняется, только если отмечено «включая свои цены». Тест: задача 7.

---

## Файлы

**Сервер (`backend/`, создаётся в задаче 1):**

| Файл | Отвечает за |
| --- | --- |
| `app/Enums/{UnitType,UnitStatus,DealType,Role}.php` | перечисления с русскими подписями |
| `app/Models/{Project,Floor,FloorRate,Unit,User}.php` | модели, журнал изменений |
| `app/Services/Pricing/PriceCalculator.php` | цена одного помещения |
| `app/Services/Pricing/Repricer.php` | пересчёт цен при смене ставки или коэффициента |
| `app/Services/Pricing/{BulkPriceChange,BulkPriceInput,BulkPricePreview}.php` | массовое изменение цен |
| `app/Services/Units/{UnitImporter,ImportReport}.php`, `app/Console/Commands/ImportUnits.php` | импорт помещений |
| `app/Services/Units/StatusChanger.php`, `app/Exceptions/StatusTransitionNotAllowed.php` | ручная смена статуса |
| `app/Services/Inventory/InventorySnapshot.php`, `app/Http/Controllers/Api/InventoryController.php` | публичный API |
| `app/Support/Money.php` | формат «441 595» |
| `app/Http/Middleware/EnsureDirectorHasMfa.php`, `app/Console/Commands/CreateUser.php` | доступ |
| `app/Policies/{UnitPolicy,UserPolicy}.php` | права по ролям |
| `app/Filament/Resources/{Units,Users}/…` | ресурсы админки |
| `app/Filament/Pages/{Chessboard,PricingSettings,BulkPricing}.php` + `resources/views/filament/pages/*.blade.php` | свои экраны |
| `database/seeders/{ProjectSeeder,DemoUsersSeeder,DatabaseSeeder}.php` | проект, этажи, ставки, демо-пользователи |
| `database/data/units.json` | генерируется сайтом (задача 4) |

**Сайт:**

| Файл | Отвечает за |
| --- | --- |
| `src/lib/units.ts` | `unitCode`, `PLAN_FLOORS`, `buildUnits` — одно правило кодов для сайта и сервера |
| `scripts/make-units.ts` | пишет `backend/database/data/units.json` |
| `src/scripts/inventory.ts` | загрузка API, кэш, запасные данные, подсчёты по этажу и планировке |
| `src/pages/etazh/index.astro`, `src/pages/kvartira/[id].astro`, `src/pages/index.astro`, `src/pages/semya/index.astro` | вывод статусов и цен |
| `tests/site/*.test.ts`, `vitest.config.ts` | тесты сайта |

---

### Task 1: Каркас сервера

**Files:**
- Create: `backend/` (Laravel 13), `backend/tests/Feature/SmokeTest.php`
- Modify: `backend/composer.json`, `backend/config/app.php`, `backend/.env.example`, `backend/phpunit.xml`

**Interfaces:**
- Produces: работающее приложение на lerd, панель Filament `admin` по пути `/admin`, Pest с плагинами Laravel и Livewire, тестовая база `retan_crm_testing`.

- [ ] **Step 1: Создать проект и подключить lerd**

Из корня репозитория: `composer create-project laravel/laravel backend "^13.0"`, затем в `backend/`: `lerd link`, `lerd service start mysql`, `lerd env`, `lerd db:create` (создаёт рабочую и тестовую базы). Проверить: `lerd sites` показывает сайт, `php artisan migrate` проходит. Имя базы — `retan_crm` (поправить в `.env`, если lerd выбрал другое).

- [ ] **Step 2: Пакеты**

`composer require filament/filament:"^5.0" spatie/laravel-activitylog:"^5.0" spatie/laravel-backup -W`, `composer require --dev pestphp/pest pestphp/pest-plugin-laravel pestphp/pest-plugin-livewire -W`, `php artisan filament:install --panels` (id `admin`), `./vendor/bin/pest --init`. В `composer.json` — платформа PHP из «Global Constraints».

- [ ] **Step 3: Написать падающий тест**

```php
// tests/Feature/SmokeTest.php
it('serves the admin login in Russian, Dushanbe time', function () {
    $this->get('/admin/login')->assertOk();
    expect(app()->getLocale())->toBe('ru')
        ->and(config('app.timezone'))->toBe('Asia/Dushanbe')
        ->and(config('database.default'))->toBe('mysql');
});
```

- [ ] **Step 4: Запустить — падает**

Run: `php artisan test --filter=SmokeTest` → FAIL (locale `en`, timezone `UTC`).

- [ ] **Step 5: Настроить**

`config/app.php`: locale, fallback_locale, timezone из «Global Constraints». `.env.example`: `APP_NAME="Retan CRM"`, `DB_DATABASE=retan_crm`, `CRM_PROJECT=retan-plaza`, `SITE_URL=http://localhost:4321`, `SITE_ORIGINS=http://localhost:4321`, `QUEUE_CONNECTION=database`. `phpunit.xml`: `DB_CONNECTION=mysql`, `DB_DATABASE=retan_crm_testing`. Новый `config/crm.php`: `project` ← `CRM_PROJECT`, `site_url` ← `SITE_URL`, `site_origins` ← `SITE_ORIGINS`, разбитый по запятой.

- [ ] **Step 6: Запустить — проходит**

Run: `php artisan test` → PASS.

- [ ] **Step 7: Commit**

```bash
git add backend && git commit -m "Сервер: каркас Laravel 13 + Filament 5, русская локаль, тесты на MySQL"
```

---

### Task 2: Модель данных и проект

**Files:**
- Create: `app/Enums/{UnitType,UnitStatus,DealType,Role}.php`, миграции `projects`, `floors`, `floor_rates`, `units`, `add_role_to_users`, миграция журнала spatie; `app/Models/{Project,Floor,FloorRate,Unit}.php`; `database/factories/UnitFactory.php`; `database/seeders/ProjectSeeder.php`
- Modify: `app/Models/User.php`
- Test: `tests/Feature/ProjectSeederTest.php`, `tests/Unit/EnumsTest.php`

**Interfaces:**
- Produces:
  - `enum UnitType: string { Apartment='apartment'; Commercial='commercial'; label(): string }` — «Квартира», «Коммерческое помещение».
  - `enum UnitStatus: string { Free='free'; Reserved='reserved'; Sold='sold'; Leased='leased'; Unavailable='unavailable'; label(): string; color(): string; public(): string }` — подписи «Свободно», «Бронь», «Продано», «Сдано», «Не в продаже»; цвета Filament `success`, `warning`, `danger`, `info`, `gray`.
  - `enum DealType: string { Sale='sale'; Lease='lease'; SaleOrLease='sale_or_lease'; label(): string }` — «Продажа», «Аренда», «Продажа или аренда».
  - `enum Role: string { Director='director'; Manager='manager'; Admin='admin'; label(): string }` — «Руководитель», «Менеджер», «Администратор».
  - `Project`: `slug`, `name`, `installment_down_min:int`, `installment_months:array` (json), `full_pay_discount:int`, `terrace_coef:decimal(4,3)`; `floors()`, `units()`; `Project::current(): Project` (по `config('crm.project')`).
  - `Floor`: `project_id`, `key:string(2)`, `label`, `level:int`, `plan_key:?string`; `rates()`, `units()`, `rate(UnitType $t): ?int`. Уникально `(project_id, key)`.
  - `FloorRate`: `floor_id`, `unit_type` (cast `UnitType`), `rate_per_m2:?int`. Уникально `(floor_id, unit_type)`.
  - `Unit`: `project_id`, `floor_id`, `code`, `number`, `type` (cast), `position:int`, `layout_id:?string`, `zone_index:?int`, `rooms:?int`, `area`, `price_area`, `terrace_area` (default 0), `side:?string`, `status` (cast, default `free`), `custom_price:?int`, `price:?int`, `deal_type:?DealType`, `plan_image:?string`, `note:?text`. Уникально `(project_id, code)` и `(floor_id, position)`.
  - `User::role` (cast `Role`, default `manager`), `isDirector()`, `isManager()`, `isAdmin()`.

- [ ] **Step 1: Написать падающие тесты**

```php
// tests/Feature/ProjectSeederTest.php
beforeEach(fn () => $this->seed(ProjectSeeder::class));

it('creates Retan Plaza with floors top to bottom', function () {
    $p = Project::current();
    expect($p->name)->toBe('Retan Plaza')
        ->and($p->floors()->orderByDesc('level')->pluck('key')->all())
        ->toBe(['M', '9', '8', '7', '6', '5', '4', '3', '2', '1', 'B'])
        ->and($p->floors()->where('key', 'M')->value('plan_key'))->toBe('ph')
        ->and($p->floors()->where('key', '9')->value('plan_key'))->toBe('f9')
        ->and($p->floors()->where('key', '2')->value('plan_key'))->toBe('typ')
        ->and($p->floors()->where('key', 'B')->value('label'))->toBe('Нижний уровень (−1)');
});

it('sets demo rates and installment terms', function () {
    $p = Project::current();
    $rate = fn ($key, $type) => $p->floors()->where('key', $key)->first()->rate($type);
    expect($rate('M', UnitType::Apartment))->toBe(6200)
        ->and($rate('9', UnitType::Apartment))->toBe(5800)
        ->and($rate('5', UnitType::Apartment))->toBe(5500)
        ->and($rate('1', UnitType::Commercial))->toBeNull()
        ->and($rate('1', UnitType::Apartment))->toBeNull()
        ->and($p->installment_down_min)->toBe(30)
        ->and($p->installment_months)->toBe([6, 12, 18, 24])
        ->and($p->full_pay_discount)->toBe(5)
        ->and((float) $p->terrace_coef)->toBe(0.0);
});

it('is idempotent', function () {
    $this->seed(ProjectSeeder::class);
    expect(Project::count())->toBe(1)->and(Floor::count())->toBe(11);
});

// tests/Unit/EnumsTest.php
it('maps leased to sold for the public', fn () =>
    expect(UnitStatus::Leased->public())->toBe('sold')
        ->and(UnitStatus::Free->public())->toBe('free')
        ->and(UnitStatus::Free->label())->toBe('Свободно'));
```

- [ ] **Step 2: Запустить — падают**

Run: `php artisan test --filter='ProjectSeederTest|EnumsTest'` → FAIL (классов нет).

- [ ] **Step 3: Реализовать перечисления, миграции, модели, `ProjectSeeder`**

Сидер — через `updateOrCreate`. Этажи: `M` «Мансардный уровень» (level 10, `ph`), `9`…`2` «N этаж» (level N, `9` — `f9`, остальные `typ`), `1` «1 этаж» (level 1, без плана), `B` «Нижний уровень (−1)» (level −1, без плана). Ставки `apartment` — на жилых этажах, `commercial` (`null`) — на `1` и `B`. Опубликовать миграцию spatie activitylog.

- [ ] **Step 4: Запустить — проходят**

Run: `php artisan test` → PASS.

- [ ] **Step 5: Commit**

```bash
git add backend && git commit -m "Сервер: проект, этажи, ставки, помещения, роли"
```

---

### Task 3: Расчёт цены и журнал изменений

**Files:**
- Create: `app/Services/Pricing/PriceCalculator.php`, `app/Services/Pricing/Repricer.php`
- Modify: `app/Models/{Unit,FloorRate,Project}.php`
- Test: `tests/Feature/PricingTest.php`

**Interfaces:**
- Consumes: модели задачи 2.
- Produces:
  - `PriceCalculator::price(Unit $unit): ?int` — `custom_price`, если задана; иначе `null`, если ставка этажа для типа `null`; иначе `round(price_area × ставка + terrace_area × ставка × project.terrace_coef)`.
  - `Repricer::forFloor(Floor $floor, UnitType $type): int` и `Repricer::forProject(Project $p): int` — пересохраняют цены, возвращают число изменённых помещений.
  - `Unit` при сохранении сам ставит `price`. `FloorRate` после изменения ставки зовёт `forFloor`; `Project` после изменения `terrace_coef` зовёт `forProject`.
  - Журнал (spatie): `Unit` пишет `number, status, custom_price, price, price_area, terrace_area, area, deal_type, note`; `FloorRate` — `rate_per_m2`; `Project` — поля рассрочки и `terrace_coef`. Только изменённые поля, пустые записи не пишутся.

- [ ] **Step 1: Написать падающие тесты**

```php
// tests/Feature/PricingTest.php
beforeEach(fn () => $this->seed(ProjectSeeder::class));
$unitOn = fn (string $floor, array $attrs = []) => Unit::factory()->onFloor($floor)->create($attrs);

it('prices by floor rate', fn () =>
    expect($unitOn('5', ['area' => 80.29, 'price_area' => 80.29])->price)->toBe(441595));

it('custom price wins', fn () =>
    expect($unitOn('5', ['area' => 80.29, 'price_area' => 80.29, 'custom_price' => 400000])->price)->toBe(400000));

it('no rate means no price', fn () =>
    expect($unitOn('1', ['type' => UnitType::Commercial, 'area' => 120, 'price_area' => 120])->price)->toBeNull());

it('adds terrace by coefficient', function () use ($unitOn) {
    $u = $unitOn('M', ['area' => 133.56, 'price_area' => 133.56, 'terrace_area' => 65.20]);
    expect($u->price)->toBe(828072);
    Project::current()->update(['terrace_coef' => 0.5]);
    expect($u->fresh()->price)->toBe(1030192);
});

it('reprices and logs when a floor rate changes', function () use ($unitOn) {
    $u = $unitOn('5', ['area' => 80.29, 'price_area' => 80.29]);
    $other = $unitOn('4', ['area' => 80.29, 'price_area' => 80.29]);
    Floor::firstWhere('key', '5')->rates()->where('unit_type', 'apartment')->first()->update(['rate_per_m2' => 5665]);
    expect($u->fresh()->price)->toBe(454843)
        ->and($other->fresh()->price)->toBe(441595);
    $log = Activity::forSubject($u)->latest('id')->first();
    expect($log->properties['old']['price'])->toBe(441595)
        ->and($log->properties['attributes']['price'])->toBe(454843);
});
```

`UnitFactory::onFloor(string $key)` — состояние: этаж по ключу у текущего проекта, следующая свободная позиция, код `{key}-{NN}`.

- [ ] **Step 2: Запустить — падают**

Run: `php artisan test --filter=PricingTest` → FAIL.

- [ ] **Step 3: Реализовать `PriceCalculator`, `Repricer`, события моделей и журнал**

- [ ] **Step 4: Запустить — проходят**

Run: `php artisan test` → PASS.

- [ ] **Step 5: Commit**

```bash
git add backend && git commit -m "Сервер: расчёт цены по ставке этажа, террасы, пересчёт и история"
```

---

### Task 4: Файл помещений со стороны сайта

**Files:**
- Create: `src/lib/units.ts`, `scripts/make-units.ts`, `vitest.config.ts`, `tests/site/units.test.ts`, `backend/database/data/units.json` (генерируется)
- Modify: `package.json` (скрипты `test`, `units`; devDependency `vitest`)

**Interfaces:**
- Produces:
  - `PLAN_FLOORS: readonly { key: string; plan: PlanKey }[]` — `M→ph`, `9→f9`, `8…2→typ`, сверху вниз.
  - `unitCode(floorKey: string, zoneIndex: number): string` — `('5', 9) → '5-10'`.
  - `interface UnitRow { code: string; floor: string; plan: PlanKey; zone: number; layout: string; area: number; rooms: number; side: string }`
  - `buildUnits(raw: { L: Record<string, { total: number; r: number; side: string }>; P: Record<PlanKey, { id: string }[]> }): UnitRow[]` — по этажам сверху вниз, внутри этажа по `zone`.
  - `units.json` — массив `UnitRow` (JSON, отступ 2). Его читает задача 5.
  - `units.ts` импортирует из `./data` только `import type` — чтобы `node scripts/make-units.ts` работал без сборщика (Node ≥ 22.18 сам убирает типы).

- [ ] **Step 1: Поставить Vitest, написать падающий тест**

`npm i -D vitest`; в `package.json`: `"test": "vitest run"`, `"units": "node scripts/make-units.ts"`.

```ts
// tests/site/units.test.ts
import raw from '../../src/data/levakant-data.json';
import { FLOORS } from '../../src/lib/data';
import { PLAN_FLOORS, unitCode, buildUnits } from '../../src/lib/units';

const units = buildUnits(raw as any);
const by = (code: string) => units.find((u) => u.code === code)!;

test('codes', () => {
  expect(unitCode('5', 9)).toBe('5-10');
  expect(unitCode('M', 0)).toBe('M-01');
});
test('120 apartments, 14 per floor 2–9, 8 in the mansard', () => {
  expect(units).toHaveLength(120);
  for (const k of ['2', '3', '4', '5', '6', '7', '8', '9']) expect(units.filter((u) => u.floor === k)).toHaveLength(14);
  expect(units.filter((u) => u.floor === 'M')).toHaveLength(8);
  expect(new Set(units.map((u) => u.code)).size).toBe(120);
  units.forEach((u) => expect(u.code).toMatch(/^(M|[2-9])-\d{2}$/));
});
test('known units', () => {
  expect(by('5-10')).toMatchObject({ layout: 'b8029', area: 80.29, rooms: 2, plan: 'typ', zone: 9 });
  expect(by('M-05')).toMatchObject({ layout: 'd13356', area: 133.56, rooms: 4, plan: 'ph' });
});
test('same floor→plan rule as the site', () => {
  expect(PLAN_FLOORS).toEqual(FLOORS.map((f) => ({ key: f.key, plan: f.plan })));
});
```

- [ ] **Step 2: Запустить — падает**

Run: `npm test` → FAIL (модуля нет).

- [ ] **Step 3: Реализовать `units.ts` и `make-units.ts`**

Скрипт читает `src/data/levakant-data.json` через `fs` и пишет `backend/database/data/units.json`.

- [ ] **Step 4: Запустить тесты и скрипт**

Run: `npm test` → PASS. Run: `npm run units` → файл создан, `node -e "console.log(require('./backend/database/data/units.json').length)"` → `120`.

- [ ] **Step 5: Commit**

```bash
git add src/lib/units.ts scripts/make-units.ts vitest.config.ts tests/site package.json package-lock.json backend/database/data/units.json
git commit -m "Сайт: коды квартир и файл помещений для сервера"
```

(В коммит попадёт и ранее не закоммиченное обновление Astro 7.5.2 в `package.json` — это нормально, оно уже стоит в `node_modules`.)

---

### Task 5: Импорт помещений

**Files:**
- Create: `app/Services/Units/UnitImporter.php`, `app/Services/Units/ImportReport.php`, `app/Console/Commands/ImportUnits.php`
- Test: `tests/Feature/ImportUnitsTest.php`

**Interfaces:**
- Consumes: `units.json` (задача 4), модели задачи 2, автоматическая цена (задача 3).
- Produces:
  - `UnitImporter::import(Project $p, array $rows): ImportReport` — в одной транзакции; по `code` создаёт или обновляет `area, layout_id, rooms, side, zone_index, position`; при создании `number = code`, `price_area = area`, `type = apartment`, `status = free`. Не трогает `number, price_area, terrace_area, custom_price, status, note`. Неизвестный ключ этажа → `InvalidArgumentException`, ничего не записано.
  - `final class ImportReport { int $created; int $updated; int $unchanged; array $missing /* коды квартир, которые есть в базе, но нет в файле */ }`
  - Команда `units:import {path=database/data/units.json} {--project=}` печатает отчёт по-русски, код выхода 0; при ошибке — 1.

- [ ] **Step 1: Написать падающие тесты**

```php
// tests/Feature/ImportUnitsTest.php
beforeEach(function () {
    $this->seed(ProjectSeeder::class);
    $this->rows = json_decode(file_get_contents(database_path('data/units.json')), true);
});
$import = fn (array $rows) => app(UnitImporter::class)->import(Project::current(), $rows);

it('imports all 120 apartments with prices', function () use ($import) {
    $r = $import($this->rows);
    $u = Unit::firstWhere('code', '5-10');
    expect($r->created)->toBe(120)
        ->and(Unit::count())->toBe(120)
        ->and($u->number)->toBe('5-10')
        ->and($u->status)->toBe(UnitStatus::Free)
        ->and($u->layout_id)->toBe('b8029')
        ->and($u->price)->toBe(441595);
});

it('is idempotent', function () use ($import) {
    $import($this->rows);
    $r = $import($this->rows);
    expect([$r->created, $r->updated, $r->unchanged])->toBe([0, 0, 120]);
});

it('keeps manual edits and updates geometry', function () use ($import) {
    $import($this->rows);
    Unit::firstWhere('code', '5-10')->update(['number' => '510', 'custom_price' => 400000, 'price_area' => 79, 'status' => UnitStatus::Unavailable]);
    $rows = collect($this->rows)->map(fn ($r) => $r['code'] === '5-10' ? [...$r, 'area' => 80.5] : $r)->all();
    $r = $import($rows);
    $u = Unit::firstWhere('code', '5-10');
    expect($r->updated)->toBe(1)
        ->and((float) $u->area)->toBe(80.5)
        ->and([$u->number, $u->custom_price, (float) $u->price_area, $u->status])
        ->toBe(['510', 400000, 79.0, UnitStatus::Unavailable]);
});

it('reports but never deletes apartments missing from the file', function () use ($import) {
    $import($this->rows);
    Unit::factory()->onFloor('1')->create(['type' => UnitType::Commercial, 'area' => 50, 'price_area' => 50]);
    $r = $import(array_values(array_filter($this->rows, fn ($r) => $r['code'] !== '2-01')));
    expect($r->missing)->toBe(['2-01'])->and(Unit::count())->toBe(121);
});

it('rejects unknown floors atomically', function () use ($import) {
    $rows = [...$this->rows, [...$this->rows[0], 'code' => 'X-01', 'floor' => 'X']];
    expect(fn () => $import($rows))->toThrow(InvalidArgumentException::class)
        ->and(Unit::count())->toBe(0);
});

it('runs as a command', fn () =>
    $this->artisan('units:import')->expectsOutputToContain('Создано: 120')->assertSuccessful());
```

- [ ] **Step 2: Запустить — падают**

Run: `php artisan test --filter=ImportUnitsTest` → FAIL.

- [ ] **Step 3: Реализовать импорт и команду**

- [ ] **Step 4: Запустить — проходят**

Run: `php artisan test` → PASS.

- [ ] **Step 5: Commit**

```bash
git add backend && git commit -m "Сервер: импорт квартир из данных сайта"
```

---

### Task 6: Ручная смена статуса

**Files:**
- Create: `app/Services/Units/StatusChanger.php`, `app/Exceptions/StatusTransitionNotAllowed.php`
- Test: `tests/Feature/StatusChangerTest.php`

**Interfaces:**
- Produces: `StatusChanger::change(Unit $unit, UnitStatus $to, User $by, string $reason): void`. На этапе 1 вручную разрешены только `free → unavailable` и `unavailable → free`; остальные переходы (бронь, продажа, аренда) добавят этапы 2–3 через свои сервисы. Запрещённый переход → `StatusTransitionNotAllowed` с русским текстом; пустая причина → `InvalidArgumentException`. Пишет в журнал событие `status_changed` с автором и свойствами `from`, `to`, `reason`. Права (кто может) проверяет политика, не сервис (задача 10).

- [ ] **Step 1: Написать падающие тесты**

```php
// tests/Feature/StatusChangerTest.php
beforeEach(function () {
    $this->seed(ProjectSeeder::class);
    $this->unit = Unit::factory()->onFloor('5')->create(['area' => 80.29, 'price_area' => 80.29]);
    $this->director = User::factory()->create(['role' => Role::Director]);
    $this->changer = app(StatusChanger::class);
});

it('takes a unit off sale with a reason', function () {
    $this->changer->change($this->unit, UnitStatus::Unavailable, $this->director, 'Резерв застройщика');
    $log = Activity::forSubject($this->unit)->where('event', 'status_changed')->first();
    expect($this->unit->fresh()->status)->toBe(UnitStatus::Unavailable)
        ->and($log->causer_id)->toBe($this->director->id)
        ->and($log->properties['reason'])->toBe('Резерв застройщика');
});

it('refuses sold by hand', fn () =>
    expect(fn () => $this->changer->change($this->unit, UnitStatus::Sold, $this->director, 'x'))
        ->toThrow(StatusTransitionNotAllowed::class));

it('requires a reason', fn () =>
    expect(fn () => $this->changer->change($this->unit, UnitStatus::Unavailable, $this->director, '  '))
        ->toThrow(InvalidArgumentException::class));
```

- [ ] **Step 2: Запустить — падают** — `php artisan test --filter=StatusChangerTest` → FAIL.
- [ ] **Step 3: Реализовать**
- [ ] **Step 4: Запустить — проходят** — `php artisan test` → PASS.
- [ ] **Step 5: Commit** — `git add backend && git commit -m "Сервер: снятие с продажи и возврат с причиной"`

---

### Task 7: Массовое изменение цен

**Files:**
- Create: `app/Services/Pricing/{BulkPriceChange,BulkPriceInput,BulkPricePreview}.php`
- Test: `tests/Feature/BulkPriceChangeTest.php`

**Interfaces:**
- Consumes: `Repricer`, `PriceCalculator` (задача 3).
- Produces:
  - `final readonly class BulkPriceInput { Project $project; array $floorIds; UnitType $type; string $mode /* 'percent' | 'rate' */; float $value; bool $includeCustom }` — конструктор проверяет: этажи не пусты; `percent` в пределах −50…+100; `rate` > 0; иначе `InvalidArgumentException`.
  - `final readonly class BulkPricePreview { array $rates /* ключ этажа => [старая, новая] */; array $units /* код => [старая цена, новая цена] */; int $count; int $oldTotal; int $newTotal }` — суммы только по помещениям с ценой.
  - `BulkPriceChange::preview(BulkPriceInput $in): BulkPricePreview` — ничего не пишет.
  - `BulkPriceChange::apply(BulkPriceInput $in, User $by): BulkPricePreview` — в транзакции заново считает от текущих ставок (не от предпросмотра), пишет одним пакетом журнала (`LogBatch`), возвращает фактический результат.
  - Правила: `percent` — новая ставка `round(ставка × (1 + p/100))`, ставка `null` остаётся `null`; своя цена меняется на тот же процент, только если `includeCustom`. `rate` — ставка = значение; свои цены не трогаются.

- [ ] **Step 1: Написать падающие тесты**

```php
// tests/Feature/BulkPriceChangeTest.php
beforeEach(function () {
    $this->seed(ProjectSeeder::class);
    app(UnitImporter::class)->import(Project::current(), json_decode(file_get_contents(database_path('data/units.json')), true));
    $this->director = User::factory()->create(['role' => Role::Director]);
    $this->bulk = app(BulkPriceChange::class);
});
$floors = fn (array $keys) => Floor::whereIn('key', $keys)->pluck('id')->all();
$input = fn (array $keys, string $mode, float $v, bool $custom = false, UnitType $t = UnitType::Apartment) =>
    new BulkPriceInput(Project::current(), $floors($keys), $t, $mode, $v, $custom);
$price = fn (string $code) => Unit::firstWhere('code', $code)->price;

it('previews +3% on floors 5–8 without writing', function () use ($input, $price) {
    $p = $this->bulk->preview($input(['5', '6', '7', '8'], 'percent', 3));
    expect($p->rates['5'])->toBe([5500, 5665])
        ->and($p->units['5-10'])->toBe([441595, 454843])
        ->and($p->count)->toBe(56)
        ->and($price('5-10'))->toBe(441595);
});

it('applies in one logged batch, other floors untouched', function () use ($input, $price) {
    $this->bulk->apply($input(['5', '6', '7', '8'], 'percent', 3), $this->director);
    expect($price('5-10'))->toBe(454843)->and($price('2-10'))->toBe(441595)
        ->and(Activity::whereNotNull('batch_uuid')->distinct()->count('batch_uuid'))->toBe(1);
});

it('leaves custom prices unless asked', function () use ($input, $price) {
    Unit::firstWhere('code', '6-10')->update(['custom_price' => 400000]);
    $this->bulk->apply($input(['6'], 'percent', 3), $this->director);
    expect($price('6-10'))->toBe(400000);
    $this->bulk->apply($input(['6'], 'percent', 3, true), $this->director);
    expect($price('6-10'))->toBe(412000);
});

it('sets a new rate', function () use ($input, $price) {
    $this->bulk->apply($input(['9'], 'rate', 6000), $this->director);
    expect($price('9-10'))->toBe(481740);
});

it('keeps null rates null on commercial floors', function () use ($input) {
    $lot = Unit::factory()->onFloor('1')->create(['type' => UnitType::Commercial, 'area' => 100, 'price_area' => 100, 'custom_price' => 1000000]);
    $this->bulk->apply($input(['1'], 'percent', 3, true, UnitType::Commercial), $this->director);
    expect(Floor::firstWhere('key', '1')->rate(UnitType::Commercial))->toBeNull()
        ->and($lot->fresh()->price)->toBe(1030000);
});

it('applies against current rates, not a stale preview', function () use ($input) {
    $in = $input(['5'], 'percent', 3);
    $this->bulk->preview($in);
    Floor::firstWhere('key', '5')->rates()->where('unit_type', 'apartment')->first()->update(['rate_per_m2' => 6000]);
    $this->bulk->apply($in, $this->director);
    expect(Floor::firstWhere('key', '5')->rate(UnitType::Apartment))->toBe(6180);
});

it('validates input', function () use ($input) {
    expect(fn () => $input(['5'], 'percent', 150))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $input(['5'], 'rate', 0))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $input([], 'percent', 3))->toThrow(InvalidArgumentException::class);
});
```

- [ ] **Step 2: Запустить — падают** — `php artisan test --filter=BulkPriceChangeTest` → FAIL.
- [ ] **Step 3: Реализовать**
- [ ] **Step 4: Запустить — проходят** — `php artisan test` → PASS.
- [ ] **Step 5: Commit** — `git add backend && git commit -m "Сервер: массовое изменение ставок с предпросмотром"`

---

### Task 8: Публичный API наличия

**Files:**
- Create: `app/Services/Inventory/InventorySnapshot.php`, `app/Http/Controllers/Api/InventoryController.php`, `routes/api.php` (`php artisan install:api` без Sanctum-токенов, если спросит)
- Modify: `config/cors.php`, `bootstrap/app.php` или `AppServiceProvider` (ограничитель `public-api`), модели `Unit`, `FloorRate`, `Project` (сброс кэша)
- Test: `tests/Feature/InventoryApiTest.php`

**Interfaces:**
- Consumes: модели, цены (задачи 2–3).
- Produces:
  - `GET /api/v1/inventory`, ответ:
    ```json
    { "project": "retan-plaza", "currency": "TJS", "updated_at": "2026-12-16T15:00:00+05:00",
      "installment": { "down_min": 30, "months": [6, 12, 18, 24], "full_pay_discount": 5 },
      "rates": { "apartment": { "M": 6200, "9": 5800, "5": 5500 }, "commercial": { "1": null, "B": null } },
      "units": [ { "code": "5-10", "type": "apartment", "floor": "5", "number": "5-10", "layout": "b8029",
                   "area": 80.29, "rooms": 2, "status": "free", "price": 441595, "deal_type": null, "plan_url": null } ] }
    ```
    `rates.apartment` — только жилые этажи, `rates.commercial` — только `1` и `B`. `status` — `UnitStatus::public()`. `plan_url` — публичная ссылка на загруженный план лота или `null`. `updated_at` — самое позднее изменение помещений, ставок и проекта.
  - `InventorySnapshot::for(Project $p): array` — кэш `inventory:{slug}` на 60 с; `InventorySnapshot::forget(Project $p): void` — вызывается после сохранения `Unit`, `FloorRate`, `Project`.
  - Заголовок `Cache-Control: public, max-age=30`. CORS: пути `api/*`, методы `GET, POST`, источники — `config('crm.site_origins')`. Ограничитель `public-api`: 60 запросов в минуту на IP.

- [ ] **Step 1: Написать падающие тесты**

```php
// tests/Feature/InventoryApiTest.php
beforeEach(function () {
    $this->seed(ProjectSeeder::class);
    app(UnitImporter::class)->import(Project::current(), json_decode(file_get_contents(database_path('data/units.json')), true));
});
$get = fn (array $headers = []) => test()->getJson('/api/v1/inventory', $headers);

it('returns prices, rates and terms', function () use ($get) {
    $r = $get()->assertOk()
        ->assertJsonPath('currency', 'TJS')
        ->assertJsonPath('installment', ['down_min' => 30, 'months' => [6, 12, 18, 24], 'full_pay_discount' => 5])
        ->assertJsonPath('rates.apartment.5', 5500)
        ->assertJsonPath('rates.commercial.1', null)
        ->assertJsonCount(120, 'units');
    expect(collect($r->json('units'))->firstWhere('code', '5-10'))->toBe([
        'code' => '5-10', 'type' => 'apartment', 'floor' => '5', 'number' => '5-10', 'layout' => 'b8029',
        'area' => 80.29, 'rooms' => 2, 'status' => 'free', 'price' => 441595, 'deal_type' => null, 'plan_url' => null,
    ]);
    expect($r->headers->get('Cache-Control'))->toContain('max-age=30')->toContain('public');
});

it('shows leased as sold', function () use ($get) {
    Unit::factory()->onFloor('1')->create(['type' => UnitType::Commercial, 'area' => 50, 'price_area' => 50, 'status' => UnitStatus::Leased]);
    expect(collect($get()->json('units'))->firstWhere('code', '1-01')['status'])->toBe('sold');
});

it('reflects a price change immediately', function () use ($get) {
    $get();
    Floor::firstWhere('key', '5')->rates()->where('unit_type', 'apartment')->first()->update(['rate_per_m2' => 5665]);
    expect(collect($get()->json('units'))->firstWhere('code', '5-10')['price'])->toBe(454843);
});

it('allows only the site origin', function () use ($get) {
    expect($get(['Origin' => 'http://localhost:4321'])->headers->get('Access-Control-Allow-Origin'))->toBe('http://localhost:4321')
        ->and($get(['Origin' => 'https://evil.test'])->headers->get('Access-Control-Allow-Origin'))->toBeNull();
});

it('limits request rate', function () use ($get) {
    foreach (range(1, 60) as $_) $get()->assertOk();
    $get()->assertStatus(429);
});
```

- [ ] **Step 2: Запустить — падают** — `php artisan test --filter=InventoryApiTest` → FAIL.
- [ ] **Step 3: Реализовать**
- [ ] **Step 4: Запустить — проходят** — `php artisan test` → PASS.
- [ ] **Step 5: Commit** — `git add backend && git commit -m "Сервер: публичный API наличия и цен"`

---

### Task 9: Вход, роли, двухфакторная защита, пользователи

**Files:**
- Create: `app/Http/Middleware/EnsureDirectorHasMfa.php`, `app/Console/Commands/CreateUser.php`, `app/Policies/UserPolicy.php`, `app/Filament/Resources/Users/…`, `database/seeders/DemoUsersSeeder.php`
- Modify: `app/Providers/Filament/AdminPanelProvider.php`, `app/Models/User.php`, `database/seeders/DatabaseSeeder.php`
- Test: `tests/Feature/AccessTest.php`, `tests/Feature/UserResourceTest.php`

**Interfaces:**
- Consumes: `Role` (задача 2).
- Produces:
  - Панель: `->login()`, без регистрации и сброса пароля по почте (пароль меняет руководитель или администратор), `->profile()`, встроенная MFA Filament через приложение-аутентификатор с кодами восстановления, бренд «Retan CRM».
  - `EnsureDirectorHasMfa`: руководитель без включённой MFA перенаправляется на страницу профиля панели; остальные проходят.
  - `User::canAccessPanel()` — `true` для всех ролей.
  - `UserPolicy`: `viewAny/create/update/delete` — руководитель и администратор; роль «Руководитель» назначает только руководитель; удалить себя нельзя.
  - Команда `crm:user {email} {--name=} {--role=manager}` спрашивает пароль скрытым вводом — для первого руководителя на сервере.
  - `DemoUsersSeeder` (только `local`): `director@retan.test`, `manager@retan.test`, `admin@retan.test`, пароль `password`. `DatabaseSeeder`: `ProjectSeeder`, затем импорт `units.json`, затем `DemoUsersSeeder`, если окружение `local`.

- [ ] **Step 1: Написать падающие тесты**

```php
// tests/Feature/AccessTest.php
it('sends guests to login', fn () => $this->get('/admin')->assertRedirect('/admin/login'));

it('lets a manager in', fn () =>
    $this->actingAs(User::factory()->create(['role' => Role::Manager]))->get('/admin')->assertOk());

it('makes a director set up 2FA first', fn () =>
    $this->actingAs(User::factory()->create(['role' => Role::Director]))->get('/admin')
        ->assertRedirect(Filament::getPanel('admin')->getProfileUrl()));

// tests/Feature/UserResourceTest.php
it('lets an admin manage users but not appoint a director', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Admin]));
    livewire(ListUsers::class)->assertOk();
    livewire(CreateUser::class)
        ->fillForm(['name' => 'Ш', 'email' => 's@retan.test', 'role' => 'director', 'password' => 'secret-123'])
        ->call('create')->assertHasFormErrors(['role']);
});

it('keeps managers out of users', fn () =>
    $this->actingAs(User::factory()->create(['role' => Role::Manager]))
        ->get(UserResource::getUrl('index'))->assertForbidden());

it('creates a user from the console', fn () =>
    $this->artisan('crm:user', ['email' => 'boss@retan.test', '--name' => 'Руководитель', '--role' => 'director'])
        ->expectsQuestion('Пароль', 'secret-123')->assertSuccessful());
```

В тестах, где руководитель должен попасть в панель, фабрика даёт ему включённую MFA: состояние `UserFactory::withMfa()`.

- [ ] **Step 2: Запустить — падают** — `php artisan test --filter='AccessTest|UserResourceTest'` → FAIL.
- [ ] **Step 3: Реализовать**
- [ ] **Step 4: Запустить — проходят** — `php artisan test` → PASS. Вручную: `php artisan migrate:fresh --seed`, открыть `/admin` на домене lerd, войти `director@retan.test`, настроить MFA.
- [ ] **Step 5: Commit** — `git add backend && git commit -m "Сервер: вход, роли, двухфакторная защита руководителя, пользователи"`

---

### Task 10: Помещения в админке

**Files:**
- Create: `app/Filament/Resources/Units/…` (список, просмотр, правка, создание), `app/Policies/UnitPolicy.php`, `app/Support/Money.php`
- Test: `tests/Feature/UnitResourceTest.php`, `tests/Unit/MoneyTest.php`

**Interfaces:**
- Consumes: `StatusChanger` (задача 6), политика ролей (задача 9), `config('crm.site_url')`.
- Produces:
  - `Money::format(?int $somoni): string` — `441595 → "441\u{00A0}595"`, `null → 'по запросу'`.
  - `UnitPolicy`: `viewAny/view` — руководитель и менеджер (администратор — нет, он «без продаж»); `update`, `create`, `changeStatus` — только руководитель; `delete` — никто (квартиры не удаляются; лот без истории продаж можно удалить руководителю).
  - Список: код, номер, этаж, тип, комнаты, площадь, цена (`Money::format`), значок «своя цена», статус-бейдж (`label()`/`color()`). Фильтры: этаж, тип, комнаты, статус. Поиск: код, номер. Сортировка по умолчанию: этаж сверху вниз, затем позиция.
  - Просмотр: поля помещения; план — для квартир `{site_url}/img/apt/{layout_id}.webp`, для лотов — загруженная картинка; история из журнала (когда, кто, поле: было → стало, причина).
  - Правка (руководитель): `number, price_area, terrace_area, custom_price, note`; для лотов ещё `area, deal_type, plan_image`.
  - Действия «Снять с продажи» и «Вернуть в продажу» с обязательной причиной → `StatusChanger`.
  - Создание (руководитель) — только коммерческий лот: этаж `1` или `B`, номер, площадь, вид сделки, своя цена, план, заметка; `code` и `position` — следующий свободный номер на этаже.

- [ ] **Step 1: Написать падающие тесты**

```php
// tests/Unit/MoneyTest.php
it('formats somoni', fn () =>
    expect(Money::format(441595))->toBe("441\u{00A0}595")->and(Money::format(null))->toBe('по запросу'));

// tests/Feature/UnitResourceTest.php
beforeEach(function () {
    $this->seed(ProjectSeeder::class);
    app(UnitImporter::class)->import(Project::current(), json_decode(file_get_contents(database_path('data/units.json')), true));
    $this->unit = Unit::firstWhere('code', '5-10');
});
$as = fn (Role $r) => test()->actingAs(User::factory()->withMfa()->create(['role' => $r]));

it('shows managers the list, read-only', function () use ($as) {
    $as(Role::Manager);
    livewire(ListUnits::class)->assertCanSeeTableRecords([$this->unit])->assertCountTableRecords(120);
    $this->get(UnitResource::getUrl('edit', ['record' => $this->unit]))->assertForbidden();
    livewire(ViewUnit::class, ['record' => $this->unit->getRouteKey()])->assertActionHidden('takeOffSale');
});

it('keeps admins out of units', fn () => $as(Role::Admin)->get(UnitResource::getUrl('index'))->assertForbidden());

it('lets a director set a custom price', function () use ($as) {
    $as(Role::Director);
    livewire(EditUnit::class, ['record' => $this->unit->getRouteKey()])
        ->fillForm(['custom_price' => 400000])->call('save')->assertHasNoFormErrors();
    expect($this->unit->fresh()->price)->toBe(400000);
});

it('numbers commercial lots per floor', function () use ($as) {
    $as(Role::Director);
    $floor1 = Floor::firstWhere('key', '1')->id;
    foreach ([120.5, 80] as $area)
        livewire(CreateUnit::class)->fillForm(['floor_id' => $floor1, 'area' => $area, 'deal_type' => 'sale_or_lease'])
            ->call('create')->assertHasNoFormErrors();
    expect(Unit::where('type', 'commercial')->orderBy('position')->pluck('code')->all())->toBe(['1-01', '1-02']);
    livewire(CreateUnit::class)->fillForm(['floor_id' => Floor::firstWhere('key', '5')->id, 'area' => 10])
        ->call('create')->assertHasFormErrors(['floor_id']);
});

it('takes off sale with a reason shown in history', function () use ($as) {
    $as(Role::Director);
    livewire(ViewUnit::class, ['record' => $this->unit->getRouteKey()])
        ->callAction('takeOffSale', ['reason' => 'Резерв застройщика'])->assertHasNoActionErrors();
    expect($this->unit->fresh()->status)->toBe(UnitStatus::Unavailable);
    livewire(ViewUnit::class, ['record' => $this->unit->getRouteKey()])->assertSee('Резерв застройщика');
});
```

- [ ] **Step 2: Запустить — падают** — `php artisan test --filter='UnitResourceTest|MoneyTest'` → FAIL.
- [ ] **Step 3: Реализовать**
- [ ] **Step 4: Запустить — проходят** — `php artisan test` → PASS. Вручную открыть список и карточку `5-10` в браузере: план показывается при запущенном сайте (`npm run dev`).
- [ ] **Step 5: Commit** — `git add backend && git commit -m "Админка: помещения, карточка с историей, коммерческие лоты"`

---

### Task 11: Экраны цен и журнал изменений

**Files:**
- Create: `app/Filament/Pages/PricingSettings.php`, `app/Filament/Pages/BulkPricing.php`, их Blade-виды; `app/Filament/Resources/Activities/…` (журнал, только чтение)
- Test: `tests/Feature/PricingPagesTest.php`

**Interfaces:**
- Consumes: `BulkPriceChange` (задача 7), модели и пересчёт (задачи 2–3).
- Produces:
  - `PricingSettings` («Цены и условия», только руководитель): таблица этажей сверху вниз — ставка для квартир (жилые этажи) и для коммерции (`1`, `B`); быстрые поля групп «Этажи 2–8», «9 этаж», «Мансарда» — значение группы записывается в каждый этаж группы; поля рассрочки (`installment_down_min` 1…100, `installment_months` — строка «6, 12, 18, 24» → массив целых по возрастанию, `full_pay_discount` 0…50) и `terrace_coef` 0…1.
  - `BulkPricing` («Массовое изменение», только руководитель): форма — этажи (несколько), тип, режим («+/− %» или «новая ставка»), значение, «включая свои цены»; действие «Предпросмотр» показывает таблицу «код — было — стало» и итоги; действие «Применить» с подтверждением вызывает `apply`.
  - Журнал («Журнал изменений», только руководитель, только чтение): все записи activitylog — когда, кто, объект («Квартира 5-10», «Ставка: 5 этаж, квартиры», «Условия рассрочки»), поле: было → стало (суммы и ставки — через `Money::format`), причина; фильтры по типу объекта, пользователю, периоду; записи одного массового изменения сгруппированы по `batch_uuid`.

- [ ] **Step 1: Написать падающие тесты**

```php
// tests/Feature/PricingPagesTest.php
beforeEach(function () {
    $this->seed(ProjectSeeder::class);
    app(UnitImporter::class)->import(Project::current(), json_decode(file_get_contents(database_path('data/units.json')), true));
});
$director = fn () => test()->actingAs(User::factory()->withMfa()->create(['role' => Role::Director]));

it('is director-only', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Manager]));
    $this->get(PricingSettings::getUrl())->assertForbidden();
    $this->get(BulkPricing::getUrl())->assertForbidden();
});

it('sets a group rate on every floor of the group', function () use ($director) {
    $director();
    livewire(PricingSettings::class)->fillForm(['group_typ' => 5600])->call('save')->assertHasNoFormErrors();
    expect(Floor::whereIn('key', ['2', '8'])->get()->map->rate(UnitType::Apartment)->all())->toBe([5600, 5600])
        ->and(Unit::firstWhere('code', '2-10')->price)->toBe(449624);
});

it('validates terms', function () use ($director) {
    $director();
    livewire(PricingSettings::class)->fillForm(['installment_months' => '6, 12, 24'])->call('save')->assertHasNoFormErrors();
    expect(Project::current()->installment_months)->toBe([6, 12, 24]);
    livewire(PricingSettings::class)->fillForm(['installment_months' => 'abc', 'terrace_coef' => 1.5])
        ->call('save')->assertHasFormErrors(['installment_months', 'terrace_coef']);
});

it('previews then applies a bulk change', function () use ($director) {
    $director();
    livewire(BulkPricing::class)
        ->fillForm(['floors' => Floor::whereIn('key', ['5', '6', '7', '8'])->pluck('id')->all(), 'type' => 'apartment', 'mode' => 'percent', 'value' => 3])
        ->callAction('preview')->assertSee('5-10')->assertSee("454\u{00A0}843")
        ->callAction('apply');
    expect(Floor::firstWhere('key', '5')->rate(UnitType::Apartment))->toBe(5665);
});

it('shows rate changes in the journal to the director only', function () use ($director) {
    $director();
    Floor::firstWhere('key', '9')->rates()->where('unit_type', 'apartment')->first()->update(['rate_per_m2' => 6000]);
    livewire(ListActivities::class)->assertOk()->assertSee('Ставка: 9 этаж')->assertSee("6\u{00A0}000");
    $this->actingAs(User::factory()->create(['role' => Role::Manager]))
        ->get(ActivityResource::getUrl('index'))->assertForbidden();
});
```

- [ ] **Step 2: Запустить — падают** — `php artisan test --filter=PricingPagesTest` → FAIL.
- [ ] **Step 3: Реализовать**
- [ ] **Step 4: Запустить — проходят** — `php artisan test` → PASS.
- [ ] **Step 5: Commit** — `git add backend && git commit -m "Админка: ставки по этажам, условия рассрочки, массовое изменение, журнал"`

---

### Task 12: Шахматка

**Files:**
- Create: `app/Filament/Pages/Chessboard.php`, `resources/views/filament/pages/chessboard.blade.php`
- Test: `tests/Feature/ChessboardTest.php`

**Interfaces:**
- Consumes: `UnitPolicy::viewAny` (задача 10), `UnitResource::getUrl('view')`.
- Produces: страница «Шахматка» — первая в меню и стартовая для руководителя и менеджера. Свойства Livewire: `string $type = 'apartment'`, `?int $rooms = null`, `?string $status = null`. Строки — этажи выбранного типа сверху вниз (для квартир `M…2`, для коммерции `1`, `B`), колонки — позиции 1…максимум. Ячейка: атрибуты в порядке `data-code="…" data-dim="0|1"`, внутри номер, комнаты, площадь, цена; цвет — `UnitStatus::color()`; ячейки, не прошедшие фильтр, остаются на месте, но тусклые (`data-dim="1"`) — форма дома не ломается. Ячейка — ссылка на карточку помещения. Легенда статусов и счётчики по статусам над сеткой.

- [ ] **Step 1: Написать падающие тесты**

```php
// tests/Feature/ChessboardTest.php
beforeEach(function () {
    $this->seed(ProjectSeeder::class);
    app(UnitImporter::class)->import(Project::current(), json_decode(file_get_contents(database_path('data/units.json')), true));
    $this->actingAs(User::factory()->create(['role' => Role::Manager]));
});

it('draws all 120 apartments', function () {
    $html = livewire(Chessboard::class)->assertOk()->html();
    expect(substr_count($html, 'data-code="'))->toBe(120)
        ->and($html)->toContain('data-code="M-05"')
        ->and($html)->toContain(UnitResource::getUrl('view', ['record' => Unit::firstWhere('code', 'M-05')]));
});

it('dims what the filter excludes', function () {
    $html = livewire(Chessboard::class)->set('rooms', 4)->html();
    expect($html)->toMatch('/data-code="M-05"\s+data-dim="0"/')
        ->and($html)->toMatch('/data-code="M-08"\s+data-dim="0"/')
        ->and(substr_count($html, 'data-dim="1"'))->toBe(118);
});

it('switches to commercial floors', function () {
    Unit::factory()->onFloor('B')->create(['type' => UnitType::Commercial, 'area' => 200, 'price_area' => 200]);
    livewire(Chessboard::class)->set('type', 'commercial')->assertSee('Нижний уровень (−1)')->assertSee('B-01');
});
```

- [ ] **Step 2: Запустить — падают** — `php artisan test --filter=ChessboardTest` → FAIL.
- [ ] **Step 3: Реализовать**
- [ ] **Step 4: Запустить — проходят** — `php artisan test` → PASS. Вручную: шахматка на ширине 1280 и 390 px (на телефоне — горизонтальная прокрутка сетки).
- [ ] **Step 5: Commit** — `git add backend && git commit -m "Админка: шахматка"`

---

### Task 13: Модуль наличия на сайте

**Files:**
- Create: `src/scripts/inventory.ts`, `tests/site/inventory.test.ts`, `.env.example`
- Modify: `src/env.d.ts` (или создать: тип `PUBLIC_CRM_API`)

**Interfaces:**
- Consumes: `unitCode`, `PLAN_FLOORS` (задача 4), `zones`, `layoutById`, `PLANS` из `src/lib/data.ts`, `PRICE_PER_M2`, `INSTALLMENT` из `src/lib/site.ts`; формат API (задача 8).
- Produces:
  - `type PublicStatus = 'free' | 'reserved' | 'sold' | 'unavailable' | 'unknown'`
  - `interface UnitInfo { status: PublicStatus; price: number | null }`
  - `interface Inventory { live: boolean; units: Record<string, UnitInfo>; rates: Record<string, number | null> /* ключ этажа → ставка квартир */; installment: { downMin: number; months: number[]; fullPayDiscount: number } }`
  - `parseInventory(json: unknown): Inventory | null` — `null`, если нет `units`/`rates`/`installment`; неизвестный статус → `'unknown'`.
  - `fallbackInventory(): Inventory` — `live: false`, `units: {}`, ставки из `PRICE_PER_M2` по `PLAN_FLOORS`, условия из `INSTALLMENT`.
  - `unit(inv: Inventory, code: string, fallbackPrice: number): UnitInfo` — нет кода → `{ status: 'unknown', price: fallbackPrice }`.
  - `layoutOnFloor(inv: Inventory, layoutId: string, floorKey: string): { count: number; free: number | null; minFreePrice: number | null; firstFreeCode: string | null }` — `free: null`, когда `!inv.live`; `minFreePrice` — по свободным, а без живых данных — по всем. Цена помещения, которого нет в `inv.units`, — `Math.round(площадь планировки × inv.rates[floorKey])`.
  - `floorStats(inv: Inventory, floorKey: string): { count: number; free: number | null; minFreePrice: number | null }`
  - `statusLabel(s: PublicStatus): string` — «Свободна», «Забронирована», «Продана», «Не в продаже», `''` для `unknown`.
  - `INVENTORY_NOTE = 'Наличие уточняйте в отделе продаж'`
  - `loadInventory(opts?: { api?: string; fetchImpl?: typeof fetch; timeoutMs?: number; storage?: Pick<Storage, 'getItem' | 'setItem'>; now?: () => number }): Promise<Inventory>` — по умолчанию `api = import.meta.env.PUBLIC_CRM_API`, `timeoutMs = 5000`, `storage = sessionStorage`; кэш `lv:inv` на 30 с; пустой `api` → сразу `fallbackInventory()` без запроса; ошибка, тайм-аут или `parseInventory` → `null` → `fallbackInventory()`. Повторные вызовы на одной странице отдают один и тот же промис.

- [ ] **Step 1: Написать падающие тесты**

```ts
// tests/site/inventory.test.ts
const api = (over: Record<string, any> = {}) => ({
  installment: { down_min: 30, months: [6, 12, 18, 24], full_pay_discount: 5 },
  rates: { apartment: { '5': 5500, '9': 5800, M: 6200 }, commercial: { '1': null } },
  units: [
    { code: '5-10', status: 'sold', price: 441595 },
    { code: '5-13', status: 'free', price: 441595 },
    { code: '5-07', status: 'weird', price: 193160 },
  ],
  ...over,
});

test('parses live data', () => {
  const inv = parseInventory(api())!;
  expect(inv.live).toBe(true);
  expect(inv.units['5-13']).toEqual({ status: 'free', price: 441595 });
  expect(inv.units['5-07'].status).toBe('unknown');
  expect(inv.rates['5']).toBe(5500);
  expect(inv.installment).toEqual({ downMin: 30, months: [6, 12, 18, 24], fullPayDiscount: 5 });
  expect(parseInventory({})).toBeNull();
});
test('fallback uses build prices', () => {
  const inv = fallbackInventory();
  expect([inv.live, inv.rates['5'], inv.rates['9'], inv.rates['M']]).toEqual([false, 5500, 5800, 6200]);
});
test('missing code is unknown, never free', () =>
  expect(unit(parseInventory(api())!, '9-99', 123)).toEqual({ status: 'unknown', price: 123 }));
test('counts a layout on a floor', () => {
  expect(layoutOnFloor(parseInventory(api())!, 'b8029', '5')).toEqual({ count: 2, free: 1, minFreePrice: 441595, firstFreeCode: '5-13' });
  expect(layoutOnFloor(fallbackInventory(), 'b8029', '5')).toEqual({ count: 2, free: null, minFreePrice: 441595, firstFreeCode: null });
});
test('labels', () => expect(['free', 'sold', 'unknown'].map((s) => statusLabel(s as any))).toEqual(['Свободна', 'Продана', '']));

describe('loadInventory', () => {
  const store = () => { const m = new Map<string, string>(); return { getItem: (k: string) => m.get(k) ?? null, setItem: (k: string, v: string) => void m.set(k, v) }; };
  const ok = () => vi.fn(async () => new Response(JSON.stringify(api())));
  test('no api configured → fallback, no request', async () => {
    const f = ok();
    expect((await loadInventory({ api: '', fetchImpl: f, storage: store() })).live).toBe(false);
    expect(f).not.toHaveBeenCalled();
  });
  test('network error → fallback', async () =>
    expect((await loadInventory({ api: 'https://x', fetchImpl: vi.fn(async () => { throw new Error(); }), storage: store() })).live).toBe(false));
  test('hanging server → fallback after timeout', async () =>
    expect((await loadInventory({ api: 'https://x', fetchImpl: vi.fn(() => new Promise<Response>(() => {})), timeoutMs: 50, storage: store() })).live).toBe(false));
  test('caches for 30 s', async () => {
    const f = ok(); const s = store(); let t = 0;
    await loadInventory({ api: 'https://x', fetchImpl: f, storage: s, now: () => t });
    t = 29_000; await loadInventory({ api: 'https://x', fetchImpl: f, storage: s, now: () => t });
    expect(f).toHaveBeenCalledTimes(1);
    t = 31_000; await loadInventory({ api: 'https://x', fetchImpl: f, storage: s, now: () => t });
    expect(f).toHaveBeenCalledTimes(2);
  });
});
```

Промис на страницу кэшируется в модуле — в тестах сбрасывать его между вызовами экспортом `resetInventory()` (только для тестов) или передачей `storage`/`now`, которые отключают общий промис. Выбор за исполнителем; тесты выше должны проходить.

- [ ] **Step 2: Запустить — падают** — `npm test` → FAIL.
- [ ] **Step 3: Реализовать `inventory.ts`; `.env.example` с `PUBLIC_CRM_API=` и комментарием «адрес сервера, например https://crm.retanplaza.tj; пусто — сайт без живого наличия»**
- [ ] **Step 4: Запустить — проходят** — `npm test` → PASS; `npx astro check` → без ошибок в новых файлах.
- [ ] **Step 5: Commit** — `git add src/scripts/inventory.ts src/env.d.ts tests/site/inventory.test.ts .env.example && git commit -m "Сайт: модуль живого наличия с запасными данными"`

---

### Task 14: План этажа показывает статусы

**Files:**
- Modify: `src/pages/etazh/index.astro`

**Interfaces:**
- Consumes: `loadInventory`, `unit`, `floorStats`, `statusLabel`, `INVENTORY_NOTE` (задача 13), `unitCode` (задача 4).

Что меняется:
- Убрать `PXM`; ставка этажа — `inv.rates[state.floor]`.
- В `paint()` для каждой зоны `i` текущего этажа: `code = unitCode(state.floor, i)`, `info = unit(inv, code, ценаИзРазметки)`; классы зоны `is-reserved`, `is-sold`, `is-unavailable`; подпись в `aria-label` дополняется статусом; цена, взнос и платёж в карточке — от `info.price` и `inv.installment`.
- Карточка выбранной квартиры: новая строка `data-out="status"` со `statusLabel`; для проданной/снятой — кнопка «Подробнее» остаётся, цена приглушена.
- Чипы комнат: при `inv.live` число — свободные этого типа на этаже; новый чип «Только свободные» (`data-free-only`) виден только при `inv.live`.
- Под планом — `INVENTORY_NOTE`, когда `!inv.live`.
- Стили: продана — зона и подпись площади приглушены (прозрачность ~0.35), бронь — штриховка, снята — как продана; цвета из `global.css`, без новых шрифтов.
- Страница рисуется сразу по данным сборки, живые данные перерисовывают её, когда придут.

- [ ] **Step 1: Сборка до изменений** — `npm run build` → проходит (точка отсчёта).
- [ ] **Step 2: Внести изменения**
- [ ] **Step 3: Проверить без сервера** — `npm run dev`, открыть `/etazh/#f=5`: всё как раньше, под планом «Наличие уточняйте в отделе продаж», чипа «Только свободные» нет, цены прежние (`b8029` — 441 595).
- [ ] **Step 4: Проверить с сервером** — в админке снять `5-10` с продажи, `5-13` — оставить; запустить `PUBLIC_CRM_API=https://<домен lerd> npm run dev`; на `/etazh/#f=5` зона `5-10` приглушена, в карточке «Не в продаже», чип «2-комн.» показывает на одну меньше, «Только свободные» скрывает её; сменить ставку этажа 5 в админке → через ≤ 30 с после перезагрузки цена новая. Остановить сервер lerd → страница работает по данным сборки с пометкой.
- [ ] **Step 5: Тесты и сборка** — `npm test && npm run build` → PASS.
- [ ] **Step 6: Commit** — `git add src/pages/etazh/index.astro src/styles/global.css && git commit -m "Сайт: статусы и живые цены на плане этажа"`

---

### Task 15: Страница планировки показывает наличие

**Files:**
- Modify: `src/pages/kvartira/[id].astro`

**Interfaces:**
- Consumes: `loadInventory`, `layoutOnFloor`, `INVENTORY_NOTE` (задача 13).

Что меняется:
- Убрать `PXM` и жёсткие `0.95`, `0.7`, `24`: скидка, минимальный взнос и сроки — из `inv.installment` (кнопки сроков перерисовываются по `inv.installment.months`; самый длинный срок — по умолчанию).
- На каждом чипе этажа при `inv.live` — число свободных этой планировки (`data-free`); этаж без свободных — класс `is-soldout`, `aria-label` «…, свободных нет», остаётся кликабельным.
- Цена на выбранном этаже — `minFreePrice`; если свободных нет — цена приглушена и подпись «Все квартиры этой планировки на этаже проданы».
- Текст брони в WhatsApp: «…, кв. {firstFreeCode}, …», когда код известен.
- `INVENTORY_NOTE` под ценой, когда `!inv.live`.
- Текст «закрепляется за вами на 7 дней» не трогаем (срок брони придёт из настроек на этапе 2).

- [ ] **Step 1: Внести изменения**
- [ ] **Step 2: Проверить без сервера** — `/kvartira/b8029/#f=5`: цена 441 595, рассрочка считает как раньше (взнос 30 %, 24 мес.), «Оплата сразу · скидка 5%» при 100 %.
- [ ] **Step 3: Проверить с сервером** — снять `5-10` и `5-13` → на чипе «5» `is-soldout`, подпись «проданы»; вернуть `5-13` → цена 441 595, в WhatsApp-тексте «кв. 5-13»; поменять сроки в «Цены и условия» на `6, 12` → кнопок две, по умолчанию 12.
- [ ] **Step 4: Тесты и сборка** — `npm test && npm run build` → PASS.
- [ ] **Step 5: Commit** — `git add "src/pages/kvartira/[id].astro" src/styles/global.css && git commit -m "Сайт: наличие и условия рассрочки на странице планировки"`

---

### Task 16: Главная и «Семейный выбор»

**Files:**
- Modify: `src/pages/index.astro`, `src/pages/semya/index.astro`

**Interfaces:**
- Consumes: `loadInventory`, `floorStats`, `layoutOnFloor` (задача 13).

Что меняется:
- Главная, полосы этажей на фасаде: при `inv.live` подпись `«{этаж} · свободно {free} из {count} · от {minFreePrice} сомони»`; без живых данных — как сейчас.
- Главная, карточки «Цены и рассрочка»: «от» — минимальная цена свободных квартир с этим числом комнат; если таких нет — «нет в продаже». Блоки «0 %» и «−5 %» — из `inv.installment`.
- «Семейный выбор»: у каждого сохранённого `планировка@этаж` — строка «Свободно N» / «На этаже нет свободных» и актуальная `minFreePrice`; без живых данных — без строки, с `INVENTORY_NOTE` один раз над списком.

- [ ] **Step 1: Внести изменения**
- [ ] **Step 2: Проверить без сервера и с сервером** — главная: подпись этажа 5 «5 этаж · свободно 14 из 14 · от …»; снять две квартиры на 5-м → «12 из 14». «Семейный выбор» с `b8029@5` → «Свободно 2».
- [ ] **Step 3: Тесты и сборка** — `npm test && npm run build` → PASS; `npm run build:preview` → PASS (превью собирается с относительными путями).
- [ ] **Step 4: Commit** — `git add src/pages/index.astro src/pages/semya/index.astro && git commit -m "Сайт: живое наличие на главной и в семейном выборе"`

---

### Task 17: Резервные копии, планировщик, запуск на Hostinger, README

**Files:**
- Modify: `backend/routes/console.php` (расписание), `backend/config/backup.php`, `backend/.env.example`, `README.md`
- Create: `backend/README.md`
- Test: `backend/tests/Feature/ScheduleTest.php`

**Interfaces:**
- Produces:
  - Расписание: `queue:work --stop-when-empty --max-time=50` каждую минуту без наложения; `backup:run` ежедневно в 03:00; `backup:clean` ежедневно в 03:30; `activitylog:clean` не запускается (история хранится всегда).
  - Резервная копия: база + `storage/app/public` (планы лотов); хранить 30 дней; диски из `BACKUP_DISKS` (по умолчанию `local`; для копии вне сервера — второй диск, например S3-совместимый, ключи в `.env`).
  - `backend/README.md`: запуск локально через lerd; развёртывание на Hostinger — поддомен (например `crm.<домен>`) с корнем `backend/public`, PHP ≥ 8.3, MySQL на `127.0.0.1:3306`, ключи `.env` (`APP_KEY`, `DB_*`, `SITE_URL`, `SITE_ORIGINS`, `CRM_PROJECT`, `BACKUP_DISKS`), cron-строка, `php artisan migrate --force`, `db:seed --class=ProjectSeeder --force`, `units:import`, `crm:user <почта> --role=director`, `optimize`. Как обновлять (`git pull`, `composer install --no-dev`, `migrate --force`, `optimize`).
  - Корневой `README.md`: раздел «Система продаж» (что где, ссылка на `backend/README.md` и спецификацию); в «Где что менять» — цены и рассрочка теперь в админке, `site.ts` — запасные значения для сайта без сервера; строка про `PUBLIC_CRM_API`; команды `npm run units`, `npm test`; убрать абзац про ручное дублирование `PXM`; в «Что дальше» отметить этап 1.

- [ ] **Step 1: Написать падающий тест**

```php
// tests/Feature/ScheduleTest.php
it('schedules queue, backups and cleanup', function () {
    $events = collect(app(Schedule::class)->events())->map(fn ($e) => [$e->command, $e->expression]);
    expect($events->first(fn ($e) => str_contains($e[0], 'queue:work --stop-when-empty'))[1])->toBe('* * * * *')
        ->and($events->first(fn ($e) => str_contains($e[0], 'backup:run'))[1])->toBe('0 3 * * *')
        ->and($events->first(fn ($e) => str_contains($e[0], 'backup:clean'))[1])->toBe('30 3 * * *')
        ->and(config('backup.cleanup.default_strategy.keep_all_backups_for_days'))->toBe(30);
});
```

- [ ] **Step 2: Запустить — падает** — `php artisan test --filter=ScheduleTest` → FAIL.
- [ ] **Step 3: Реализовать расписание и настройки копий; написать оба README**
- [ ] **Step 4: Проверить** — `php artisan test` → PASS; `php artisan backup:run --only-db` локально создаёт архив; `npm test && npm run build` → PASS.
- [ ] **Step 5: Commit** — `git add backend README.md && git commit -m "Система продаж: резервные копии, планировщик, инструкция по запуску на Hostinger"`
