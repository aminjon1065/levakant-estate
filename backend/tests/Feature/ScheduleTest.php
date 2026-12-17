<?php

use Illuminate\Console\Scheduling\Schedule;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;

it('schedules queue, backups and cleanup', function () {
    $events = collect(app(Schedule::class)->events())->map(fn ($e) => [$e->command, $e->expression]);
    expect($events->first(fn ($e) => str_contains($e[0], 'queue:work --stop-when-empty'))[1])->toBe('* * * * *')
        ->and($events->first(fn ($e) => str_contains($e[0], 'backup:run'))[1])->toBe('0 3 * * *')
        ->and($events->first(fn ($e) => str_contains($e[0], 'backup:clean'))[1])->toBe('30 3 * * *')
        ->and($events->first(fn ($e) => str_contains($e[0], 'backup:monitor'))[1])->toBe('0 9 * * *')
        ->and(config('backup.cleanup.default_strategy.keep_all_backups_for_days'))->toBe(30);
});

it('never schedules the activity log cleanup and keeps history effectively forever', function () {
    $commands = collect(app(Schedule::class)->events())->map(fn ($e) => $e->command)->implode("\n");
    expect($commands)->not->toContain('activitylog:clean')
        ->and(config('activitylog.delete_records_older_than_days'))->toBeGreaterThanOrEqual(36500);
});

it('runs the queue worker without overlapping and in the app timezone', function () {
    $queue = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command, 'queue:work'));
    expect($queue->withoutOverlapping)->toBeTrue()
        ->and($queue->expiresAt)->toBe(5)
        ->and($queue->command)->toContain('--max-time=50')
        ->and((string) $queue->timezone)->toBe('Asia/Dushanbe');
});

it('backs up only the database and public storage and keeps the local disk private', function () {
    expect(config('backup.backup.source.files.include'))->toBe([storage_path('app/public')])
        ->and(config('backup.backup.source.databases'))->toBe([config('database.default')])
        ->and(config('backup.backup.destination.disks'))->toBe(['local'])
        ->and(config('filesystems.disks.local.root'))->toBe(storage_path('app/private'));
});

it('sends no backup notifications without a notify email', function () {
    expect(collect(config('backup.notifications.notifications'))->flatten()->all())->toBe([]);
});

it('reads the backup disks list with spaces and an s3 disk with endpoint settings', function () {
    $previous = $_SERVER['BACKUP_DISKS'] ?? null;
    $_SERVER['BACKUP_DISKS'] = $_ENV['BACKUP_DISKS'] = ' local , s3 ';
    try {
        $config = require config_path('backup.php');
    } finally {
        $_SERVER['BACKUP_DISKS'] = $_ENV['BACKUP_DISKS'] = $previous;
    }
    expect($config['backup']['destination']['disks'])->toBe(['local', 's3'])
        ->and($config['monitor_backups'][0]['disks'])->toBe(['local', 's3'])
        ->and(config('filesystems.disks.s3'))->toHaveKeys(['endpoint', 'use_path_style_endpoint', 'bucket', 'key', 'secret'])
        ->and(class_exists(AwsS3V3Adapter::class))->toBeTrue();
});

it('runs the sales tick every five minutes', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command, 'sales:tick'));
    expect($event)->not->toBeNull()->and($event->expression)->toBe('*/5 * * * *')
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and((string) $event->timezone)->toBe('Asia/Dushanbe');
});

it('prunes failed jobs after a week every night', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command, 'queue:prune-failed --hours=168'));
    expect($event)->not->toBeNull()->and($event->expression)->toBe('0 4 * * *')
        ->and((string) $event->timezone)->toBe('Asia/Dushanbe');
});
