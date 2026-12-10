<?php

namespace App\Policies;

class SetebanCategoriaBlogPolicy extends SetebanSiteResourcePolicy
{
    protected function resourceKey(): string
    {
        return 'blog';
    }
}
