# Система продаж, этап 2: заявки, клиенты, брони, оформление продажи — план реализации

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Заявки с сайта и вручную, клиенты без дублей, воронка, брони со сроком и задатком, упрощённая сделка с согласованием скидки, уведомления в Telegram, «Задачи на сегодня»; на сайте — форма заявки, коды WhatsApp-кликов, `/kommercia/`, `/privacy/`, аналитика.

**Architecture:** Сервер — тот же Laravel 13 + Filament 5 в `backend/`. Правила продаж живут в сервисах (`app/Services/{Clients,Leads,Bookings,Deals,Sales,Telegram}`), Filament только вызывает их. Сервисы меняют статус помещения в транзакции с блокировкой строки помещения, а база дополнительно не даёт двух активных броней и двух живых сделок на одно помещение (уникальные вычисляемые столбцы). Telegram получает события после коммита через очередь, так что сбой Telegram ничего не теряет. Сайт остаётся статическим: формы и счётчики появляются, только когда заданы `PUBLIC_CRM_API` и номера счётчиков.

**Tech Stack:** PHP 8.3+ (локально 8.5 через lerd), Laravel 13, Filament 5.12, spatie/laravel-activitylog 4.12, Pest 4, MySQL 8; Telegram Bot API через `Illuminate\Support\Facades\Http` (без отдельной библиотеки); Astro 7, TypeScript, Vitest.

**Spec:** `docs/superpowers/specs/2026-12-16-sales-system-stage2-design.md` (дальше — «описание этапа»), основа — `docs/superpowers/specs/2026-12-16-sales-system-design.md`. Исполнитель читает оба.

## Global Constraints

- Сайт — `frontend/`, сервер — `backend/`. Команды сервера — в `backend/` через шимы lerd (`php artisan test` — весь набор). Команды сайта — в `frontend/` (`npm test`, `npm run build`).
- Ветка `feature/sales-stage2`. Коммиты — от имени пользователя (настроенный git), **без** строки `Co-Authored-By`, сообщения по-русски с префиксом «Сервер:», «Сайт:» или «Документы:». `git add` — только перечисленные пути, никогда `git add -A`.
- Всё из этапа 1 сохраняет поведение: роли, MFA руководителя, журнал, цены, кэш наличия, CORS, ограничение `public-api` 300/мин, запасные данные сайта.
- Деньги — целые сомони (`unsignedBigInteger`), площади — `decimal(8,2)`, проценты — целые. Округление — `round()` (половина вверх) в PHP, `Math.round` в JS. Формат денег — `App\Support\Money::format` («441 595»), площадь — с запятой («80,29 м²»), дата и время в админке и Telegram — `d.m.Y H:i`, часовой пояс `Asia/Dushanbe`.
- Телефон хранится нормализованным: `+` и 8–15 цифр; номер Таджикистана — `+992` и ровно 9 цифр. Нормализация только через `App\Support\Phone::normalize`.
- Настройки по умолчанию: срок брони **7** дней, максимальный срок брони менеджера **14** дней, лимит своей скидки менеджера **0 %**. Скидка при полной оплате, минимальный взнос и разрешённые сроки рассрочки — из настроек этапа 1 (5 %, 30 %, `[6, 12, 18, 24]`).
- Статусы помещения «Бронь», «Продано», «Сдано» ставят только `BookingService` и `DealService` через `StatusChanger::apply`. Ручная смена (`StatusChanger::change`) остаётся только «Свободно ↔ Не в продаже».
- Каждое действие сервиса продаж — в `DB::transaction`, помещение перечитывается `Unit::whereKey($id)->lockForUpdate()->first()`; решения принимаются по перечитанной строке, а не по модели, пришедшей из формы.
- Нарушение правила продаж — исключение `App\Exceptions\ActionRefused` с русским текстом для человека. Действия Filament ловят его и показывают уведомление `danger` с этим текстом; ничего не сохраняется.
- События для Telegram реализуют `Illuminate\Contracts\Events\ShouldDispatchAfterCommit`. Отправка — только задачей `App\Jobs\SendTelegram` в очереди. Тесты никогда не ходят в сеть: `Http::preventStrayRequests()` в `tests/TestCase.php`.
- Переменные Telegram в `backend/.env`: `TELEGRAM_BOT_TOKEN`, `TELEGRAM_BOT_USERNAME`, `TELEGRAM_GROUP_CHAT_ID`, `TELEGRAM_WEBHOOK_SECRET`. Пустой токен или пустая группа — уведомления выключены, остальное работает. Значения не коммитятся.
- Публичный API не отдаёт персональных данных: ни имени, ни телефона, ни комментария, ни id клиента.
- Частота: `POST /api/v1/leads` — 10 в час на IP; `POST /api/v1/wa-clicks` — 60 в минуту на IP.
- Адреса админки (их строят ссылки в Telegram): `/admin/clients/{id}`, `/admin/leads/{id}`, `/admin/bookings/{id}`, `/admin/deals/{id}`, страницы `/admin/tasks` и `/admin/telegram`. Ресурсы в группе меню «Продажи».
- Журнал: каждая новая модель пишет изменения через `LogsActivity` (`logOnlyDirty`, `dontSubmitEmptyLogs`); `ActivityPresenter` получает русские названия новых объектов и полей. Имя, телефон и комментарий заявки в журнал **не** пишутся; имя, телефоны и заметки клиента пишутся только с объектом «Клиент» (их стирает удаление по просьбе).
- Сайт без `PUBLIC_CRM_API`: ни форм, ни кнопок «Перезвоните мне», ни записи кликов; все кнопки ведут в WhatsApp, как сейчас. Без номеров счётчиков не грузится ни один скрипт аналитики.
- Планировщик: `sales:tick` каждые 5 минут (`withoutOverlapping(5)`, `Asia/Dushanbe`).

## Review Focus

1. **Одна и та же заявка дважды** (двойной клик, две вкладки, номер в разной записи `+992 93…` и `93…`) — один клиент, две заявки, без ошибки 500 на уникальном телефоне. Тест: задача 4, `merges two submissions with differently written phones`.
2. **Бронь истекает, пока её сделка на согласовании** — бронь не снимается и помещение не освобождается, иначе одобренная сделка продаст свободное помещение. Тест: задача 8, `leaves a booking with a pending deal alone`.
3. **Клиент, удалённый по просьбе, пишет снова** — его номер заводит нового клиента, к удалённой карточке ничего не прицепляется. Тест: задача 12, `starts a new client when an erased client comes back`.
4. **Сервер не ответил на форму** (таймаут, 5xx, 429) — посетитель видит «Не удалось отправить» и WhatsApp с уже заполненным текстом заявки, а не вечную загрузку. Тест: задача 16, `gives up after the timeout` и `builds the WhatsApp fallback text`.
5. **Номер не из Таджикистана** (+7, +90, +971) — принимается формой и сервером, склеивается с тем же клиентом, у чужого клиента скрыт частично. Тесты: задача 1 (`normalizes phones`, `formats and masks`), задача 16 (`builds full numbers for other countries`).

---

## Файлы

**Сервер (`backend/`):**

| Файл | Отвечает за |
| --- | --- |
| `app/Enums/{LeadType,LeadStatus,LeadSource,LostReason,BookingStatus,DepositMethod,DealStatus,DealKind,PaymentMethod,DiscountType,ApprovalReason}.php` | справочники с русскими подписями |
| `app/Support/{Phone,PhoneDisplay,SalesAccess}.php` | нормализация и показ телефона, «чей клиент» |
| `app/Exceptions/ActionRefused.php` | отказ по правилу продаж |
| `lang/ru/validation.php` | русские сообщения проверки |
| `app/Models/{Client,ClientPhone,Lead,WaClick,Booking,Deal}.php` | модели, журнал |
| `app/Services/Clients/{ClientDirectory,ClientEraser}.php` | поиск и создание по телефону, назначение, удаление по просьбе |
| `app/Services/Leads/{LeadIntake,LeadFunnel}.php` | приём заявок, воронка |
| `app/Services/Bookings/BookingService.php` | брони |
| `app/Services/Deals/{DealInput,DealPricing,DealQuote,DealService}.php` | сделки |
| `app/Services/Sales/SalesSweeper.php`, `app/Console/Commands/SalesTick.php` | истечение броней, напоминания |
| `app/Services/Tasks/TodayTasks.php` | «Задачи на сегодня» |
| `app/Events/{LeadReceived,BookingExpired,BookingNeedsDecision,BookingEndingSoon,ContactDue,DealSubmitted,DealActivated}.php` | события для уведомлений |
| `app/Services/Telegram/{TelegramClient,TelegramMessages,TelegramLinker}.php`, `app/Jobs/SendTelegram.php`, `app/Listeners/TelegramNotifier.php` | Telegram |
| `app/Http/Controllers/Api/{StoreLeadController,StoreWaClickController,TelegramWebhookController}.php`, `app/Http/Requests/LeadPayload.php` | API |
| `app/Console/Commands/TelegramWebhook.php` | регистрация webhook |
| `app/Policies/{ClientPolicy,LeadPolicy,BookingPolicy,DealPolicy}.php` | права |
| `app/Filament/Resources/{Clients,Leads,Bookings,Deals}/…` | ресурсы админки |
| `app/Filament/Pages/{TodayTasksPage,TelegramLink}.php` + `resources/views/filament/pages/{today-tasks,telegram-link}.blade.php` | свои экраны |

**Сайт (`frontend/`):**

| Файл | Отвечает за |
| --- | --- |
| `src/lib/phone.ts` | коды стран, маска +992, полный номер |
| `src/scripts/inventory.ts` | плюс срок брони и коммерческие лоты |
| `src/scripts/attribution.ts` | UTM и referrer первого захода (30 дней), id счётчиков |
| `src/scripts/lead-form.ts`, `src/components/LeadModal.astro` | форма заявки |
| `src/scripts/wa-track.ts` | коды кликов WhatsApp |
| `src/scripts/kommercia-view.ts`, `src/pages/kommercia/index.astro`, `src/pages/privacy/index.astro` | новые страницы |
| `src/scripts/analytics.ts`, `src/components/Analytics.astro` | счётчики и цели |
| `tests/site/{phone,attribution,lead-form,wa-track,kommercia-view,analytics}.test.ts` | тесты сайта |

**Документы:** `docs/manager-guide.md` (инструкция менеджера), `backend/README.md`, `frontend/README.md`.

---

### Task 1: Справочники, телефон, русские сообщения проверки

**Files:**
- Create: `backend/app/Enums/{LeadType,LeadStatus,LeadSource,LostReason,BookingStatus,DepositMethod,DealStatus,DealKind,PaymentMethod,DiscountType,ApprovalReason}.php`, `backend/app/Support/Phone.php`, `backend/app/Exceptions/ActionRefused.php`, `backend/lang/ru/validation.php`
- Test: `backend/tests/Unit/PhoneTest.php`, `backend/tests/Unit/EnumsTest.php` (дополнить), `backend/tests/Feature/ValidationLangTest.php`

**Interfaces:**
- Produces: перечисления (строковые, значения ниже) с `label(): string`; у `LeadStatus`, `BookingStatus`, `DealStatus` ещё `color(): string` (цвета Filament: `gray`, `info`, `warning`, `success`, `danger`). `LeadStatus::isOpen(): bool` — `New`, `InProgress`, `Showing`.
  - `LeadType`: `Callback='callback'` «Перезвонить», `Visit='visit'` «Записаться на показ», `Booking='booking'` «Забронировать», `Prices='prices'` «Прислать цены и планировки», `Commercial='commercial'` «Коммерческое помещение».
  - `LeadStatus`: `New='new'` «Новая», `InProgress='in_progress'` «В работе», `Showing='showing'` «Показ назначен», `Booked='booked'` «Бронь», `Deal='deal'` «Сделка», `Lost='lost'` «Отказ».
  - `LeadSource`: `Site='site'` «Сайт», `WhatsApp='whatsapp'` «WhatsApp», `Call='call'` «Звонок», `Office='office'` «Офис», `Referral='referral'` «Рекомендация», `Other='other'` «Другое».
  - `LostReason`: `Expensive='expensive'` «Дорого», `WrongFloor='wrong_floor'` «Не тот этаж», `BoughtElsewhere='bought_elsewhere'` «Купил в другом месте», `Unreachable='unreachable'` «Не дозвонились», `Other='other'` «Другое».
  - `BookingStatus`: `Active='active'` «Активна», `Expired='expired'` «Истекла», `Cancelled='cancelled'` «Снята», `Converted='converted'` «Перешла в сделку».
  - `DepositMethod`: `Cash='cash'` «Наличные», `Transfer='transfer'` «Перевод», `Other='other'` «Другое».
  - `DealStatus`: `Pending='pending'` «На согласовании», `Active='active'` «Действует», `Rejected='rejected'` «Отклонена», `Terminated='terminated'` «Расторгнута», `Completed='completed'` «Завершена».
  - `DealKind`: `Sale='sale'` «Продажа», `Lease='lease'` «Аренда». `PaymentMethod`: `Full='full'` «Сразу», `Installment='installment'` «Рассрочка». `DiscountType`: `Amount='amount'` «Сумма», `Percent='percent'` «Процент».
  - `ApprovalReason`: `DiscountOverLimit='discount_over_limit'` «Скидка сверх лимита», `NoListPrice='no_list_price'` «Нет цены по прайсу», `Lease='lease'` «Аренда: ставка не из прайса», `DownPaymentBelowMin='down_payment_below_min'` «Первый взнос ниже минимума», `MonthsNotAllowed='months_not_allowed'` «Срок рассрочки не из разрешённых».
- Produces: `Phone::normalize(string $raw): ?string`, `Phone::format(string $phone): string`, `Phone::mask(string $phone): string`; `class ActionRefused extends \RuntimeException`.

- [ ] **Step 1: Написать падающие тесты**

```php
// tests/Unit/PhoneTest.php
it('normalizes phones', fn (string $raw, ?string $expected) => expect(Phone::normalize($raw))->toBe($expected))->with([
    ['+992 93 123-45-67', '+992931234567'],
    ['93 123 45 67', '+992931234567'],
    ['992931234567', '+992931234567'],
    ['00992931234567', '+992931234567'],
    ['+7 916 123-45-67', '+79161234567'],
    ['+90 532 123 45 67', '+905321234567'],
    ['+992 93 123 45', null],
    ['12345', null],
    ['телефон', null],
]);

it('formats and masks', function () {
    expect(Phone::format('+992931234567'))->toBe('+992 93 123 45 67')
        ->and(Phone::mask('+992931234567'))->toBe('+992 93 ••• •• 67')
        ->and(Phone::format('+79161234567'))->toBe('+79161234567')
        ->and(Phone::mask('+79161234567'))->toBe('+7916 ••• 67');
});

// tests/Unit/EnumsTest.php — дописать
it('labels sales enums in Russian', function () {
    expect(LeadType::Prices->label())->toBe('Прислать цены и планировки')
        ->and(LeadStatus::Showing->label())->toBe('Показ назначен')
        ->and(LeadStatus::Showing->isOpen())->toBeTrue()
        ->and(LeadStatus::Booked->isOpen())->toBeFalse()
        ->and(BookingStatus::Converted->label())->toBe('Перешла в сделку')
        ->and(DealStatus::Pending->label())->toBe('На согласовании')
        ->and(ApprovalReason::NoListPrice->label())->toBe('Нет цены по прайсу')
        ->and(LostReason::BoughtElsewhere->label())->toBe('Купил в другом месте');
});

// tests/Feature/ValidationLangTest.php
it('speaks Russian in validation', function () {
    $v = Validator::make(['name' => '', 'n' => 200], ['name' => 'required', 'n' => 'integer|max:100'], [], ['name' => 'имя', 'n' => 'срок']);
    expect($v->errors()->first('name'))->toBe('Заполните поле «имя».')
        ->and($v->errors()->first('n'))->toBe('Поле «срок» — не больше 100.');
});
```

