<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum SetebanPostStatus: string implements HasColor, HasLabel
{
    case RASCUNHO = 'rascunho';
    case AGENDADO = 'agendado';
    case PUBLICADO = 'publicado';

    public function getLabel(): string
    {
        return match ($this) {
            self::RASCUNHO => 'Rascunho',
            self::AGENDADO => 'Agendado',
            self::PUBLICADO => 'Publicado',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::RASCUNHO => 'gray',
            self::AGENDADO => 'warning',
            self::PUBLICADO => 'success',
        };
    }
}
