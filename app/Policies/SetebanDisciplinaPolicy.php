<?php

namespace App\Policies;

class SetebanDisciplinaPolicy extends SetebanSiteResourcePolicy
{
    protected function resourceKey(): string
    {
        return 'disciplinas';
    }
}
