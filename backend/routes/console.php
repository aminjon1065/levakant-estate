<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Hostinger без постоянных процессов: очередь разбирается из планировщика (cron раз в минуту).
Schedule::command('queue:work --stop-when-empty --max-time=50')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->timezone('Asia/Dushanbe');

// Брони: снятие истёкших и напоминания менеджерам и руководителю.
Schedule::command('sales:tick')
    ->everyFiveMinutes()
    ->withoutOverlapping(5)
    ->timezone('Asia/Dushanbe');

// Резервные копии: база и планы лотов.
Schedule::command('backup:run')->dailyAt('03:00')->timezone('Asia/Dushanbe');
Schedule::command('backup:clean')->dailyAt('03:30')->timezone('Asia/Dushanbe');
// Проверка свежести копий: письмо на BACKUP_NOTIFY_EMAIL, если копии нет или она устарела.
Schedule::command('backup:monitor')->dailyAt('09:00')->timezone('Asia/Dushanbe');

// Сбойные задачи Telegram несут имена и телефоны клиентов: через неделю они удаляются (удаление по просьбе их не ищет).
Schedule::command('queue:prune-failed --hours=168')->dailyAt('04:00')->timezone('Asia/Dushanbe');

// activitylog:clean намеренно не запускается: история действий хранится всегда.
