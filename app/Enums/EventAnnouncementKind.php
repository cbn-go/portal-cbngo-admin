<?php

declare(strict_types=1);

namespace App\Enums;

enum EventAnnouncementKind: string
{
    case EVENT = 'event';
    case ANNOUNCEMENT = 'announcement';

    public function label(): string
    {
        return match ($this) {
            self::EVENT => 'Evento',
            self::ANNOUNCEMENT => 'Comunicado',
        };
    }
}
