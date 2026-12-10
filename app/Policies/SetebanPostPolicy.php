<?php

namespace App\Policies;

class SetebanPostPolicy extends SetebanSiteResourcePolicy
{
    protected function resourceKey(): string
    {
        return 'blog';
    }
}
