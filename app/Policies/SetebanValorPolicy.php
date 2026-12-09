<?php

namespace App\Policies;

class SetebanValorPolicy extends SetebanSiteResourcePolicy
{
    protected function resourceKey(): string
    {
        return 'valores';
    }
}