- [ ] **Step 2: Запустить — падают** — `php artisan test --filter='PhoneTest|EnumsTest|ValidationLangTest'` → FAIL.
- [ ] **Step 3: Реализовать.** `Phone::normalize`: оставить цифры и ведущий `+`; `00…` → `+…`; без `+`: 9 цифр → `+992…`, иначе `+` + цифры; номер на `+992` обязан иметь ровно 9 цифр после кода; всего 8–15 цифр, иначе `null`. `format` разбивает только `+992` (`+992 XX XXX XX XX`), остальные отдаёт как есть. `mask`: `+992 XX ••• •• NN`; для остальных — `+` и первые 4 цифры, ` ••• `, последние 2. `lang/ru/validation.php` — сообщения для правил, которые используются в этапе 2: `required`, `required_if`, `accepted`, `integer`, `numeric`, `string`, `max` (numeric/string), `min` (numeric/string), `in`, `date`, `date_format`, `after`, `after_or_equal`, `regex`, `array`, `distinct`, `gte`, `lte`, `unique`, `exists` — в стиле «Заполните поле «:attribute».», «Поле «:attribute» — не больше :max.».
- [ ] **Step 4: Запустить — проходят** — `php artisan test` → PASS.
- [ ] **Step 5: Commit** — `git add backend/app/Enums backend/app/Support/Phone.php backend/app/Exceptions/ActionRefused.php backend/lang backend/tests && git commit -m "Сервер: справочники продаж, нормализация телефона, русские сообщения проверки"`

---

### Task 2: Настройки брони и скидки, срок брони в API

**Files:**
- Create: `backend/database/migrations/2026_12_17_000001_add_sales_settings_to_projects_table.php`
- Modify: `backend/app/Models/Project.php` (`logOnly`), `backend/app/Filament/Pages/PricingSettings.php`, `backend/app/Filament/Resources/Activities/ActivityPresenter.php`, `backend/app/Services/Inventory/InventorySnapshot.php`
- Test: `backend/tests/Feature/PricingPagesTest.php`, `backend/tests/Feature/InventoryApiTest.php` (дополнить)

**Interfaces:**
- Produces: столбцы `projects.booking_days` (`unsignedTinyInteger`, 7), `projects.booking_max_days` (14), `projects.manager_discount_limit` (0). Ответ `GET /api/v1/inventory` получает поле верхнего уровня `"booking_days": 7`.

- [ ] **Step 1: Написать падающие тесты**

```php
// PricingPagesTest.php — дописать (руководитель с MFA, как в соседних тестах)
it('saves booking and discount settings with a journal entry', function () {
    livewire(PricingSettings::class)
        ->fillForm(['booking_days' => 10, 'booking_max_days' => 20, 'manager_discount_limit' => 3])
        ->call('save')->assertHasNoFormErrors();
    expect(Project::current()->only('booking_days', 'booking_max_days', 'manager_discount_limit'))
        ->toBe(['booking_days' => 10, 'booking_max_days' => 20, 'manager_discount_limit' => 3])
        ->and(Activity::forSubject(Project::current())->latest('id')->first()->properties['attributes'])
        ->toHaveKey('booking_days', 10);
});

it('refuses a manager maximum shorter than the default term', function () {
    livewire(PricingSettings::class)
        ->fillForm(['booking_days' => 10, 'booking_max_days' => 5])
        ->call('save')->assertHasFormErrors(['booking_max_days']);
});

// InventoryApiTest.php — дописать
it('publishes the booking term', function () {
    Project::current()->update(['booking_days' => 9]);
    $this->getJson('/api/v1/inventory')->assertOk()->assertJsonPath('booking_days', 9);
});
```

- [ ] **Step 2: Запустить — падают.**
- [ ] **Step 3: Реализовать.** Новая секция формы «Брони и скидки» после «Условия рассрочки», плоские ключи `booking_days` (1–60, «Срок брони по умолчанию, дней»), `booking_max_days` (≥ `booking_days`, ≤ 90, «Максимальный срок брони менеджера, дней»), `manager_discount_limit` (0–50, «Лимит своей скидки менеджера, %»). Поля входят в снимок условий страницы (`currentTerms`), чтобы правка попадала в проверку «кто-то изменил раньше вас» и в журнал. Подписи полей в `ActivityPresenter` — те же тексты.
- [ ] **Step 4: Запустить — проходят** — `php artisan test` → PASS.
- [ ] **Step 5: Commit** — `git add backend/database/migrations backend/app/Models/Project.php backend/app/Filament backend/app/Services/Inventory backend/tests && git commit -m "Сервер: настройки брони и лимита скидки, срок брони в API наличия"`

---

### Task 3: Клиенты и заявки — модели, приём, воронка

**Files:**
- Create: миграции `clients`, `client_phones`, `wa_clicks`, `leads`; `backend/app/Models/{Client,ClientPhone,Lead,WaClick}.php`; фабрики `ClientFactory`, `LeadFactory`; `backend/app/Services/Clients/ClientDirectory.php`, `backend/app/Services/Leads/{LeadIntake,LeadFunnel}.php`, `backend/app/Support/SalesAccess.php`, `backend/app/Events/LeadReceived.php`
- Modify: `backend/tests/Pest.php` (общие помощники)
- Test: `backend/tests/Feature/Sales/LeadIntakeTest.php`, `backend/tests/Feature/Sales/LeadFunnelTest.php`

**Interfaces:**
- Produces, таблицы:
  - `clients`: `name` string(100), `notes` text null, `source` string null, `manager_id` FK users null (`nullOnDelete`), `next_contact_at` datetime null (индекс), `contact_reminded_at` datetime null, `erased_at` datetime null, timestamps.
  - `client_phones`: `client_id` FK cascade, `phone` string(16) **unique**.
  - `wa_clicks`: `code` char(4) (индекс), `page` string(255) null, `unit_code` string(10) null, `layout` string(20) null, `utm_source|utm_medium|utm_campaign|utm_content|utm_term` string(100) null, `created_at` (индекс), без `updated_at`.
  - `leads`: `client_id` FK (restrict), `type`, `status` (индекс), `source`, `name` string(100) null, `phone` string(16) null, `comment` text null, `unit_id` FK null, `unit_code` string(10) null, `layout` string(20) null, `floor` string(3) null, `visit_at` datetime null, `showing_at` datetime null, `lost_reason` null, `lost_note` string(255) null, `page` string(255) null, `referrer` string(500) null, пять `utm_*` string(100) null, `ym_uid` string(40) null, `ga_cid` string(60) null, `wa_click_id` FK null, `created_by` FK users null, timestamps.
- Produces, модели: `Client` (`phones()`, `leads()`, `manager()`, scope `notErased()`, `primaryPhone(): ?string`; при смене `next_contact_at` обнуляет `contact_reminded_at`; журнал — `name`, `notes`, `manager_id`, `next_contact_at`). `Lead` (`client()`, `unit()`, `waClick()`, `creator()`; журнал — только `type`, `status`, `lost_reason`, `lost_note`, `showing_at`). `WaClick`.
- Produces, сервисы:
  - `ClientDirectory::findOrCreate(string $phone, string $name, ?LeadSource $source): Client` — `$phone` уже нормализован; ищет среди телефонов, иначе создаёт клиента с телефоном; при `UniqueConstraintViolationException` перечитывает и возвращает найденного.
  - `ClientDirectory::assign(Client $client, ?User $manager, User $by): void` — только руководитель (иначе `ActionRefused`), `$manager` — пользователь с ролью «менеджер» или `null`.
  - `LeadIntake::fromSite(array $data): Lead` — ключи как в API (задача 4); источник `Site`, статус `New`; код помещения находит `unit_id`; после коммита — событие `LeadReceived`.
  - `LeadIntake::manual(array $data, User $by): Lead` — ключи `name`, `phone` (сырой), `type` (`LeadType`), `source` (`LeadSource`, не `Site`), `comment`, `unit_id`, `wa_click_id`, `manager_id` (учитывается только от руководителя). Статус `InProgress` (*решение плана:* разговор с клиентом уже идёт). Неназначенный клиент становится клиентом менеджера `$by`; от руководителя — клиентом `manager_id`, если он указан. Клик WhatsApp копирует в заявку `page`, `unit_code`, `layout` и `utm_*`. События нет.
  - `LeadFunnel::take(Lead $lead, User $manager): void` — только менеджер и только неназначенный клиент, иначе `ActionRefused` («Заявку уже ведёт {имя}»); клиент становится его, заявка `New` → `InProgress`.
  - `LeadFunnel::move(Lead $lead, LeadStatus $to, User $by, array $details = []): void` — вручную только в `InProgress`, `Showing`, `Lost`. `Showing` требует `$details['showing_at']` и ставит его же клиенту в `next_contact_at`; `Lost` требует `$details['lost_reason']`, а для `Other` — непустой `$details['lost_note']`. Из `Booked` — только в `Lost`; из `Deal` — никуда. Права — `SalesAccess::canWorkClient`.
  - `SalesAccess::canWorkClient(User $user, Client $client): bool` — руководитель всегда; менеджер — если клиент его или неназначенный; администратор — никогда; удалённый клиент — никто.
  - `LeadReceived` — `public Lead $lead`, `ShouldDispatchAfterCommit`.
- Produces, помощники тестов в `tests/Pest.php`: `seedSales(): void` (проект + импорт `database/data/units.json`), `director(): User` (с MFA), `manager(string $name = 'Менеджер'): User`, `clientWith(string $phone = '+992931234567', ?User $manager = null, string $name = 'Фарход'): Client`.

- [ ] **Step 1: Написать падающие тесты**

```php
// tests/Feature/Sales/LeadIntakeTest.php
beforeEach(fn () => seedSales());

it('creates a client and a new lead from the site', function () {
    Event::fake([LeadReceived::class]);
    $lead = app(LeadIntake::class)->fromSite(['type' => 'booking', 'name' => 'Фарход', 'phone' => '93 123 45 67',
        'unit_code' => '5-07', 'utm_source' => 'instagram', 'page' => '/kvartira/b6329/']);
    expect($lead->status)->toBe(LeadStatus::New)->and($lead->source)->toBe(LeadSource::Site)
        ->and($lead->unit->code)->toBe('5-07')
        ->and($lead->client->phones->pluck('phone')->all())->toBe(['+992931234567'])
        ->and($lead->client->source)->toBe(LeadSource::Site);
    Event::assertDispatched(LeadReceived::class);
});

it('attaches a repeat lead to the same client and keeps its manager', function () {
    $m = manager();
    $client = clientWith('+992931234567', $m);
    $lead = app(LeadIntake::class)->fromSite(['type' => 'callback', 'name' => 'Другое имя', 'phone' => '+992 93 123-45-67']);
    expect($lead->client_id)->toBe($client->id)->and($client->fresh()->manager_id)->toBe($m->id)
        ->and($client->fresh()->name)->toBe('Фарход');
});

it('copies the WhatsApp click into a manual lead and assigns the client', function () {
    $m = manager();
    $click = WaClick::create(['code' => 'R5K2', 'page' => '/kvartira/b6329/', 'utm_source' => 'instagram', 'created_at' => now()]);
    $lead = app(LeadIntake::class)->manual(['name' => 'Зарина', 'phone' => '+7 916 123 45 67', 'type' => LeadType::Callback,
        'source' => LeadSource::WhatsApp, 'wa_click_id' => $click->id], $m);
    expect($lead->status)->toBe(LeadStatus::InProgress)->and($lead->utm_source)->toBe('instagram')
        ->and($lead->page)->toBe('/kvartira/b6329/')->and($lead->client->manager_id)->toBe($m->id);
});

it('keeps personal data out of the lead journal', function () {
    $lead = app(LeadIntake::class)->fromSite(['type' => 'callback', 'name' => 'Фарход', 'phone' => '931234567', 'comment' => 'после 18:00']);
    $json = Activity::forSubject($lead)->get()->toJson(JSON_UNESCAPED_UNICODE);
    expect($json)->not->toContain('Фарход')->not->toContain('931234567')->not->toContain('после 18:00');
});

// tests/Feature/Sales/LeadFunnelTest.php
beforeEach(fn () => seedSales());

it('lets a manager take an unassigned lead', function () {
    $m = manager();
    $lead = Lead::factory()->for(clientWith())->create(['status' => LeadStatus::New]);
    app(LeadFunnel::class)->take($lead, $m);
    expect($lead->fresh()->status)->toBe(LeadStatus::InProgress)->and($lead->client->fresh()->manager_id)->toBe($m->id);
});

it('refuses to take a lead of another manager', function () {
    $lead = Lead::factory()->for(clientWith(manager: manager('Алишер')))->create();
    expect(fn () => app(LeadFunnel::class)->take($lead, manager()))->toThrow(ActionRefused::class, 'Алишер');
});

it('schedules a showing as the next contact', function () {
    $m = manager();
    $lead = Lead::factory()->for(clientWith(manager: $m))->create(['status' => LeadStatus::InProgress]);
    $at = now()->addDays(2)->setTime(15, 0);
    app(LeadFunnel::class)->move($lead, LeadStatus::Showing, $m, ['showing_at' => $at]);
    expect($lead->client->fresh()->next_contact_at->equalTo($at))->toBeTrue();
});

it('needs a reason to lose a lead and never sets booked by hand', function () {
    $m = manager();
    $lead = Lead::factory()->for(clientWith(manager: $m))->create(['status' => LeadStatus::InProgress]);
    expect(fn () => app(LeadFunnel::class)->move($lead, LeadStatus::Lost, $m))->toThrow(ActionRefused::class)
        ->and(fn () => app(LeadFunnel::class)->move($lead, LeadStatus::Lost, $m, ['lost_reason' => LostReason::Other]))->toThrow(ActionRefused::class)
        ->and(fn () => app(LeadFunnel::class)->move($lead, LeadStatus::Booked, $m))->toThrow(ActionRefused::class);
    app(LeadFunnel::class)->move($lead, LeadStatus::Lost, $m, ['lost_reason' => LostReason::Expensive]);
    expect($lead->fresh()->lost_reason)->toBe(LostReason::Expensive);
});

it('stops a manager from moving another manager\'s lead', function () {
    $lead = Lead::factory()->for(clientWith(manager: manager()))->create(['status' => LeadStatus::InProgress]);
    expect(fn () => app(LeadFunnel::class)->move($lead, LeadStatus::Lost, manager(), ['lost_reason' => LostReason::Expensive]))
        ->toThrow(ActionRefused::class);
});

it('lets only the director assign a client', function () {
    $client = clientWith();
    expect(fn () => app(ClientDirectory::class)->assign($client, manager(), manager()))->toThrow(ActionRefused::class);
    $m = manager();
    app(ClientDirectory::class)->assign($client, $m, director());
    expect($client->fresh()->manager_id)->toBe($m->id);
});
```

- [ ] **Step 2: Запустить — падают.**
- [ ] **Step 3: Реализовать** модели, миграции, фабрики, сервисы по интерфейсам выше. `ActivityPresenter`: «Клиент», «Заявка» и подписи их полей; значения перечислений — через `label()`.
- [ ] **Step 4: Запустить — проходят** — `php artisan test` → PASS.
- [ ] **Step 5: Commit** — `git add backend/app backend/database backend/tests && git commit -m "Сервер: клиенты без дублей по телефону, приём заявок, воронка"`

---

### Task 4: Публичный API заявок и кликов WhatsApp

**Files:**
- Create: `backend/app/Http/Controllers/Api/{StoreLeadController,StoreWaClickController}.php`, `backend/app/Http/Requests/LeadPayload.php`
- Modify: `backend/routes/api.php`, `backend/app/Providers/AppServiceProvider.php` (ограничители `leads`, `wa-clicks`)
- Test: `backend/tests/Feature/Sales/LeadApiTest.php`

**Interfaces:**
- Consumes: `LeadIntake::fromSite`, `Phone::normalize`.
- Produces: `POST /api/v1/leads` (JSON), поля: `type` (одно из значений `LeadType`), `name` (обяз., ≤100), `phone` (обяз., нормализуется), `comment` (≤1000), `unit_code` (≤10), `layout` (≤20), `floor` (≤3), `visit_at` (`Y-m-d\TH:i`, не раньше сегодня; обязателен для `visit`), `page` (≤255), `referrer` (≤500), `utm_source|utm_medium|utm_campaign|utm_content|utm_term` (≤100), `ym_uid` (≤40), `ga_cid` (≤60), `website` (ловушка), `consent` (`accepted`). Ответ `201 {"number": <id заявки>}`; `422` с `errors` по полям; ловушка → `201 {"number": max(id)+1}` без записи. Русские тексты: телефон — «Проверьте номер телефона», согласие — «Нужно согласие на обработку данных».
- Produces: `POST /api/v1/wa-clicks` — тело JSON, в том числе с `Content-Type: text/plain` (так шлёт `sendBeacon` без предварительного CORS-запроса): `code` (`^[ACDEFGHJKMNPQRTUVWXY34679]{4}$`), `page`, `unit_code`, `layout`, `utm_*`. Ответ `204`, неверное тело — `422`.
- Ограничители: `leads` — `Limit::perHour(10)->by(ip)`, `wa-clicks` — `Limit::perMinute(60)->by(ip)`; группа `v1` сохраняет `throttle:public-api`.

