<?php

namespace App\Enums;

enum Role: string
{
    case Director = 'director';
    case Manager = 'manager';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Director => 'Руководитель',
            self::Manager => 'Менеджер',
            self::Admin => 'Администратор',
        };
    }
}
