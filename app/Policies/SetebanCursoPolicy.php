<?php

namespace App\Policies;

class SetebanCursoPolicy extends SetebanSiteResourcePolicy
{
    protected function resourceKey(): string
    {
        return 'cursos';
    }
}