- [ ] **Step 1: Написать падающие тесты**

```php
// tests/Feature/Sales/LeadApiTest.php
beforeEach(fn () => seedSales());
$valid = fn (array $over = []) => array_merge(['type' => 'callback', 'name' => 'Фарход', 'phone' => '+992 93 123 45 67', 'consent' => true], $over);

it('accepts a lead and answers only with its number', function () use ($valid) {
    $r = $this->postJson('/api/v1/leads', $valid(['utm_source' => 'instagram']))->assertCreated();
    expect(array_keys($r->json()))->toBe(['number'])->and(Lead::find($r->json('number'))->utm_source)->toBe('instagram');
});

it('requires consent and a real phone', function () use ($valid) {
    $this->postJson('/api/v1/leads', $valid(['consent' => false, 'phone' => '123']))
        ->assertStatus(422)->assertJsonValidationErrors(['consent', 'phone']);
    expect(Lead::count())->toBe(0);
});

it('requires a time for a showing', function () use ($valid) {
    $this->postJson('/api/v1/leads', $valid(['type' => 'visit']))->assertStatus(422)->assertJsonValidationErrors(['visit_at']);
});

it('pretends to accept a bot', function () use ($valid) {
    $this->postJson('/api/v1/leads', $valid(['website' => 'http://spam', 'phone' => 'x']))->assertCreated()->assertJsonStructure(['number']);
    expect(Lead::count())->toBe(0);
});

it('limits ten leads an hour per address', function () use ($valid) {
    foreach (range(1, 10) as $i) {
        $this->postJson('/api/v1/leads', $valid(['phone' => '+99293123450'.($i % 10)]))->assertCreated();
    }
    $this->postJson('/api/v1/leads', $valid())->assertStatus(429);
});

it('merges two submissions with differently written phones', function () use ($valid) {
    $this->postJson('/api/v1/leads', $valid(['phone' => '+992 93 123 45 67']))->assertCreated();
    $this->postJson('/api/v1/leads', $valid(['phone' => '931234567']))->assertCreated();
    expect(Client::count())->toBe(1)->and(Lead::count())->toBe(2);
});

it('does not reserve a unit from a site booking request', function () use ($valid) {
    $this->postJson('/api/v1/leads', $valid(['type' => 'booking', 'unit_code' => '5-07']))->assertCreated();
    expect(Unit::firstWhere('code', '5-07')->status)->toBe(UnitStatus::Free);
});

it('keeps personal data out of every public answer', function () use ($valid) {
    $this->postJson('/api/v1/leads', $valid(['comment' => 'после 18:00']))->assertCreated();
    $json = $this->getJson('/api/v1/inventory')->assertOk()->getContent();
    expect($json)->not->toContain('Фарход')->not->toContain('931234567')->not->toContain('после 18:00');
});

it('stores a WhatsApp click sent as plain text', function () {
    $this->call('POST', '/api/v1/wa-clicks', [], [], [], ['CONTENT_TYPE' => 'text/plain;charset=UTF-8'],
        json_encode(['code' => 'R5K2', 'page' => '/kvartira/b6329/', 'utm_source' => 'instagram']))->assertNoContent();
    expect(WaClick::firstWhere('code', 'R5K2')->utm_source)->toBe('instagram');
});

it('rejects a malformed click code', function () {
    $this->postJson('/api/v1/wa-clicks', ['code' => 'O0I1'])->assertStatus(422);
});
```

- [ ] **Step 2: Запустить — падают.**
- [ ] **Step 3: Реализовать.** `StoreLeadController` сначала проверяет ловушку, потом `$request->validate(LeadPayload::rules(), LeadPayload::messages())` (правила — статические методы `LeadPayload`), потом `LeadIntake::fromSite`. `StoreWaClickController` разбирает `json_decode($request->getContent(), true)`, если `$request->all()` пуст.
- [ ] **Step 4: Запустить — проходят** — `php artisan test` → PASS.
- [ ] **Step 5: Commit** — `git add backend/app backend/routes backend/tests && git commit -m "Сервер: приём заявок и кликов WhatsApp с сайта, ловушка для ботов, ограничение частоты"`

---

### Task 5: Брони

**Files:**
- Create: миграция `bookings`, `backend/app/Models/Booking.php`, `backend/database/factories/BookingFactory.php`, `backend/app/Services/Bookings/BookingService.php`
- Modify: `backend/app/Services/Units/StatusChanger.php`, `backend/app/Services/Leads/LeadFunnel.php`, `backend/app/Support/SalesAccess.php`, `backend/app/Models/{Client,Unit}.php` (связи `bookings()`), `ActivityPresenter`
- Test: `backend/tests/Feature/Sales/BookingTest.php`

**Interfaces:**
- Produces, таблица `bookings`: `unit_id` FK (restrict), `client_id` FK (restrict), `created_by` FK users null, `status` (индекс), `starts_at`, `expires_at` (индекс), `price` unsignedBigInteger null, `deposit_amount` unsignedBigInteger null, `deposit_date` date null, `deposit_method` null, `reminded_at`, `decide_notified_at`, `closed_at` datetime null, `close_reason` string(255) null, timestamps, и **`active_unit_id`** `unsignedBigInteger` null `storedAs("case when status = 'active' then unit_id end")` с уникальным индексом — база не даёт двух активных броней на помещение.
- Produces, модель `Booking`: `unit()`, `client()`, `creator()`, `isActive(): bool`, `needsDecision(): bool` (активна, срок прошёл, есть задаток); журнал — `status`, `expires_at`, `deposit_amount`, `deposit_date`, `deposit_method`, `close_reason`.
- Produces: `StatusChanger::apply(Unit $unit, UnitStatus $to, ?User $by, string $reason): void` — без таблицы ручных переходов, пишет то же событие `status_changed` (`causer` = `$by` или «Система»); `change()` после своих проверок вызывает `apply()`.
- Produces, `BookingService`:
  - `create(Unit $unit, Client $client, User $by, ?CarbonInterface $expiresAt = null): Booking` — помещение (перечитанное с блокировкой) должно быть `Free`; клиент — доступен `$by` по `SalesAccess::canWorkClient`; по умолчанию срок — `now() + booking_days` дней; срок позже начала; менеджер — не дальше `starts_at + booking_max_days` («Бронь дольше N дней ставит руководитель»). Цена брони = цена помещения. Помещение → `Reserved`. Неназначенный клиент становится клиентом менеджера `$by`. Вызывает `LeadFunnel::onBooked`.
  - `extend(Booking $booking, CarbonInterface $expiresAt, string $reason, User $by): void` — только активная; причина обязательна; новый срок позже `now()`; права — `SalesAccess::canManageBooking`; предел менеджера — как в `create`. Обнуляет `reminded_at`, `decide_notified_at`. Событие журнала `extended` с `from`, `to`, `reason`.
  - `cancel(Booking $booking, string $reason, User $by): void` — активная, причина обязательна, права `canManageBooking`; статус `Cancelled`, `closed_at`, `close_reason`; помещение → `Free`; `LeadFunnel::onBookingClosed`.
  - `expire(Booking $booking): void` — для планировщика: только активная, срок прошёл и **нет** задатка; статус `Expired`, помещение → `Free` (`$by = null`, причина «Бронь истекла»); `LeadFunnel::onBookingClosed`.
  - `recordDeposit(Booking $booking, int $amount, CarbonInterface $date, DepositMethod $method, User $by): void` — активная, сумма > 0, права `canManageBooking`.
- Produces: `SalesAccess::canManageBooking(User $user, Booking $booking): bool` — руководитель всегда, менеджер — если клиент брони его.
- Produces: `LeadFunnel::onBooked(Client $client): void` — открытые заявки клиента → `Booked`; `LeadFunnel::onBookingClosed(Client $client): void` — если у клиента не осталось активной брони, заявки `Booked` → `InProgress`.

- [ ] **Step 1: Написать падающие тесты**

```php
// tests/Feature/Sales/BookingTest.php
beforeEach(function () {
    seedSales();
    $this->unit = Unit::firstWhere('code', '5-07');
    $this->m = manager();
    $this->client = clientWith(manager: $this->m);
    $this->service = app(BookingService::class);
});

it('books a free unit at today\'s price for seven days', function () {
    $this->travelTo(now()->setTime(10, 0));
    $lead = Lead::factory()->for($this->client)->create(['status' => LeadStatus::InProgress]);
    $b = $this->service->create($this->unit, $this->client, $this->m);
    expect($this->unit->fresh()->status)->toBe(UnitStatus::Reserved)
        ->and($b->price)->toBe($this->unit->price)
        ->and($b->expires_at->equalTo(now()->addDays(7)))->toBeTrue()
        ->and($lead->fresh()->status)->toBe(LeadStatus::Booked);
});

it('makes an unassigned client the booking manager\'s', function () {
    $c = clientWith('+992900000001');
    $this->service->create($this->unit, $c, $this->m);
    expect($c->fresh()->manager_id)->toBe($this->m->id);
});

it('refuses a second booking even from a stale form', function () {
    $stale = Unit::find($this->unit->id);
    $this->service->create($this->unit, $this->client, $this->m);
    expect(fn () => $this->service->create($stale, clientWith('+992900000002', $this->m), $this->m))->toThrow(ActionRefused::class);
});

it('lets the database refuse two active bookings for one unit', function () {
    $this->service->create($this->unit, $this->client, $this->m);
    expect(fn () => DB::table('bookings')->insert([
        'unit_id' => $this->unit->id, 'client_id' => $this->client->id, 'status' => 'active',
        'starts_at' => now(), 'expires_at' => now()->addDay(), 'created_at' => now(), 'updated_at' => now(),
    ]))->toThrow(UniqueConstraintViolationException::class);
});

it('keeps a manager to own clients and the maximum term', function () {
    expect(fn () => $this->service->create($this->unit, clientWith('+992900000003', manager()), $this->m))->toThrow(ActionRefused::class)
        ->and(fn () => $this->service->create($this->unit, $this->client, $this->m, now()->addDays(15)))->toThrow(ActionRefused::class);
    expect($this->service->create($this->unit, $this->client, director(), now()->addDays(30))->expires_at->isFuture())->toBeTrue();
});

it('extends within the limit and lets only the director go further or touch another booking', function () {
    $b = $this->service->create($this->unit, $this->client, $this->m);
    $this->service->extend($b, now()->addDays(14), 'Ждёт перевод', $this->m);
    expect(fn () => $this->service->extend($b, now()->addDays(20), 'ещё', $this->m))->toThrow(ActionRefused::class)
        ->and(fn () => $this->service->extend($b, now()->addDays(10), 'чужая', manager()))->toThrow(ActionRefused::class);
    $this->service->extend($b, now()->addDays(20), 'Решение руководителя', director());
    expect(Activity::forSubject($b)->where('event', 'extended')->count())->toBe(2);
});

it('cancels with a reason and returns leads to work', function () {
    $lead = Lead::factory()->for($this->client)->create(['status' => LeadStatus::InProgress]);
    $b = $this->service->create($this->unit, $this->client, $this->m);
    expect(fn () => $this->service->cancel($b, ' ', $this->m))->toThrow(ActionRefused::class);
    $this->service->cancel($b, 'Передумал', $this->m);
    expect($b->fresh()->status)->toBe(BookingStatus::Cancelled)
        ->and($this->unit->fresh()->status)->toBe(UnitStatus::Free)
        ->and($lead->fresh()->status)->toBe(LeadStatus::InProgress);
});

it('keeps the booking price when the rate changes', function () {
    $b = $this->service->create($this->unit, $this->client, $this->m);
    $this->unit->floor->rates()->where('unit_type', 'apartment')->first()->update(['rate_per_m2' => 9000]); // пересчёт цен — сам, как в этапе 1
    expect($this->unit->fresh()->price)->not->toBe($b->price)->and($b->fresh()->price)->toBe($b->price);
});

it('keeps booking and sale statuses out of manual changes', function () {
    $changer = app(StatusChanger::class);
    expect(fn () => $changer->change($this->unit, UnitStatus::Reserved, director(), 'x'))->toThrow(StatusTransitionNotAllowed::class);
    $this->service->create($this->unit, $this->client, $this->m);
    expect(fn () => $changer->change($this->unit->fresh(), UnitStatus::Free, director(), 'x'))->toThrow(StatusTransitionNotAllowed::class)
        ->and(fn () => $changer->change($this->unit->fresh(), UnitStatus::Sold, director(), 'x'))->toThrow(StatusTransitionNotAllowed::class);
});

it('expires only bookings without a deposit', function () {
    $plain = $this->service->create($this->unit, $this->client, $this->m);
    $other = $this->service->create(Unit::firstWhere('code', '5-08'), $this->client, $this->m);
    $this->service->recordDeposit($other, 5000, now(), DepositMethod::Cash, $this->m);
    $this->travel(8)->days();
    $this->service->expire($plain);
    expect($plain->fresh()->status)->toBe(BookingStatus::Expired)
        ->and(fn () => $this->service->expire($other))->toThrow(ActionRefused::class)
        ->and($other->fresh()->needsDecision())->toBeTrue();
});
```

- [ ] **Step 2: Запустить — падают.**
- [ ] **Step 3: Реализовать** по интерфейсам.
- [ ] **Step 4: Запустить — проходят** — `php artisan test` → PASS (включая старые тесты `StatusChangerTest`).
- [ ] **Step 5: Commit** — `git add backend/app backend/database backend/tests && git commit -m "Сервер: брони со сроком, задатком и ценой на момент брони; одна активная бронь на помещение"`

---

### Task 6: Сделка — расчёт, оформление, согласование

**Files:**
- Create: миграции `deals`, `deal_buyers`; `backend/app/Models/Deal.php`, `backend/database/factories/DealFactory.php`; `backend/app/Services/Deals/{DealInput,DealQuote,DealPricing,DealService}.php`; `backend/app/Events/{DealSubmitted,DealActivated}.php`
- Modify: `BookingService` (отказ снять или истечь бронь с живой сделкой), `LeadFunnel` (`onDealActive`), `backend/app/Policies/UnitPolicy.php` (`delete`: нет броней и сделок), `backend/app/Models/{Client,Unit}.php` (связи), `ActivityPresenter`
- Test: `backend/tests/Unit/DealPricingTest.php`, `backend/tests/Feature/Sales/DealTest.php`

