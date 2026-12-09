<?php

namespace App\Policies;

class SetebanUnidadePolicy extends SetebanSiteResourcePolicy
{
    protected function resourceKey(): string
    {
        return 'unidades';
    }
}
