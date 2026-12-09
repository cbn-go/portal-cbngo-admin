<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum SetebanDisciplinaTipo: string implements HasColor, HasLabel
{
    case DISCIPLINA = 'disciplina';
    case PROJETO_FINAL = 'projeto-final';

    public function getLabel(): string
    {
        return match ($this) {
            self::DISCIPLINA => 'Disciplina',
            self::PROJETO_FINAL => 'Projeto Final',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::DISCIPLINA => 'primary',
            self::PROJETO_FINAL => 'warning',
        };
    }
}