**Interfaces:**
- Produces, таблица `deals`: `unit_id` FK (restrict), `booking_id` FK null, `manager_id` FK users, `created_by` FK users, `kind`, `status` (индекс), `deal_date` date, `list_price` null, `area` decimal(8,2), `payment` null, `full_pay_discount` unsignedTinyInteger null (процент на момент сделки), `standard_discount` null, `discount_type` null, `discount_value` null, `own_discount` null, `final_price` null, `deposit` null, `down_payment` null (сомони), `installment_months` unsignedTinyInteger null, `lease_rate` null (сомони в месяц), `lease_from`/`lease_to` date null, `note` text null, `approval_reasons` json, `decided_by` FK users null, `decided_at` null, `decision_note` string(255) null, `ended_at` null, `end_reason` string(255) null, timestamps; **`live_unit_id`** `storedAs("case when status in ('pending','active') then unit_id end")` с уникальным индексом. Все суммы — `unsignedBigInteger`.
- Produces, `deal_buyers`: `deal_id` FK cascade, `client_id` FK (restrict), `is_primary` bool; уникально `(deal_id, client_id)`.
- Produces: `Deal` (`unit()`, `booking()`, `manager()`, `creator()`, `buyers()` BelongsToMany с `is_primary`, `primaryBuyer(): ?Client`; журнал — все поля цены, дат, статуса, причины). `Client::deals()` — через `deal_buyers`.
- Produces: `final readonly class DealInput` с конструктором `(Unit $unit, array $buyerIds, int $primaryBuyerId, User $manager, CarbonInterface $date, DealKind $kind, ?PaymentMethod $payment = null, ?int $downPayment = null, ?int $months = null, ?DiscountType $discountType = null, ?int $discountValue = null, ?int $listPrice = null, ?int $leaseRate = null, ?CarbonInterface $leaseFrom = null, ?CarbonInterface $leaseTo = null, ?string $note = null, ?Booking $booking = null)`. `$listPrice` учитывается, только если у брони и помещения цены нет.
- Produces: `DealPricing::quote(int $listPrice, ?PaymentMethod $payment, int $fullPayDiscount, ?DiscountType $type, ?int $value): DealQuote` — `final readonly class DealQuote(int $listPrice, int $standardDiscount, int $ownDiscount, int $finalPrice)`. Стандартная скидка — только при `Full`: `round(list × pct / 100)`; своя — от цены после стандартной: процент → `round(после × value / 100)`, сумма → как есть; итог не меньше 1.
- Produces: `DealService::create(DealInput $input, User $by): Deal`, `approve(Deal $deal, User $by): void`, `reject(Deal $deal, string $reason, User $by): void`, `approvalReasons(DealInput $input, DealQuote $quote, Project $project): list<ApprovalReason>`.
  - Помещение и бронь. С бронью: бронь активна, она на это помещение, её клиент среди покупателей. Без брони: помещение `Free`. Иначе отказ: «Помещение забронировано — оформите продажу из брони» или «Помещение не свободно».
  - Вид. Квартира — только продажа. У лота вид по `deal_type`: `sale` → продажа, `lease` → аренда, `sale_or_lease` → любой.
  - Покупатели: ≥1, основной среди них, все доступны `$by` (`canWorkClient`), никто не удалён. Неназначенные становятся клиентами менеджера сделки.
  - Менеджер сделки: у менеджера — только он сам; руководитель выбирает любого.
  - Продажа: цена по прайсу = цена брони → цена помещения → `$input->listPrice` (обязательна, если первых двух нет). `Full` ставит стандартную скидку из настроек. `Installment` требует первый взнос и срок. Аренда: обязательны ставка, `с` и `по` (`по` позже `с`), цены и способа оплаты нет.
  - Причины согласования: аренда → `Lease`; цены по прайсу нет → `NoListPrice`; `own × 100 > (list − standard) × limit` → `DiscountOverLimit`; взнос `× 100 < final × down_min` → `DownPaymentBelowMin`; срока нет в `installment_months` → `MonthsNotAllowed`. Для руководителя причины не считаются (`[]`).
  - Причины есть → статус `Pending`, `approval_reasons`; свободное помещение → `Reserved` («Сделка на согласовании»); событие `DealSubmitted`.
  - Причин нет → активация: помещение → `Sold` / `Leased`; бронь → `Converted` с `closed_at`; задаток брони → `deposit`; `LeadFunnel::onDealActive`; событие `DealActivated`.
  - `approve` / `reject` — только руководитель и только `Pending`. `reject` требует причину. После отказа помещение остаётся `Reserved`, если есть активная бронь, иначе `Free`.
- Produces: `LeadFunnel::onDealActive(Deal $deal): void` — у каждого покупателя открытые заявки и заявки `Booked` → `Deal`.
- Produces: `BookingService::cancel` и `expire` отказывают, если у брони есть сделка `Pending` («Сначала решите сделку на согласовании»).

- [ ] **Step 1: Написать падающие тесты**

```php
// tests/Unit/DealPricingTest.php
it('applies the full-payment discount and then the own discount', function () {
    $q = (new DealPricing)->quote(441595, PaymentMethod::Full, 5, DiscountType::Percent, 2);
    expect([$q->standardDiscount, $q->ownDiscount, $q->finalPrice])->toBe([22080, 8390, 411125]);
});
it('gives no standard discount for an installment', function () {
    $q = (new DealPricing)->quote(441595, PaymentMethod::Installment, 5, DiscountType::Amount, 1595);
    expect([$q->standardDiscount, $q->finalPrice])->toBe([0, 440000]);
});

// tests/Feature/Sales/DealTest.php
beforeEach(function () {
    seedSales();
    $this->unit = Unit::firstWhere('code', '5-07');
    $this->m = manager();
    $this->client = clientWith(manager: $this->m);
    $this->deals = app(DealService::class);
    $this->sale = fn (array $o = []) => new DealInput(...array_merge([
        'unit' => $this->unit, 'buyerIds' => [$this->client->id], 'primaryBuyerId' => $this->client->id,
        'manager' => $this->m, 'date' => today(), 'kind' => DealKind::Sale, 'payment' => PaymentMethod::Full,
    ], $o));
});

it('sells from a booking at the booking price and closes everything', function () {
    Event::fake([DealActivated::class]);
    $lead = Lead::factory()->for($this->client)->create(['status' => LeadStatus::InProgress]);
    $b = app(BookingService::class)->create($this->unit, $this->client, $this->m);
    app(BookingService::class)->recordDeposit($b, 5000, now(), DepositMethod::Cash, $this->m);
    $this->unit->update(['custom_price' => $b->price + 100000]);
    $deal = $this->deals->create(($this->sale)(['booking' => $b->fresh()]), $this->m);
    expect($deal->status)->toBe(DealStatus::Active)
        ->and($deal->list_price)->toBe($b->price)
        ->and($deal->final_price)->toBe($b->price - (int) round($b->price * 5 / 100))
        ->and($deal->deposit)->toBe(5000)
        ->and($this->unit->fresh()->status)->toBe(UnitStatus::Sold)
        ->and($b->fresh()->status)->toBe(BookingStatus::Converted)
        ->and($lead->fresh()->status)->toBe(LeadStatus::Deal);
    Event::assertDispatched(DealActivated::class);
});

it('sends an own discount over the limit for approval and holds the unit', function () {
    Event::fake([DealSubmitted::class]);
    $deal = $this->deals->create(($this->sale)(['discountType' => DiscountType::Amount, 'discountValue' => 1000]), $this->m);
    expect($deal->status)->toBe(DealStatus::Pending)
        ->and($deal->approval_reasons)->toBe(['discount_over_limit'])
        ->and($this->unit->fresh()->status)->toBe(UnitStatus::Reserved);
    Event::assertDispatched(DealSubmitted::class);
    $this->deals->approve($deal, director());
    expect($deal->fresh()->status)->toBe(DealStatus::Active)->and($this->unit->fresh()->status)->toBe(UnitStatus::Sold);
});

it('returns the unit to where it was after a rejection', function () {
    $free = $this->deals->create(($this->sale)(['discountType' => DiscountType::Percent, 'discountValue' => 3]), $this->m);
    expect(fn () => $this->deals->reject($free, '', director()))->toThrow(ActionRefused::class);
    $this->deals->reject($free, 'Скидка велика', director());
    expect($this->unit->fresh()->status)->toBe(UnitStatus::Free);

    $b = app(BookingService::class)->create($this->unit, $this->client, $this->m);
    $held = $this->deals->create(($this->sale)(['booking' => $b, 'discountType' => DiscountType::Percent, 'discountValue' => 3]), $this->m);
    $this->deals->reject($held, 'Нет', director());
    expect($this->unit->fresh()->status)->toBe(UnitStatus::Reserved)->and($b->fresh()->status)->toBe(BookingStatus::Active);
});

it('lets only the director decide', function () {
    $deal = $this->deals->create(($this->sale)(['discountType' => DiscountType::Amount, 'discountValue' => 1]), $this->m);
    expect(fn () => $this->deals->approve($deal, $this->m))->toThrow(ActionRefused::class);
});

it('sends priceless lots and leases for approval, but not the director\'s', function () {
    $lot = Unit::where('type', 'commercial')->whereNull('price')->firstOrFail();
    $lot->update(['deal_type' => DealType::SaleOrLease]);
    $priced = $this->deals->create(($this->sale)(['unit' => $lot, 'listPrice' => 900000]), $this->m);
    expect($priced->approval_reasons)->toBe(['no_list_price']);
    $this->deals->reject($priced, 'нет', director());

    $lease = ($this->sale)(['unit' => $lot, 'kind' => DealKind::Lease, 'payment' => null, 'leaseRate' => 12000,
        'leaseFrom' => today(), 'leaseTo' => today()->addYear()]);
    $pending = $this->deals->create($lease, $this->m);
    expect($pending->approval_reasons)->toBe(['lease']);
    $this->deals->reject($pending, 'нет', director());
    $d = $this->deals->create($lease, director());
    expect($d->status)->toBe(DealStatus::Active)->and($lot->fresh()->status)->toBe(UnitStatus::Leased);
});

it('checks installment terms', function () {
    $low = $this->deals->create(($this->sale)(['payment' => PaymentMethod::Installment, 'downPayment' => 1000, 'months' => 9]), $this->m);
    expect($low->approval_reasons)->toBe(['down_payment_below_min', 'months_not_allowed']);
});

it('refuses what the rules forbid', function () {
    expect(fn () => $this->deals->create(($this->sale)(['kind' => DealKind::Lease, 'payment' => null, 'leaseRate' => 1,
            'leaseFrom' => today(), 'leaseTo' => today()->addMonth()]), $this->m))->toThrow(ActionRefused::class)
        ->and(fn () => $this->deals->create(($this->sale)(['buyerIds' => [clientWith('+992900000009', manager())->id]]), $this->m))->toThrow(ActionRefused::class);
    app(BookingService::class)->create($this->unit, clientWith('+992900000008', $this->m), $this->m);
    expect(fn () => $this->deals->create(($this->sale)(), $this->m))->toThrow(ActionRefused::class, 'из брони');
});

it('moves leads of every buyer to deal', function () {
    $co = clientWith('+992900000007', $this->m, 'Мадина');
    $coLead = Lead::factory()->for($co)->create(['status' => LeadStatus::New]);
    $this->deals->create(($this->sale)(['buyerIds' => [$this->client->id, $co->id]]), $this->m);
    expect($coLead->fresh()->status)->toBe(LeadStatus::Deal);
});

it('lets the database refuse two live deals for one unit', function () {
    $deal = $this->deals->create(($this->sale)(), $this->m);
    expect(fn () => DB::table('deals')->insert(Arr::except($deal->getRawOriginal(), ['id', 'live_unit_id'])))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('keeps a lot with history from being deleted', function () {
    $lot = Unit::where('type', 'commercial')->firstOrFail();
    $b = app(BookingService::class)->create($lot, $this->client, $d = director());
    app(BookingService::class)->cancel($b, 'тест', $d);
    expect($lot->fresh()->status)->toBe(UnitStatus::Free)->and($d->can('delete', $lot->fresh()))->toBeFalse();
});
```

- [ ] **Step 2: Запустить — падают.**
- [ ] **Step 3: Реализовать** по интерфейсам.
- [ ] **Step 4: Запустить — проходят** — `php artisan test` → PASS.
- [ ] **Step 5: Commit** — `git add backend/app backend/database backend/tests && git commit -m "Сервер: оформление продажи и аренды, скидки и согласование руководителем"`

---

### Task 7: Сделка — правка, расторжение, конец аренды

**Files:**
- Modify: `backend/app/Services/Deals/DealService.php`, `backend/app/Services/Leads/LeadFunnel.php`, `backend/app/Support/SalesAccess.php`, `backend/app/Models/Deal.php`
- Test: `backend/tests/Feature/Sales/DealChangesTest.php`

**Interfaces:**
- Produces:
  - `DealService::update(Deal $deal, DealInput $input, User $by): void` — права `SalesAccess::canEditDeal`; помещение менять нельзя. `Pending`: пересчёт цены и причин согласования по автору сделки; причин не осталось → активация (как в задаче 6). `Active`: только руководитель, статус не меняется, причины не считаются. Смена покупателей — событие журнала `buyers_changed` (`from`, `to` — id клиентов).
  - `DealService::terminate(Deal $deal, string $reason, User $by): void` — руководитель, `Active`, причина обязательна; статус `Terminated`, `ended_at`, `end_reason`; помещение → `Free`; `LeadFunnel::onDealTerminated`.
  - `DealService::extendLease(Deal $deal, CarbonInterface $leaseTo, User $by): void` — руководитель, действующая аренда, новая дата позже `lease_from`.
  - `DealService::completeLease(Deal $deal, User $by): void` — руководитель, действующая аренда; статус `Completed`, помещение → `Free`.
  - `Deal::leaseEnded(): bool` — действующая аренда, `lease_to` раньше сегодня.
  - `SalesAccess::canEditDeal(User $user, Deal $deal): bool` — руководитель: `Pending` или `Active`; менеджер: `Pending` и он автор.
  - `LeadFunnel::onDealTerminated(Deal $deal): void` — у покупателя без другой действующей сделки заявки `Deal` → `Booked`, если есть активная бронь, иначе `InProgress`.

- [ ] **Step 1: Написать падающие тесты** (подготовка — как в `DealTest`)

```php
it('activates a pending deal once its author drops the discount', function () {
    $deal = $this->deals->create(($this->sale)(['discountType' => DiscountType::Amount, 'discountValue' => 1000]), $this->m);
    $this->deals->update($deal, ($this->sale)(), $this->m);
    expect($deal->fresh()->status)->toBe(DealStatus::Active)->and($this->unit->fresh()->status)->toBe(UnitStatus::Sold);
});

it('keeps other managers and the author of an active deal out of edits', function () {
    $pending = $this->deals->create(($this->sale)(['discountType' => DiscountType::Amount, 'discountValue' => 1000]), $this->m);
    expect(fn () => $this->deals->update($pending, ($this->sale)(), manager()))->toThrow(ActionRefused::class);
    $this->deals->approve($pending, director());
    expect(fn () => $this->deals->update($pending->fresh(), ($this->sale)(['note' => 'x']), $this->m))->toThrow(ActionRefused::class);
});

it('lets the director correct an active deal on the record', function () {
    $deal = $this->deals->create(($this->sale)(), $this->m);
    $co = clientWith('+992900000006', $this->m, 'Мадина');
    $this->deals->update($deal, ($this->sale)(['date' => today()->subDay(), 'buyerIds' => [$this->client->id, $co->id],
        'discountType' => DiscountType::Percent, 'discountValue' => 10]), director());
    expect($deal->fresh()->status)->toBe(DealStatus::Active)
        ->and($deal->fresh()->buyers)->toHaveCount(2)
        ->and(Activity::forSubject($deal)->where('event', 'buyers_changed')->exists())->toBeTrue()
        ->and(Activity::forSubject($deal)->where('event', 'updated')->exists())->toBeTrue();
});

it('terminates with a reason, frees the unit and reopens leads', function () {
    $lead = Lead::factory()->for($this->client)->create(['status' => LeadStatus::InProgress]);
    $deal = $this->deals->create(($this->sale)(), $this->m);
    expect(fn () => $this->deals->terminate($deal, 'x', $this->m))->toThrow(ActionRefused::class);
    $this->deals->terminate($deal, 'Клиент отказался', director());
    expect($deal->fresh()->status)->toBe(DealStatus::Terminated)
        ->and($this->unit->fresh()->status)->toBe(UnitStatus::Free)
        ->and($lead->fresh()->status)->toBe(LeadStatus::InProgress);
});

it('ends a lease on the director\'s word', function () {
    $lot = Unit::where('type', 'commercial')->firstOrFail();
    $lot->update(['deal_type' => DealType::Lease]);
    $deal = $this->deals->create(($this->sale)(['unit' => $lot, 'kind' => DealKind::Lease, 'payment' => null, 'leaseRate' => 12000,
        'leaseFrom' => today()->subYear(), 'leaseTo' => today()->subDay()]), director());
    expect($deal->leaseEnded())->toBeTrue();
    $this->deals->extendLease($deal, today()->addYear(), director());
    expect($deal->fresh()->leaseEnded())->toBeFalse();
    $this->deals->completeLease($deal->fresh(), director());
    expect($deal->fresh()->status)->toBe(DealStatus::Completed)->and($lot->fresh()->status)->toBe(UnitStatus::Free);
});
```

- [ ] **Step 2: Запустить — падают.**
- [ ] **Step 3: Реализовать** по интерфейсам.
- [ ] **Step 4: Запустить — проходят** — `php artisan test` → PASS.
- [ ] **Step 5: Commit** — `git add backend/app backend/tests && git commit -m "Сервер: правка сделки, расторжение, продление и завершение аренды"`

---

### Task 8: Планировщик — истечение броней и напоминания

**Files:**
- Create: `backend/app/Services/Sales/SalesSweeper.php`, `backend/app/Console/Commands/SalesTick.php`, `backend/app/Events/{BookingExpired,BookingNeedsDecision,BookingEndingSoon,ContactDue}.php`
- Modify: `backend/routes/console.php`
- Test: `backend/tests/Feature/Sales/SalesSweeperTest.php`, `backend/tests/Feature/ScheduleTest.php`

