<?php

namespace App\Policies;

class SetebanMidiaPolicy extends SetebanSiteResourcePolicy
{
    protected function resourceKey(): string
    {
        return 'midias';
    }
}
