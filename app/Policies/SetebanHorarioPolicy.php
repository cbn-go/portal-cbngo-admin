<?php

namespace App\Policies;

class SetebanHorarioPolicy extends SetebanSiteResourcePolicy
{
    protected function resourceKey(): string
    {
        return 'horarios';
    }
}