**Interfaces:**
- Consumes: `BookingService::expire`, `Booking::needsDecision`.
- Produces: `SalesSweeper::run(): array{expired: int, to_decide: int, ending: int, contacts: int}`:
  - активные брони со сроком в прошлом, без задатка и без сделки `Pending` → `expire()` и событие `BookingExpired`;
  - такие же с задатком → событие `BookingNeedsDecision` один раз (`decide_notified_at`);
  - активные брони со сроком в ближайшие 24 часа → `BookingEndingSoon` один раз (`reminded_at`);
  - неудалённые клиенты с `next_contact_at <= now()` → `ContactDue` один раз (`contact_reminded_at`).
- События: `public Booking $booking` / `public Client $client`, `ShouldDispatchAfterCommit`.
- Produces: команда `sales:tick` печатает «Снято: N, решить: N, кончаются: N, контакты: N»; в `routes/console.php` — `everyFiveMinutes()->withoutOverlapping(5)->timezone('Asia/Dushanbe')`.

- [ ] **Step 1: Написать падающие тесты**

```php
beforeEach(function () {
    seedSales();
    Event::fake([BookingExpired::class, BookingNeedsDecision::class, BookingEndingSoon::class, ContactDue::class]);
    $this->m = manager();
    $this->client = clientWith(manager: $this->m);
    $this->book = fn (string $code) => app(BookingService::class)->create(Unit::firstWhere('code', $code), $this->client, $this->m);
});

it('releases expired bookings once', function () {
    $b = ($this->book)('5-07');
    $this->travel(8)->days();
    expect(app(SalesSweeper::class)->run()['expired'])->toBe(1)->and(app(SalesSweeper::class)->run()['expired'])->toBe(0);
    expect($b->fresh()->status)->toBe(BookingStatus::Expired);
    Event::assertDispatchedTimes(BookingExpired::class, 1);
});

it('asks the director about an expired booking with a deposit once', function () {
    $b = ($this->book)('5-07');
    app(BookingService::class)->recordDeposit($b, 5000, now(), DepositMethod::Cash, $this->m);
    $this->travel(8)->days();
    app(SalesSweeper::class)->run(); app(SalesSweeper::class)->run();
    expect($b->fresh()->status)->toBe(BookingStatus::Active);
    Event::assertDispatchedTimes(BookingNeedsDecision::class, 1);
});

it('leaves a booking with a pending deal alone', function () {
    $b = ($this->book)('5-07');
    app(DealService::class)->create(new DealInput(unit: $b->unit, buyerIds: [$this->client->id], primaryBuyerId: $this->client->id,
        manager: $this->m, date: today(), kind: DealKind::Sale, payment: PaymentMethod::Full,
        discountType: DiscountType::Amount, discountValue: 1000, booking: $b), $this->m);
    $this->travel(8)->days();
    app(SalesSweeper::class)->run();
    expect($b->fresh()->status)->toBe(BookingStatus::Active)->and($b->unit->fresh()->status)->toBe(UnitStatus::Reserved);
});

it('warns a day before the end, again after an extension', function () {
    $b = ($this->book)('5-07');
    $this->travel(6)->days();
    $this->travel(1)->hours();
    app(SalesSweeper::class)->run(); app(SalesSweeper::class)->run();
    Event::assertDispatchedTimes(BookingEndingSoon::class, 1);
    app(BookingService::class)->extend($b, now()->addHours(12), 'Ещё полдня', $this->m);
    app(SalesSweeper::class)->run();
    Event::assertDispatchedTimes(BookingEndingSoon::class, 2);
});

it('reminds about a due contact once per date', function () {
    $this->client->update(['next_contact_at' => now()->addMinutes(3)]);
    app(SalesSweeper::class)->run();
    Event::assertNotDispatched(ContactDue::class);
    $this->travel(5)->minutes();
    app(SalesSweeper::class)->run(); app(SalesSweeper::class)->run();
    Event::assertDispatchedTimes(ContactDue::class, 1);
    $this->client->update(['next_contact_at' => now()->subMinute()]);
    app(SalesSweeper::class)->run();
    Event::assertDispatchedTimes(ContactDue::class, 2);
});

// ScheduleTest.php — дописать
it('runs the sales tick every five minutes', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command, 'sales:tick'));
    expect($event)->not->toBeNull()->and($event->expression)->toBe('*/5 * * * *');
});
```

- [ ] **Step 2: Запустить — падают.**
- [ ] **Step 3: Реализовать** по интерфейсам.
- [ ] **Step 4: Запустить — проходят** — `php artisan test` → PASS.
- [ ] **Step 5: Commit** — `git add backend/app backend/routes backend/tests && git commit -m "Сервер: снятие истёкших броней и напоминания по расписанию"`

---

### Task 9: Telegram — отправка и сообщения

**Files:**
- Create: `backend/app/Services/Telegram/{TelegramClient,TelegramMessages}.php`, `backend/app/Jobs/SendTelegram.php`, `backend/app/Listeners/TelegramNotifier.php`, миграция `add_telegram_to_users_table` (`telegram_chat_id` string(32) null, `telegram_link_hash` string(64) null, `telegram_link_expires_at` datetime null)
- Modify: `backend/config/services.php`, `backend/.env.example`, `backend/app/Providers/AppServiceProvider.php` (`Event::subscribe(TelegramNotifier::class)`), `backend/tests/TestCase.php` (`Http::preventStrayRequests()`)
- Test: `backend/tests/Feature/Sales/TelegramTest.php`

**Interfaces:**
- Produces: `config('services.telegram')` — `token`, `bot_username`, `group_chat_id`, `webhook_secret` из переменных в Global Constraints.
- Produces: `TelegramClient::enabled(): bool` (есть токен и группа); `TelegramClient::send(string $chatId, string $html): void` — `POST https://api.telegram.org/bot{token}/sendMessage` с `parse_mode=HTML`, `disable_web_page_preview=true`; не `2xx` или `ok=false` → `RuntimeException`.
- Produces: `SendTelegram(string $recipient, string $html)` — `$recipient`: `group`, `directors` (все руководители с привязанным чатом, если таких нет — группа), `user:{id}` (его чат, иначе группа), `chat:{id}` (именно этот чат). Выключенный Telegram — задача молча завершается. `$tries = 6`, `backoff() = [30, 120, 600, 1800, 3600]`.
- Produces, `TelegramMessages` (статические методы, возвращают HTML; весь текст людей — через `e()`; ссылка — `<a href="{url}">открыть в админке</a>`, адреса из Global Constraints через `url()`):
  - `newLead(Lead $lead, bool $maskPhone): string` — формат из описания:
    ```
    🟢 Новая заявка · Забронировать
    Квартира 5-07 · 2-комн., 80,29 м² · 5 этаж · 441 595 смн
    Имя: Фарход · +992 93 123 45 67
    Источник: instagram / cpc / dekabr
    → открыть в админке
    ```
    Строка помещения — только если оно известно; у лота: «Лот {код} · {площадь} м² · {FloorName::of} · {цена | по запросу}». Для `Visit` после неё — «Показ: d.m.Y H:i». Комментарий — «Комментарий: …», если есть. Источник — заполненные `utm_source / utm_medium / utm_campaign`, без UTM — «сайт, {page}». При `$maskPhone` телефон — `Phone::mask` и следом строка «→ ответственный: {имя менеджера}».
  - `bookingExpired(Booking $b)`: «⚪️ Бронь истекла и снята» / «{помещение} · клиент {имя}» / «Менеджер: {имя}» / ссылка на бронь.
  - `dealActivated(Deal $d)`: «✅ Продажа оформлена» / «{помещение} · {итог} смн» (аренда: «✅ Аренда оформлена» / «{помещение} · {ставка} смн в месяц») / «Менеджер: {имя}» / ссылка на сделку.
  - `dealNeedsApproval(Deal $d)`: «🟡 Нужно одобрение сделки» / «{помещение} · по прайсу {list} → итог {final} смн» (если цен нет — «цена {final}» или «ставка {rate} смн в месяц») / «Причины: {подписи через запятую}» / «Менеджер: {имя}» / ссылка.
  - `bookingNeedsDecision(Booking $b)`: «🟠 Бронь с задатком истекла — решите» / «{помещение} · задаток {сумма} смн» / «Клиент: {имя} · менеджер: {имя}» / ссылка.
  - `bookingEndingSoon(Booking $b)`: «⏳ Бронь кончается d.m.Y H:i» / «{помещение} · клиент {имя}» / ссылка.
  - `contactDue(Client $c)`: «⏰ Пора связаться: {имя}» / `Phone::format` основного телефона / ссылка на клиента.
- Produces, `TelegramNotifier` (подписчик), маршруты:
  - `LeadReceived` → `group` (с маской, если у клиента есть ответственный) и, если ответственный есть, `user:{id}` без маски;
  - `BookingExpired`, `DealActivated` → `group`;
  - `DealSubmitted`, `BookingNeedsDecision` → `directors`;
  - `BookingEndingSoon`, `ContactDue` → `user:{ответственный клиента}`, без ответственного — `group`.

- [ ] **Step 1: Написать падающие тесты**

```php
beforeEach(function () {
    seedSales();
    config(['services.telegram' => ['token' => 'T', 'bot_username' => 'retan_bot', 'group_chat_id' => '-100', 'webhook_secret' => 's']]);
});

it('formats a new site lead like the spec', function () {
    $unit = Unit::firstWhere('code', '5-07');
    $lead = Lead::factory()->for(clientWith())->create(['type' => 'booking', 'unit_id' => $unit->id, 'unit_code' => '5-07',
        'name' => 'Фарход', 'phone' => '+992931234567', 'utm_source' => 'instagram', 'utm_medium' => 'cpc', 'utm_campaign' => 'dekabr']);
    expect(TelegramMessages::newLead($lead, false))->toBe(implode("\n", [
        '🟢 Новая заявка · Забронировать',
        "Квартира 5-07 · {$unit->rooms}-комн., ".str_replace('.', ',', $unit->area).' м² · 5 этаж · '.Money::format($unit->price).' смн',
        'Имя: Фарход · +992 93 123 45 67',
        'Источник: instagram / cpc / dekabr',
        '→ <a href="'.url("/admin/leads/{$lead->id}").'">открыть в админке</a>',
    ]));
});

it('hides the phone of an owned client in the group and tells the owner in full', function () {
    Queue::fake();
    $m = manager('Алишер');
    $m->update(['telegram_chat_id' => '555']);
    clientWith('+992931234567', $m);
    app(LeadIntake::class)->fromSite(['type' => 'callback', 'name' => 'Фарход', 'phone' => '931234567']);
    Queue::assertPushed(SendTelegram::class, fn ($j) => $j->recipient === 'group'
        && str_contains($j->html, '+992 93 ••• •• 67') && str_contains($j->html, '→ ответственный: Алишер') && ! str_contains($j->html, '123 45 67'));
    Queue::assertPushed(SendTelegram::class, fn ($j) => $j->recipient === "user:{$m->id}" && str_contains($j->html, '+992 93 123 45 67'));
});

it('keeps the lead when Telegram is down and lets the queue retry', function () {
    Queue::fake();
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => false], 502)]);
    $lead = app(LeadIntake::class)->fromSite(['type' => 'callback', 'name' => 'Фарход', 'phone' => '931234567']);
    Queue::assertPushed(SendTelegram::class);
    expect(fn () => (new SendTelegram('group', 'x'))->handle(app(TelegramClient::class)))->toThrow(RuntimeException::class)
        ->and(Lead::find($lead->id))->not->toBeNull()
        ->and((new SendTelegram('group', 'x'))->backoff())->toBe([30, 120, 600, 1800, 3600]);
});

it('stays silent without a bot', function () {
    config(['services.telegram.token' => '']);
    Http::fake();
    (new SendTelegram('group', 'x'))->handle(app(TelegramClient::class));
    Http::assertNothingSent();
});

it('falls back to the group for someone without Telegram', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
    (new SendTelegram('user:'.manager()->id, 'x'))->handle(app(TelegramClient::class));
    Http::assertSent(fn ($r) => $r['chat_id'] === '-100');
});

it('asks the directors to approve a deal', function () {
    Queue::fake();
    $m = manager();
    $c = clientWith(manager: $m);
    app(DealService::class)->create(new DealInput(unit: Unit::firstWhere('code', '5-07'), buyerIds: [$c->id], primaryBuyerId: $c->id,
        manager: $m, date: today(), kind: DealKind::Sale, payment: PaymentMethod::Full,
        discountType: DiscountType::Amount, discountValue: 1000), $m);
    Queue::assertPushed(SendTelegram::class, fn ($j) => $j->recipient === 'directors' && str_contains($j->html, 'Скидка сверх лимита'));
});
```

- [ ] **Step 2: Запустить — падают.**
- [ ] **Step 3: Реализовать** по интерфейсам. В `.env.example` — четыре пустые переменные с комментарием «пусто — уведомления выключены».
- [ ] **Step 4: Запустить — проходят** — `php artisan test` → PASS.
- [ ] **Step 5: Commit** — `git add backend/app backend/config backend/database backend/.env.example backend/tests && git commit -m "Сервер: уведомления в Telegram через очередь с повторами"`

---

### Task 10: Telegram — привязка личного чата

**Files:**
- Create: `backend/app/Services/Telegram/TelegramLinker.php`, `backend/app/Http/Controllers/Api/TelegramWebhookController.php`, `backend/app/Console/Commands/TelegramWebhook.php`, `backend/app/Filament/Pages/TelegramLink.php`, `backend/resources/views/filament/pages/telegram-link.blade.php`
- Modify: `backend/routes/api.php`
- Test: `backend/tests/Feature/Sales/TelegramLinkTest.php`

**Interfaces:**
- Consumes: столбцы `users.telegram_*` (задача 9), `SendTelegram` с `chat:{id}`.
- Produces: `TelegramLinker::start(User $user): string` — одноразовый код из 24 символов, в базе только его `sha256` и срок 15 минут; возвращает `https://t.me/{bot_username}?start={код}`. `complete(string $code, string $chatId): ?User` — находит по хэшу до истечения, ставит `telegram_chat_id`, стирает код, пишет в журнал пользователя событие `telegram_linked` без номера чата. `unlink(User $user): void` — событие `telegram_unlinked`.
- Produces: `POST /api/telegram/webhook` (вне группы `v1`, `throttle:60,1`). Заголовок `X-Telegram-Bot-Api-Secret-Token` сверяется через `hash_equals`; пустой секрет в настройках или неверный заголовок → `403`. Обрабатывается только `message.text` вида `/start {код}` из чата `private`. Ответ всегда `200`. Боту отвечает задачей `SendTelegram('chat:{id}', …)`: «Готово: уведомления системы продаж Retan Plaza будут приходить сюда.» или «Ссылка устарела. Получите новую в админке: Telegram → Привязать.».
- Produces: команда `telegram:webhook` вызывает `setWebhook` с `url = {APP_URL}/api/telegram/webhook`, `secret_token`, `allowed_updates = ["message"]` и печатает ответ Telegram.
- Produces: страница `TelegramLink` (slug `telegram`, пункт меню «Telegram», руководитель и менеджер; администратору недоступна). Показывает «Привязан» / «Не привязан». Действие «Привязать» показывает ссылку и кнопку «Открыть Telegram», действие «Отвязать». Без бота — текст «Бот не настроен — см. backend/README.md».

- [ ] **Step 1: Написать падающие тесты**

