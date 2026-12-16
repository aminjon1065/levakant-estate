<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Services\Units\UnitImporter;
use Illuminate\Console\Command;
use InvalidArgumentException;
use JsonException;

class ImportUnits extends Command
{
    protected $signature = 'units:import {path=database/data/units.json} {--project=}';

    protected $description = 'Импорт квартир из файла данных сайта';

    public function handle(UnitImporter $importer): int
    {
        $path = (string) $this->argument('path');
        if (! str_starts_with($path, '/')) {
            $path = base_path($path);
        }

        if (! is_file($path)) {
            $this->error("Файл не найден: {$path}");

            return self::FAILURE;
        }

        try {
            $rows = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            $this->error('Некорректный JSON: '.$e->getMessage());

            return self::FAILURE;
        }

        $slug = $this->option('project') ?: config('crm.project');
        $project = Project::where('slug', $slug)->first();
        if (! $project) {
            $this->error("Проект не найден: {$slug}");

            return self::FAILURE;
        }

        try {
            $report = $importer->import($project, $rows);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->line("Создано: {$report->created}");
        $this->line("Обновлено: {$report->updated}");
        $this->line("Без изменений: {$report->unchanged}");
        foreach ($report->layoutChanges as $code => [$from, $to]) {
            $this->warn("{$code}: планировка {$from} → {$to}");
        }
        if ($report->layoutChanges) {
            $this->line('Сменили планировку: '.count($report->layoutChanges));
        }
        if ($report->missing) {
            $this->line('Нет в файле (не удалены): '.implode(', ', $report->missing));
        }

        return self::SUCCESS;
    }
}
