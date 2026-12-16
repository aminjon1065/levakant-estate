<?php

namespace App\Enums;

enum LeadSource: string
{
    case Site = 'site';
    case WhatsApp = 'whatsapp';
    case Call = 'call';
    case Office = 'office';
    case Referral = 'referral';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Site => 'Сайт',
            self::WhatsApp => 'WhatsApp',
            self::Call => 'Звонок',
            self::Office => 'Офис',
            self::Referral => 'Рекомендация',
            self::Other => 'Другое',
        };
    }
}