```php
beforeEach(function () {
    seedSales();
    config(['services.telegram' => ['token' => 'T', 'bot_username' => 'retan_bot', 'group_chat_id' => '-100', 'webhook_secret' => 'secret']]);
    Queue::fake();
});
$start = fn (string $code, string $secret = 'secret') => test()->postJson('/api/telegram/webhook',
    ['message' => ['text' => "/start {$code}", 'chat' => ['id' => 777, 'type' => 'private']]],
    ['X-Telegram-Bot-Api-Secret-Token' => $secret]);

it('links a chat through the bot', function () use ($start) {
    $m = manager();
    $link = app(TelegramLinker::class)->start($m);
    expect($link)->toStartWith('https://t.me/retan_bot?start=');
    $start(Str::after($link, 'start='))->assertOk();
    expect($m->fresh()->telegram_chat_id)->toBe('777')->and($m->fresh()->telegram_link_hash)->toBeNull();
    Queue::assertPushed(SendTelegram::class, fn ($j) => $j->recipient === 'chat:777' && str_contains($j->html, 'Готово'));
});

it('refuses an old link', function () use ($start) {
    $m = manager();
    $code = Str::after(app(TelegramLinker::class)->start($m), 'start=');
    $this->travel(16)->minutes();
    $start($code)->assertOk();
    expect($m->fresh()->telegram_chat_id)->toBeNull();
    Queue::assertPushed(SendTelegram::class, fn ($j) => str_contains($j->html, 'устарела'));
});

it('ignores calls without the secret', function () use ($start) {
    $start('x', 'wrong')->assertForbidden();
    config(['services.telegram.webhook_secret' => '']);
    $start('x', '')->assertForbidden();
});

it('unlinks and shows the page only to sales staff', function () {
    $m = manager();
    $m->update(['telegram_chat_id' => '777']);
    app(TelegramLinker::class)->unlink($m);
    expect($m->fresh()->telegram_chat_id)->toBeNull();
    $this->actingAs($m)->get('/admin/telegram')->assertOk()->assertSee('Не привязан');
    $this->actingAs(User::factory()->withMfa()->create(['role' => Role::Admin]))->get('/admin/telegram')->assertForbidden();
});
```

- [ ] **Step 2: Запустить — падают.**
- [ ] **Step 3: Реализовать** по интерфейсам.
- [ ] **Step 4: Запустить — проходят** — `php artisan test` → PASS.
- [ ] **Step 5: Commit** — `git add backend/app backend/resources backend/routes backend/tests && git commit -m "Сервер: привязка личного Telegram через бота"`

---

### Task 11: Права и видимость телефона

**Files:**
- Create: `backend/app/Policies/{ClientPolicy,LeadPolicy,BookingPolicy,DealPolicy}.php`, `backend/app/Support/PhoneDisplay.php`
- Test: `backend/tests/Feature/Sales/SalesPoliciesTest.php`

**Interfaces:**
- Consumes: `SalesAccess::{canWorkClient,canManageBooking,canEditDeal}`.
- Produces (администратор везде получает `false`; `delete` и `deleteAny` у всех четырёх — `false`):
  - `ClientPolicy`: `viewAny`, `view`, `create` — руководитель и менеджер; `update` — `canWorkClient`; `transfer` — руководитель; `erase` — руководитель, клиент не удалён, нет броней и сделок.
  - `LeadPolicy`: `viewAny`, `view`, `create` — руководитель и менеджер; `update` — `canWorkClient($lead->client)`; `take` — менеджер, клиент неназначен.
  - `BookingPolicy`: `viewAny`, `view`, `create` — руководитель и менеджер; `update` — `false`; `extend`, `cancel`, `deposit` — бронь активна и `canManageBooking`.
  - `DealPolicy`: `viewAny`, `view`, `create` — руководитель и менеджер; `update` — `canEditDeal`; `approve`, `reject` — руководитель и `Pending`; `terminate` — руководитель и `Active`; `manageLease` — руководитель, `Active`, аренда.
- Produces: `PhoneDisplay::for(User $viewer, Client $client, string $phone): string` — `Phone::format`, если `canWorkClient`, иначе `Phone::mask`.

- [ ] **Step 1: Написать падающие тесты**

```php
beforeEach(function () {
    seedSales();
    $this->own = manager(); $this->other = manager();
    $this->client = clientWith(manager: $this->own);
});

it('shows a full phone only to those who may work the client', function () {
    expect(PhoneDisplay::for($this->own, $this->client, '+992931234567'))->toBe('+992 93 123 45 67')
        ->and(PhoneDisplay::for($this->other, $this->client, '+992931234567'))->toBe('+992 93 ••• •• 67')
        ->and(PhoneDisplay::for($this->other, clientWith('+992900000001'), '+992900000001'))->toBe('+992 90 000 00 01');
});

it('lets managers see all clients but change only their own', function () {
    expect($this->other->can('view', $this->client))->toBeTrue()
        ->and($this->other->can('update', $this->client))->toBeFalse()
        ->and($this->own->can('update', $this->client))->toBeTrue()
        ->and($this->own->can('transfer', $this->client))->toBeFalse()
        ->and(director()->can('erase', $this->client))->toBeTrue();
});

it('closes everything sales to the administrator', function () {
    $admin = User::factory()->withMfa()->create(['role' => Role::Admin]);
    expect($admin->can('viewAny', Client::class))->toBeFalse()->and($admin->can('viewAny', Lead::class))->toBeFalse()
        ->and($admin->can('viewAny', Booking::class))->toBeFalse()->and($admin->can('viewAny', Deal::class))->toBeFalse();
});

it('guards deal decisions for the director', function () {
    $deal = Deal::factory()->create(['status' => DealStatus::Pending, 'created_by' => $this->own->id]);
    expect($this->own->can('update', $deal))->toBeTrue()->and($this->own->can('approve', $deal))->toBeFalse()
        ->and(director()->can('approve', $deal))->toBeTrue()->and($this->other->can('update', $deal))->toBeFalse();
});
```

- [ ] **Step 2: Запустить — падают.**
- [ ] **Step 3: Реализовать** по интерфейсам.
- [ ] **Step 4: Запустить — проходят** — `php artisan test` → PASS.
- [ ] **Step 5: Commit** — `git add backend/app backend/tests && git commit -m "Сервер: права на клиентов, заявки, брони и сделки; частичный телефон чужих клиентов"`

---

### Task 12: Админка — клиенты и заявки, удаление по просьбе

**Files:**
- Create: `backend/app/Filament/Resources/Clients/…` (List, Create, Edit, View; таблица, форма, карточка, лента событий), `backend/app/Filament/Resources/Leads/…` (List, Create, View; таблица, форма ручной заявки, карточка), `backend/app/Services/Clients/ClientEraser.php`
- Modify: `ActivityPresenter` (удалённый клиент — «Клиент удалён по просьбе»)
- Test: `backend/tests/Feature/Sales/ClientResourceTest.php`, `backend/tests/Feature/Sales/LeadResourceTest.php`, `backend/tests/Feature/Sales/ClientEraserTest.php`

**Interfaces:**
- Consumes: `ClientDirectory`, `LeadIntake::manual`, `LeadFunnel::{take,move}`, политики задачи 11, `PhoneDisplay`.
- Produces: `ClientEraser::erase(Client $client, User $by): void` — политика `erase`, иначе `ActionRefused`:
  - удаляет телефоны клиента;
  - у его заявок обнуляет `name`, `phone`, `comment`, `ym_uid`, `ga_cid`;
  - клиенту ставит `name = 'Удалён по просьбе'`, обнуляет `notes`, `next_contact_at`, `manager_id`, ставит `erased_at`;
  - удаляет все записи журнала с объектом «этот клиент», затем пишет одну — событие `client_erased`, описание «Данные клиента удалены по просьбе», автор `$by`, без свойств. Удалённые клиенты скрыты из списков.
- Produces, ресурс «Клиенты» (`clients`, группа «Продажи», порядок 10):
  - Таблица: имя, телефон (`PhoneDisplay`), ответственный, следующий контакт, источник, дата. Поиск по имени и телефону (ввод нормализуется и ищется среди `client_phones`). Фильтры «Мои», «Неназначенные».
  - Форма: имя, телефоны (повторитель, каждый через `Phone::normalize`, уникальны — иначе «Этот телефон уже есть у клиента {имя}»), заметки, следующий контакт; руководителю ещё ответственный. Смена телефонов пишет событие журнала `phones_changed`.
  - Карточка: данные, заявки, брони, сделки и лента событий — журнал клиента, его заявок, броней и сделок, новые сверху.
  - Действия карточки: «Заметка» (событие `note` с текстом), «Следующий контакт», «Передать» (руководитель, `ClientDirectory::assign`), «Удалить по просьбе» (руководитель, с подтверждением «Имя, телефоны и заметки будут стёрты без возврата»).
- Produces, ресурс «Заявки» (`leads`, порядок 20):
  - Таблица: дата, тип, статус (значок), клиент, телефон (`PhoneDisplay`), ответственный, источник, код помещения. Фильтры по статусу, типу, источнику, «Мои», «Неназначенные». Сначала новые.
  - Действия строки: «Взять» (`take`) и «Статус» — «В работе» / «Показ назначен» (дата и время) / «Отказ» (причина, для «Другое» — текст).
  - Создание: имя, телефон, тип, источник (без «Сайт»), комментарий, помещение (поиск по коду), код WhatsApp. После ввода 4 знаков код показывает список совпавших кликов за 30 дней («R5K2 · 12.12 14:05 · /kvartira/b6329/ · instagram»), выбранный клик сохраняется как `wa_click_id`. Руководителю — ещё ответственный.

- [ ] **Step 1: Написать падающие тесты**

```php
// ClientEraserTest.php
beforeEach(fn () => seedSales());

it('scrubs a client from leads and the journal', function () {
    $client = clientWith('+992931234567', manager(), 'Фарход');
    $client->update(['notes' => 'Звонить вечером']);
    $lead = app(LeadIntake::class)->fromSite(['type' => 'callback', 'name' => 'Фарход', 'phone' => '931234567', 'comment' => 'после 18:00']);
    app(ClientEraser::class)->erase($client, $d = director());
    $journal = Activity::all()->toJson(JSON_UNESCAPED_UNICODE);
    expect($journal)->not->toContain('Фарход')->not->toContain('Звонить вечером')->not->toContain('931234567')
        ->and($lead->fresh()->only('name', 'phone', 'comment'))->toBe(['name' => null, 'phone' => null, 'comment' => null])
        ->and(Activity::forSubject($client)->sole()->event)->toBe('client_erased')
        ->and(Activity::forSubject($client)->sole()->causer_id)->toBe($d->id);
});

it('refuses to erase a client with a booking', function () {
    $c = clientWith();
    app(BookingService::class)->create(Unit::firstWhere('code', '5-07'), $c, director());
    expect(fn () => app(ClientEraser::class)->erase($c, director()))->toThrow(ActionRefused::class);
});

it('starts a new client when an erased client comes back', function () {
    $old = clientWith('+992931234567');
    app(ClientEraser::class)->erase($old, director());
    $lead = app(LeadIntake::class)->fromSite(['type' => 'callback', 'name' => 'Фарход', 'phone' => '931234567']);
    expect($lead->client_id)->not->toBe($old->id);
});

// LeadResourceTest.php
beforeEach(function () { seedSales(); $this->m = manager(); $this->actingAs($this->m); });

it('masks the phone of another manager\'s client in the list', function () {
    $lead = Lead::factory()->for(clientWith('+992931234567', manager()))->create(['phone' => '+992931234567']);
    livewire(ListLeads::class)->assertCanSeeTableRecords([$lead])->assertSee('+992 93 ••• •• 67')->assertDontSee('123 45 67');
});

it('takes an unassigned lead from the list', function () {
    $lead = Lead::factory()->for(clientWith())->create(['status' => LeadStatus::New]);
    livewire(ListLeads::class)->callAction(TestAction::make('take')->table($lead));
    expect($lead->client->fresh()->manager_id)->toBe($this->m->id);
});

it('asks for a reason before losing a lead', function () {
    $lead = Lead::factory()->for(clientWith(manager: $this->m))->create(['status' => LeadStatus::InProgress]);
    livewire(ListLeads::class)->callAction(TestAction::make('status')->table($lead), ['status' => 'lost'])->assertHasActionErrors(['lost_reason']);
});

it('creates a manual lead with a WhatsApp code', function () {
    $click = WaClick::create(['code' => 'R5K2', 'page' => '/kvartira/b6329/', 'utm_source' => 'instagram', 'created_at' => now()]);
    livewire(CreateLead::class)->fillForm(['name' => 'Зарина', 'phone' => '+992 90 111 22 33', 'type' => 'callback',
        'source' => 'whatsapp', 'wa_code' => 'R5K2', 'wa_click_id' => $click->id])->call('create')->assertHasNoFormErrors();
    expect(Lead::latest('id')->first()->utm_source)->toBe('instagram');
});

// ClientResourceTest.php
beforeEach(fn () => seedSales());

it('keeps a manager out of another manager\'s client form', function () {
    $client = clientWith(manager: manager());
    $this->actingAs(manager())->get(ClientResource::getUrl('edit', ['record' => $client]))->assertForbidden();
});

it('refuses a phone that belongs to another client', function () {
    clientWith('+992931234567', name: 'Фарход');
    $this->actingAs(manager());
    livewire(CreateClient::class)->fillForm(['name' => 'Новый', 'phones' => [['phone' => '93 123 45 67']]])
        ->call('create')->assertHasFormErrors();
});

it('lets the director transfer a client', function () {
    $this->actingAs(director());
    $client = clientWith(manager: manager()); $to = manager('Алишер');
    livewire(ViewClient::class, ['record' => $client->getKey()])->callAction('transfer', ['manager_id' => $to->id]);
    expect($client->fresh()->manager_id)->toBe($to->id);
});
```

> Ключи формы (`phones.*.phone`, `wa_code`, `wa_click_id`, `status`, `lost_reason`, `manager_id`) и имена действий (`take`, `status`, `transfer`, `note`, `nextContact`, `erase`) — те, что заданы в этих тестах. Действия строк таблицы проверяются через `Filament\Actions\Testing\TestAction::make(...)->table($record)`.

- [ ] **Step 2: Запустить — падают.**
- [ ] **Step 3: Реализовать** ресурсы (раскладка как у `Units`: `Pages/`, `Schemas/`, `Tables/`), `ClientEraser`. Действия ловят `ActionRefused`.
- [ ] **Step 4: Запустить — проходят** — `php artisan test` → PASS.
- [ ] **Step 5: Commit** — `git add backend/app backend/resources backend/tests && git commit -m "Сервер: клиенты и заявки в админке, удаление данных по просьбе клиента"`

---

### Task 13: Админка — брони и сделки

**Files:**
- Create: `backend/app/Filament/Resources/Bookings/…` (List, View), `backend/app/Filament/Resources/Deals/…` (List, Create, Edit, View; форма с расчётом)
- Modify: `backend/app/Filament/Resources/Units/Pages/ViewUnit.php` (действия «Забронировать», «Оформить продажу», блок «Бронь / сделка»), `backend/app/Filament/Resources/Clients/Pages/ViewClient.php` (те же два действия)
- Test: `backend/tests/Feature/Sales/BookingResourceTest.php`, `backend/tests/Feature/Sales/DealResourceTest.php`

**Interfaces:**
- Consumes: `BookingService`, `DealService`, `DealPricing`, политики задачи 11.
- Produces, «Брони» (`bookings`, порядок 30):
  - Таблица: код помещения, клиент, ответственный, срок (красным, если меньше суток), задаток, статус. Фильтры «Активные» (по умолчанию), «Мои», «Нужно решить».
  - Действия карточки: `extend` («Продлить»: новый срок и причина), `cancel` («Снять»: причина), `deposit` («Задаток»: сумма, дата, способ), `sell` («Оформить продажу» → `/admin/deals/create?booking={id}`).
- Produces, «Забронировать» (`book`): на карточке свободного помещения — выбор клиента (поиск по имени и телефону; менеджеру — только свои и неназначенные) и срок (по умолчанию `now + booking_days`); на карточке клиента — выбор свободного помещения по коду.
- Produces, «Сделки» (`deals`, порядок 40):
  - Таблица: дата, помещение, основной покупатель, менеджер, итог или ставка в месяц, статус, причины согласования. Фильтры по статусу и «Мои».
  - Страница создания читает `?booking=`, `?unit=`, `?client=` (свойства `#[Url]`) и подставляет их в форму: из брони — помещение, клиента основным покупателем, менеджера, сегодняшнюю дату, вид «Продажа». Поля: `unit_id`, `buyer_ids`, `primary_buyer_id`, `manager_id` (у менеджера — он сам, поле закрыто), `deal_date`, `kind`, `payment`, `down_payment`, `installment_months` (число; подсказка — разрешённые сроки), `discount_type`, `discount_value`, `list_price` (только если у брони и помещения нет цены), `lease_rate`, `lease_from`, `lease_to`, `note`.
  - Блок «Расчёт» живой, через `DealPricing::quote`: по прайсу, скидка за оплату сразу, своя скидка, итог, задаток, к оплате. Если сделка уйдёт на согласование, тут же предупреждение с причинами.
  - Сохранение — `DealService::create` или `update`. Уведомление: «Продажа оформлена» или «Отправлено на согласование: {причины}».
  - Правка — та же форма, помещение закрыто, доступ по политике `update`.
  - Действия карточки: `approve`, `reject` (причина), `terminate` (причина), `extendLease` (дата «по»), `completeLease`.

