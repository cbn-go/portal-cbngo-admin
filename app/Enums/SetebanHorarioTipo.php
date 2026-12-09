<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum SetebanHorarioTipo: string implements HasColor, HasLabel
{
    case AULA = 'aula';
    case ATENDIMENTO = 'atendimento';

    public function getLabel(): string
    {
        return match ($this) {
            self::AULA => 'Aula',
            self::ATENDIMENTO => 'Atendimento',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::AULA => 'primary',
            self::ATENDIMENTO => 'success',
        };
    }
}
