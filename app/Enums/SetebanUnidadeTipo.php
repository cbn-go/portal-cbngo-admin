<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum SetebanUnidadeTipo: string implements HasColor, HasLabel
{
    case SEDE = 'sede';
    case EXTENSAO = 'extensao';

    public function getLabel(): string
    {
        return match ($this) {
            self::SEDE => 'Sede',
            self::EXTENSAO => 'Extensão',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::SEDE => 'primary',
            self::EXTENSAO => 'info',
        };
    }
}