- [ ] **Step 1: Написать падающие тесты**

```php
// BookingResourceTest.php
beforeEach(function () { seedSales(); $this->m = manager(); $this->actingAs($this->m); $this->unit = Unit::firstWhere('code', '5-07'); });

it('books a unit from its card', function () {
    $c = clientWith(manager: $this->m);
    livewire(ViewUnit::class, ['record' => $this->unit->getKey()])->callAction('book', ['client_id' => $c->id]);
    expect($this->unit->fresh()->status)->toBe(UnitStatus::Reserved);
});

it('shows the refusal when a manager extends past the limit', function () {
    $b = app(BookingService::class)->create($this->unit, clientWith(manager: $this->m), $this->m);
    livewire(ViewBooking::class, ['record' => $b->getKey()])
        ->callAction('extend', ['expires_at' => now()->addDays(30)->format('Y-m-d H:i'), 'reason' => 'просит'])
        ->assertNotified();
    expect($b->fresh()->expires_at->lt(now()->addDays(15)))->toBeTrue();
});

// DealResourceTest.php
beforeEach(function () { seedSales(); $this->m = manager(); $this->unit = Unit::firstWhere('code', '5-07'); $this->c = clientWith(manager: $this->m); });

it('sells from a booking through the form', function () {
    $b = app(BookingService::class)->create($this->unit, $this->c, $this->m);
    $this->actingAs($this->m);
    Livewire::withQueryParams(['booking' => $b->id])->test(CreateDeal::class)
        ->fillForm(['payment' => 'full'])->call('create')->assertHasNoFormErrors();
    expect($this->unit->fresh()->status)->toBe(UnitStatus::Sold);
});

it('sends a discounted sale for approval and lets the director approve it', function () {
    $this->actingAs($this->m);
    Livewire::withQueryParams(['unit' => $this->unit->id])->test(CreateDeal::class)
        ->fillForm(['buyer_ids' => [$this->c->id], 'primary_buyer_id' => $this->c->id, 'kind' => 'sale', 'payment' => 'full',
            'discount_type' => 'amount', 'discount_value' => 1000])
        ->call('create')->assertHasNoFormErrors();
    $deal = Deal::sole();
    expect($deal->status)->toBe(DealStatus::Pending);
    livewire(ViewDeal::class, ['record' => $deal->getKey()])->assertActionHidden('approve');
    $this->actingAs(director());
    livewire(ViewDeal::class, ['record' => $deal->getKey()])->callAction('approve');
    expect($deal->fresh()->status)->toBe(DealStatus::Active);
});

it('needs a reason to reject', function () {
    $deal = app(DealService::class)->create(new DealInput(unit: $this->unit, buyerIds: [$this->c->id], primaryBuyerId: $this->c->id,
        manager: $this->m, date: today(), kind: DealKind::Sale, payment: PaymentMethod::Full,
        discountType: DiscountType::Amount, discountValue: 1000), $this->m);
    $this->actingAs(director());
    livewire(ViewDeal::class, ['record' => $deal->getKey()])->callAction('reject', ['reason' => ''])->assertHasActionErrors(['reason']);
});

it('keeps a manager out of editing an active deal', function () {
    $deal = app(DealService::class)->create(new DealInput(unit: $this->unit, buyerIds: [$this->c->id], primaryBuyerId: $this->c->id,
        manager: $this->m, date: today(), kind: DealKind::Sale, payment: PaymentMethod::Full), $this->m);
    $this->actingAs($this->m)->get(DealResource::getUrl('edit', ['record' => $deal]))->assertForbidden();
});
```

- [ ] **Step 2: Запустить — падают.**
- [ ] **Step 3: Реализовать** по интерфейсам. Действия ловят `ActionRefused` и показывают уведомление `danger`.
- [ ] **Step 4: Запустить — проходят** — `php artisan test` → PASS.
- [ ] **Step 5: Commit** — `git add backend/app backend/tests && git commit -m "Сервер: брони и сделки в админке, расчёт цены в форме продажи"`

---

### Task 14: «Задачи на сегодня»

**Files:**
- Create: `backend/app/Services/Tasks/TodayTasks.php`, `backend/app/Filament/Pages/TodayTasksPage.php`, `backend/resources/views/filament/pages/today-tasks.blade.php`
- Test: `backend/tests/Feature/Sales/TodayTasksTest.php`

**Interfaces:**
- Produces: `TodayTasks::for(User $user): array{contacts: Collection, unassigned: Collection, ending: Collection, pendingDeals: Collection, toDecide: Collection, endedLeases: Collection}` и `TodayTasks::count(User $user): int` (сумма всех списков).
  - `contacts` — неудалённые клиенты с `next_contact_at` не позже конца сегодняшнего дня: у менеджера — свои, у руководителя — все.
  - `unassigned` — заявки `New` неназначенных клиентов (все видят все).
  - `ending` — активные брони со сроком в ближайшие 24 часа: у менеджера — его клиентов.
  - Только у руководителя (у менеджера пустые): `pendingDeals`, `toDecide` (`Booking::needsDecision`), `endedLeases` (`Deal::leaseEnded`).
- Produces: страница (slug `tasks`, «Задачи на сегодня», группа «Продажи», порядок 5) со списками-ссылками на карточки. Значок меню — `count()`, `null` при нуле; цвет `danger`, если есть просроченный контакт, иначе `warning`. Главная админки остаётся шахматкой.

- [ ] **Step 1: Написать падающие тесты**

```php
beforeEach(function () { seedSales(); $this->m = manager(); });

it('gives a manager own contacts, free leads and own ending bookings', function () {
    clientWith('+992900000001', $this->m)->update(['next_contact_at' => now()->subHour()]);
    clientWith('+992900000002', manager())->update(['next_contact_at' => now()->subHour()]);
    Lead::factory()->for(clientWith('+992900000003'))->create(['status' => LeadStatus::New]);
    $b = app(BookingService::class)->create(Unit::firstWhere('code', '5-07'), clientWith('+992900000004', $this->m), $this->m, now()->addHours(5));
    $t = app(TodayTasks::class)->for($this->m);
    expect($t['contacts'])->toHaveCount(1)->and($t['unassigned'])->toHaveCount(1)
        ->and($t['ending']->pluck('id')->all())->toBe([$b->id])->and($t['pendingDeals'])->toBeEmpty()
        ->and(app(TodayTasks::class)->count($this->m))->toBe(3);
});

it('adds decisions for the director', function () {
    $c = clientWith(manager: $this->m);
    app(DealService::class)->create(new DealInput(unit: Unit::firstWhere('code', '5-07'), buyerIds: [$c->id], primaryBuyerId: $c->id,
        manager: $this->m, date: today(), kind: DealKind::Sale, payment: PaymentMethod::Full,
        discountType: DiscountType::Amount, discountValue: 1000), $this->m);
    expect(app(TodayTasks::class)->for(director())['pendingDeals'])->toHaveCount(1);
});

it('shows the page with a badge', function () {
    clientWith(manager: $this->m)->update(['next_contact_at' => now()->subHour()]);
    $this->actingAs($this->m);
    expect(TodayTasksPage::getNavigationBadge())->toBe('1');
    $this->get('/admin/tasks')->assertOk()->assertSee('Фарход');
});
```

- [ ] **Step 2: Запустить — падают.**
- [ ] **Step 3: Реализовать** по интерфейсам.
- [ ] **Step 4: Запустить — проходят** — `php artisan test` → PASS.
- [ ] **Step 5: Commit** — `git add backend/app backend/resources backend/tests && git commit -m "Сервер: экран «Задачи на сегодня» со счётчиком в меню"`

---

### Task 15: Сайт — срок брони и коммерческие лоты из API

**Files:**
- Modify: `frontend/src/lib/site.ts` (`BOOKING_DAYS = 7`), `frontend/src/scripts/inventory.ts`, `frontend/src/pages/kvartira/[id].astro` (две строки «на 7 дней»)
- Test: `frontend/tests/site/inventory.test.ts`

**Interfaces:**
- Produces: в `Inventory` — `bookingDays: number` (из `booking_days`, целое 1–90, иначе `BOOKING_DAYS`) и `lots: CommercialLot[]`. `export interface CommercialLot { code: string; floor: string; number: string; area: number; dealType: 'sale' | 'lease' | 'sale_or_lease' | null; price: number | null; status: PublicStatus }` — помещения с `type === 'commercial'`, неверные записи пропускаются. `fallbackInventory()` — `bookingDays: BOOKING_DAYS`, `lots: []`.
- Produces: `export function daysText(n: number): string` — «1 день», «3 дня», «7 дней», «14 дней», «21 день».
- Страница планировки: «на 7 дней» → `<span data-booking-days>{daysText(BOOKING_DAYS)}</span>`; скрипт страницы после `loadInventory()` пишет `daysText(inv.bookingDays)`.

- [ ] **Step 1: Написать падающие тесты**

```ts
it('reads the booking term and falls back to 7', () => {
  expect(parseInventory({ ...sample, booking_days: 10 })!.bookingDays).toBe(10);
  expect(parseInventory({ ...sample })!.bookingDays).toBe(7);
  expect(parseInventory({ ...sample, booking_days: 'x' })!.bookingDays).toBe(7);
  expect(fallbackInventory().bookingDays).toBe(7);
});

it('collects commercial lots', () => {
  const inv = parseInventory({ ...sample, units: [...sample.units,
    { code: 'B-01', type: 'commercial', floor: 'B', number: 'B-01', area: 120.5, status: 'free', price: null, deal_type: 'lease' }] })!;
  expect(inv.lots).toEqual([{ code: 'B-01', floor: 'B', number: 'B-01', area: 120.5, dealType: 'lease', price: null, status: 'free' }]);
  expect(fallbackInventory().lots).toEqual([]);
});

it('words days in Russian', () => {
  expect([1, 3, 7, 14, 21].map(daysText)).toEqual(['1 день', '3 дня', '7 дней', '14 дней', '21 день']);
});
```

> `sample` — образец ответа, которым уже пользуется этот файл тестов.

- [ ] **Step 2: Запустить — падают** — `npm test` → FAIL.
- [ ] **Step 3: Реализовать.**
- [ ] **Step 4: Запустить — проходят** — `npm test` → PASS; `npm run build` → без ошибок.
- [ ] **Step 5: Commit** — `git add frontend/src frontend/tests && git commit -m "Сайт: срок брони и коммерческие лоты из API наличия"`

---

### Task 16: Сайт — форма заявки

**Files:**
- Create: `frontend/src/lib/phone.ts`, `frontend/src/scripts/attribution.ts`, `frontend/src/scripts/lead-form.ts`, `frontend/src/components/LeadModal.astro`
- Modify: `frontend/src/layouts/Base.astro` (окно и скрипт — только при `PUBLIC_CRM_API`), `frontend/src/components/{Header,Footer,BottomBar}.astro` («Перезвоните мне»), `frontend/src/pages/kvartira/[id].astro` («Забронировать», «Записаться на показ»), `frontend/src/pages/index.astro` («Прислать цены и планировки»)
- Test: `frontend/tests/site/{phone,attribution,lead-form}.test.ts`

**Interfaces:**
- Produces, `src/lib/phone.ts`:
  - `COUNTRY_CODES: { code: string; label: string }[]` — `+992` Таджикистан (первым), `+7` Россия, Казахстан, `+998` Узбекистан, `+996` Кыргызстан, `+993` Туркменистан, `+90` Турция, `+971` ОАЭ, `+82` Корея, `+1` США, Канада, `+44` Великобритания, `+49` Германия;
  - `formatLocal(code: string, input: string): string` — для `+992` маска `93 123 45 67`, для остальных только цифры;
  - `fullPhone(code: string, input: string): string | null` — `+992` требует 9 цифр; остальные — 6–13 цифр и всего не больше 15.
- Produces, `src/scripts/attribution.ts`:
  - `captureAttribution(url: URL, referrer: string, now: number, store: Storage): void` — первый заход: сохраняет в `lv:attr` `{ utm, referrer, t }` (`utm_*` из адреса, внешний referrer) и не перезаписывает 30 дней;
  - `readAttribution(now: number, store: Storage): { utm: Record<string, string>; referrer: string }`;
  - `analyticsIds(cookie: string): { ym_uid?: string; ga_cid?: string }` — из `_ym_uid` и `_ga=GA1.1.X.Y` → `X.Y`.
- Produces, `src/scripts/lead-form.ts`:
  - `type LeadType = 'callback' | 'visit' | 'booking' | 'prices' | 'commercial'`;
  - `LEAD_TITLES` — «Перезвоните мне», «Записаться на показ», «Забронировать», «Прислать цены и планировки», «Коммерческое помещение»;
  - `interface LeadContext { type: LeadType; unitCode?: string; layout?: string; floor?: string; note?: string }`;
  - `buildPayload(ctx, fields: { name: string; phone: string; comment?: string; visitAt?: string; website?: string }, attr, ids, page: string): Record<string, unknown>` — ключи API задачи 4 и `consent: true`;
  - `leadWaText(ctx, fields): string` = `` `Здравствуйте! ${LEAD_TITLES[type]}${note ? `: ${note}` : ''}. Имя: ${name}, телефон: ${phone}.${comment ? ` ${comment}` : ''}` ``;
  - `submitLead(api: string, payload, opts?: { fetchImpl?: typeof fetch; timeoutMs?: number }): Promise<{ ok: true; number: number } | { ok: false; fields?: Record<string, string[]> }>` — `POST {api}/api/v1/leads`, таймаут по умолчанию 10 000 мс, никогда не отклоняется;
  - `initLeadForms(api: string): void` — кнопки `[data-lead]` (`data-lead` = тип, `data-unit`, `data-layout`, `data-floor`, `data-note`) открывают окно.
- Окно `LeadModal.astro`:
  - `<dialog id="lead">`: заголовок по типу; поля — имя, код страны и телефон, комментарий, для «Показа» — `datetime-local`; ловушка `website` спрятана от людей (`tabindex="-1"`, `autocomplete="off"`, вне экрана);
  - строка согласия «Отправляя форму, вы соглашаетесь на обработку персональных данных» со ссылкой на `/privacy/`, кнопка «Отправить»;
  - успех: «Отправлено. Номер заявки — {n}. Мы свяжемся с вами: {SITE.hours}.»;
  - сбой: «Не удалось отправить.» и кнопка «Написать в WhatsApp» со ссылкой `waLink(leadWaText(…))`; ошибки `422` — под полями;
  - вид — токены `global.css`, светлые и тёмные (`.tone-dark`) страницы.
- Кнопки (только при `PUBLIC_CRM_API`, WhatsApp остаётся рядом):
  - «Перезвоните мне» — шапка, подвал, нижняя панель;
  - «Забронировать» на странице планировки — `data-lead="booking"` с кодом первой свободной квартиры выбранного этажа из `layoutOnFloor`; если свободных нет — `data-lead="callback"` с `data-note` «Планировка {название}, {этаж}»;
  - «Записаться на показ» там же (*решение плана:* описание задаёт тип «Показ», но не место кнопки);
  - «Прислать цены и планировки» — в блоке цен главной.

- [ ] **Step 1: Написать падающие тесты**

