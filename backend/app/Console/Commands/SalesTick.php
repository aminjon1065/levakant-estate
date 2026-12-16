<?php

namespace App\Console\Commands;

use App\Services\Sales\SalesSweeper;
use Illuminate\Console\Command;

class SalesTick extends Command
{
    protected $signature = 'sales:tick';

    protected $description = 'Снимает истёкшие брони и поднимает напоминания (бронь, контакты)';

    public function handle(SalesSweeper $sweeper): int
    {
        $r = $sweeper->run();
        $this->line("Снято: {$r['expired']}, решить: {$r['to_decide']}, кончаются: {$r['ending']}, контакты: {$r['contacts']}");

        return self::SUCCESS;
    }
}