```ts
// phone.test.ts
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

// attribution.test.ts
it('keeps the first visit for 30 days', () => {
  const store = new MemoryStorage();
  const day = 86_400_000;
  captureAttribution(new URL('https://x/?utm_source=instagram&utm_medium=cpc'), 'https://instagram.com/', 0, store);
  captureAttribution(new URL('https://x/?utm_source=google'), '', 10 * day, store);
  expect(readAttribution(10 * day, store)).toEqual({ utm: { utm_source: 'instagram', utm_medium: 'cpc' }, referrer: 'https://instagram.com/' });
  captureAttribution(new URL('https://x/?utm_source=google'), '', 31 * day, store);
  expect(readAttribution(31 * day, store).utm).toEqual({ utm_source: 'google' });
});
it('reads analytics ids from cookies', () => {
  expect(analyticsIds('_ym_uid=1700000000123; _ga=GA1.1.555.666')).toEqual({ ym_uid: '1700000000123', ga_cid: '555.666' });
});

// lead-form.test.ts
const ctx = { type: 'booking', unitCode: '5-07', note: '2-комн., 5 этаж' } as const;
it('returns the number only after 201', async () => {
  const f = vi.fn().mockResolvedValue(new Response('{"number":123}', { status: 201 }));
  expect(await submitLead('https://crm', {}, { fetchImpl: f })).toEqual({ ok: true, number: 123 });
  expect(f.mock.calls[0][0]).toBe('https://crm/api/v1/leads');
});
it('passes field errors on 422 and fails on anything else', async () => {
  const bad = vi.fn().mockResolvedValue(new Response('{"errors":{"phone":["Проверьте номер телефона"]}}', { status: 422 }));
  expect(await submitLead('https://crm', {}, { fetchImpl: bad })).toEqual({ ok: false, fields: { phone: ['Проверьте номер телефона'] } });
  const down = vi.fn().mockResolvedValue(new Response('', { status: 500 }));
  expect(await submitLead('https://crm', {}, { fetchImpl: down })).toEqual({ ok: false });
});
it('gives up after the timeout', async () => {
  const hang = vi.fn((_: string, o: RequestInit) => new Promise((_, rej) => o.signal!.addEventListener('abort', () => rej(new Error('abort')))));
  expect(await submitLead('https://crm', {}, { fetchImpl: hang as any, timeoutMs: 20 })).toEqual({ ok: false });
});
it('builds the WhatsApp fallback text', () => {
  expect(leadWaText(ctx, { name: 'Фарход', phone: '+992 93 123 45 67', comment: 'после 18:00' }))
    .toBe('Здравствуйте! Забронировать: 2-комн., 5 этаж. Имя: Фарход, телефон: +992 93 123 45 67. после 18:00');
});
it('sends everything the server needs', () => {
  const p = buildPayload(ctx, { name: 'Фарход', phone: '+992931234567', website: '' },
    { utm: { utm_source: 'instagram' }, referrer: 'https://instagram.com/' }, { ym_uid: '1' }, '/kvartira/b6329/');
  expect(p).toMatchObject({ type: 'booking', unit_code: '5-07', name: 'Фарход', phone: '+992931234567', utm_source: 'instagram',
    referrer: 'https://instagram.com/', ym_uid: '1', page: '/kvartira/b6329/', consent: true, website: '' });
});
```

> `MemoryStorage` — простая реализация `Storage` в тесте (как в `inventory.test.ts`, если там уже есть такая).

- [ ] **Step 2: Запустить — падают** — `npm test` → FAIL.
- [ ] **Step 3: Реализовать** модули, окно и кнопки.
- [ ] **Step 4: Проверить**
  - `npm test` → PASS.
  - `npm run build` (без `PUBLIC_CRM_API`) → `grep -rl 'data-lead\|id="lead"' dist --include=*.html` ничего не находит.
  - `PUBLIC_CRM_API=http://backend.test npm run build` → строка есть в `dist/index.html` и `dist/kvartira/*/index.html`.
  - Вручную: `npm run dev` с `PUBLIC_CRM_API=http://backend.test` и запущенным сервером → отправка формы даёт номер, заявка видна в админке; при выключенном сервере — «Не удалось отправить» и WhatsApp.
- [ ] **Step 5: Commit** — `git add frontend/src frontend/tests && git commit -m "Сайт: форма заявки с запасным WhatsApp, «Перезвоните мне», бронь с кодом квартиры"`

---

### Task 17: Сайт — коды кликов WhatsApp

**Files:**
- Create: `frontend/src/scripts/wa-track.ts`
- Modify: `frontend/src/layouts/Base.astro` (подключение при `PUBLIC_CRM_API`), `frontend/src/pages/kvartira/[id].astro` (`data-layout` и `data-unit` у ссылок WhatsApp)
- Test: `frontend/tests/site/wa-track.test.ts`

**Interfaces:**
- Produces:
  - `WA_ALPHABET = 'ACDEFGHJKMNPQRTUVWXY34679'`; `makeCode(rand: () => number = Math.random): string` — 4 знака из алфавита;
  - `withCode(href: string, code: string): string` — дописывает к параметру `text` строку `\nКод: {code}` (без `text` — `Код: {code}`);
  - `clickPayload(code: string, link: Element, page: string, utm: Record<string, string>): Record<string, string>` — `code`, `page`, `unit_code` и `layout` из ближайших `data-unit` / `data-layout`, `utm_*`;
  - `installWaTracking(api: string): void` — перехват кликов по `a[href^="https://wa.me/"]` в фазе захвата. Исходный адрес хранится в `data-wa-base`, чтобы код не дописывался дважды. Запись уходит `navigator.sendBeacon(api + '/api/v1/wa-clicks', new Blob([json], { type: 'text/plain;charset=UTF-8' }))`.

- [ ] **Step 1: Написать падающие тесты**

```ts
it('makes four-character codes without look-alikes', () => {
  let i = 0;
  const code = makeCode(() => [0, 0.5, 0.99, 0.2][i++ % 4]);
  expect(code).toHaveLength(4);
  expect([...code].every((ch) => WA_ALPHABET.includes(ch))).toBe(true);
  expect(WA_ALPHABET).not.toMatch(/[0O1IL5S2Z8B]/);
});
it('adds the code to the message text', () => {
  const href = withCode('https://wa.me/992935785555?text=' + encodeURIComponent('Здравствуйте!'), 'R5K2');
  expect(new URL(href).searchParams.get('text')).toBe('Здравствуйте!\nКод: R5K2');
  expect(new URL(withCode('https://wa.me/992935785555', 'R5K2')).searchParams.get('text')).toBe('Код: R5K2');
});
it('describes the click without personal data', () => {
  document.body.innerHTML = '<div data-layout="b6329" data-unit="5-07"><a id="w" href="https://wa.me/1">WA</a></div>';
  expect(clickPayload('R5K2', document.getElementById('w')!, '/kvartira/b6329/', { utm_source: 'instagram' }))
    .toEqual({ code: 'R5K2', page: '/kvartira/b6329/', unit_code: '5-07', layout: 'b6329', utm_source: 'instagram' });
});
```

> Тест с `document` требует окружения `happy-dom` или `jsdom` для этого файла (`// @vitest-environment happy-dom`). Если пакета нет в `frontend/package.json`, ставится `happy-dom` как dev-зависимость.

- [ ] **Step 2: Запустить — падают.**
- [ ] **Step 3: Реализовать.**
- [ ] **Step 4: Проверить** — `npm test` → PASS. Вручную в `npm run dev` с API: клик WhatsApp открывает чат с «Код: XXXX», в таблице `wa_clicks` появляется строка.
- [ ] **Step 5: Commit** — `git add frontend/src frontend/tests frontend/package.json frontend/package-lock.json && git commit -m "Сайт: код клика в сообщении WhatsApp для связи чата с рекламой"`

---

### Task 18: Сайт — страницы `/kommercia/` и `/privacy/`

**Files:**
- Create: `frontend/src/pages/kommercia/index.astro`, `frontend/src/pages/privacy/index.astro`, `frontend/src/scripts/kommercia-view.ts`
- Modify: `frontend/src/components/Footer.astro` (ссылки «Коммерческие помещения», «Политика конфиденциальности»), `frontend/src/components/Header.astro` (пункт «Коммерция» в меню)
- Test: `frontend/tests/site/kommercia-view.test.ts`

**Interfaces:**
- Consumes: `loadInventory`, `Inventory.lots`.
- Produces: `lotRows(inv: Inventory): { code: string; title: string; area: string; deal: string; price: string }[]` — только свободные лоты; порядок: этаж `1`, потом `B`, внутри — по номеру. `title` — «№ {number} · 1 этаж» / «№ {number} · нижний уровень»; `area` — «120,5 м²»; `deal` — «продажа» / «аренда» / «продажа или аренда»; `price` — «441 595 сомони» или «по запросу».
- Страница `/kommercia/`:
  - заголовок «Коммерческие помещения», текст «1 647 м² под магазины и сервис — 1 этаж и нижний уровень.»;
  - список лотов: при живых данных и непустом `lotRows`, у каждого кнопка «Узнать подробнее» (`data-lead="commercial"`, `data-unit`) — только с API;
  - кнопка «Оставить заявку» (`data-lead="commercial"`) — только с API, без API — WhatsApp «Здравствуйте! Интересует коммерческое помещение в Retan Plaza.».
- Страница `/privacy/`, «Политика обработки персональных данных», редакция от 16.12.2026. Разделы:
  - кто оператор (Retan Group, контакты из `SITE`);
  - что собираем (имя, телефон, комментарий, страница, UTM, referrer, id счётчиков);
  - зачем (ответить на заявку, вести продажу);
  - где хранится (сервер за пределами Таджикистана);
  - кому передаётся (Telegram — уведомления отделу продаж; Яндекс Метрика и Google Analytics — посещения);
  - сроки (пока идёт работа с клиентом и по закону; резервные копии обновляются, старые данные уходят из них по мере замены — срок хранения копий из `backend/README.md`);
  - как попросить удалить (телефон и WhatsApp из `SITE`).
  - Текст пишем мы, в начале страницы комментарий в коде `<!-- Текст подготовлен для проверки юристом заказчика -->`.

- [ ] **Step 1: Написать падающий тест**

```ts
it('lists free lots in floor order with prices or on request', () => {
  const inv = { ...fallbackInventory(), live: true, lots: [
    { code: 'B-01', floor: 'B', number: 'B-01', area: 120.5, dealType: 'lease', price: null, status: 'free' },
    { code: '1-02', floor: '1', number: '1-02', area: 80, dealType: 'sale', price: 441595, status: 'free' },
    { code: '1-01', floor: '1', number: '1-01', area: 60, dealType: 'sale', price: 300000, status: 'sold' },
  ] } as Inventory;
  expect(lotRows(inv)).toEqual([
    { code: '1-02', title: '№ 1-02 · 1 этаж', area: '80 м²', deal: 'продажа', price: '441 595 сомони' },
    { code: 'B-01', title: '№ B-01 · нижний уровень', area: '120,5 м²', deal: 'аренда', price: 'по запросу' },
  ]);
});
```

- [ ] **Step 2: Запустить — падает.**
- [ ] **Step 3: Реализовать** страницы. Формат денег и площади — существующими функциями сайта, если они есть, иначе — в `kommercia-view.ts`.
- [ ] **Step 4: Проверить** — `npm test` → PASS; `npm run build` → есть `dist/kommercia/index.html` и `dist/privacy/index.html`; в подвале каждой страницы ссылка на `/privacy/`.
- [ ] **Step 5: Commit** — `git add frontend/src frontend/tests && git commit -m "Сайт: страницы коммерческих помещений и политики конфиденциальности"`

---

### Task 19: Сайт — аналитика

**Files:**
- Create: `frontend/src/components/Analytics.astro`, `frontend/src/scripts/analytics.ts`
- Modify: `frontend/src/lib/site.ts` (`ANALYTICS = { metrika: '', ga4: '' }`), `frontend/src/layouts/Base.astro`, места целей: `lead-form.ts`, `wa-track.ts` или общий обработчик кликов, `common.ts` (`toggleFav`), `Model3D.astro`, `kvartira/[id].astro`
- Test: `frontend/tests/site/analytics.test.ts`

**Interfaces:**
- Produces:
  - `type GoalName = 'lead_callback' | 'lead_visit' | 'lead_booking' | 'lead_prices' | 'lead_commercial' | 'wa_click' | 'phone_click' | 'model_open' | 'tour_open' | 'fav_add'`;
  - `goal(name: GoalName, params?: Record<string, string>): void` — `window.ym?.(id, 'reachGoal', name, params)`, где `id` берётся из `document.documentElement.dataset.ym`, и `window.gtag?.('event', name, params)`; без счётчиков ничего не делает и не бросает.
- `Analytics.astro` в `<head>`: при непустом `ANALYTICS.metrika` — код Метрики с `webvisor: true, clickmap: true, trackLinks: true, accurateTrackBounce: true` и `data-ym` на `<html>`; при непустом `ga4` — `gtag.js`. Пустые номера — ничего не выводится.
- Цели:
  - `lead_{type}` — после ответа `201`;
  - `wa_click` — клик по `https://wa.me/`;
  - `phone_click` — клик по `tel:`;
  - `model_open` — пользователь открыл 3D;
  - `tour_open` — клик по `[data-tour-open]`;
  - `fav_add` — `toggleFav` вернул `true`.

- [ ] **Step 1: Написать падающие тесты**

```ts
it('reports a goal to both counters', () => {
  document.documentElement.dataset.ym = '123';
  const ym = vi.fn(); const gtag = vi.fn();
  Object.assign(window, { ym, gtag });
  goal('lead_booking', { unit: '5-07' });
  expect(ym).toHaveBeenCalledWith(123, 'reachGoal', 'lead_booking', { unit: '5-07' });
  expect(gtag).toHaveBeenCalledWith('event', 'lead_booking', { unit: '5-07' });
});
it('does nothing without counters', () => {
  delete (window as any).ym; delete (window as any).gtag; delete document.documentElement.dataset.ym;
  expect(() => goal('wa_click')).not.toThrow();
});
```

- [ ] **Step 2: Запустить — падают.**
- [ ] **Step 3: Реализовать.**
- [ ] **Step 4: Проверить** — `npm test` → PASS; `npm run build` с пустыми номерами → `grep -rl 'mc.yandex\|googletagmanager' dist --include=*.html` ничего не находит.
- [ ] **Step 5: Commit** — `git add frontend/src frontend/tests && git commit -m "Сайт: Яндекс Метрика и GA4 по номерам из site.ts, цели"`

---

### Task 20: Инструкция менеджера, README, проверка целиком

**Files:**
- Create: `docs/manager-guide.md`
- Modify: `backend/README.md`, `frontend/README.md`, `README.md` (корень)

- [ ] **Step 1: Инструкция менеджера** — `docs/manager-guide.md`, 1–2 страницы, простым языком, без технических слов. Разделы:
  1. Вход и «Задачи на сегодня».
  2. Заявка с сайта: «Взять», статусы, отказ с причиной.
  3. Заявка из WhatsApp, звонка или офиса: как завести, где взять код «Код: R5K2».
  4. Клиент: телефоны, заметка, следующий контакт; почему у чужих клиентов телефон скрыт.
  5. Бронь: поставить, задаток, продлить (до 14 дней сам, дальше — руководитель), снять.
  6. Продажа: из брони, «Сразу» и «Рассрочка», своя скидка и согласование, что видит руководитель.
  7. Telegram: как привязать.
- [ ] **Step 2: `backend/README.md`.**
  - Раздел «Telegram»: бот в BotFather, добавить бота в группу, узнать id группы (`getUpdates`), четыре переменные `.env`, `php artisan telegram:webhook` после выкладки, где менеджер привязывает личный чат.
  - Раздел «Продажи по расписанию»: `sales:tick` каждые 5 минут через тот же cron `schedule:run`.
  - Строка: в боевом `.env` `QUEUE_CONNECTION=database`, иначе сбой Telegram мешает приёму заявок.
- [ ] **Step 3: `frontend/README.md`.** Формы, «Перезвоните мне» и коды WhatsApp появляются только при `PUBLIC_CRM_API`; номера счётчиков — `ANALYTICS` в `src/lib/site.ts`; адрес сайта должен быть в `SITE_ORIGINS` сервера. Корневой `README.md` — одна строка про этап 2 и ссылка на инструкцию менеджера.
- [ ] **Step 4: Проверка целиком.**
  - `php artisan test` (в `backend/`) → PASS.
  - `npm test` (в `frontend/`) → PASS.
  - `npm run build` → PASS, страниц на 2 больше, чем было (21 → 23).
  - Вручную в браузере (`backend.test` + `npm run dev` с `PUBLIC_CRM_API=http://backend.test`):
    1. Заявка с сайта → видна в «Заявках».
    2. «Взять» → бронь с карточки помещения → на сайте помещение «забронировано» в течение минуты.
    3. Продажа со скидкой от менеджера → «на согласовании» → руководитель одобряет → на сайте «продано».
    4. При выключенном сервере форма даёт WhatsApp.
- [ ] **Step 5: Commit** — `git add docs/manager-guide.md backend/README.md frontend/README.md README.md && git commit -m "Документы: инструкция менеджера, настройка Telegram и форм"`
