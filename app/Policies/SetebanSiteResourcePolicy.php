<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Política base para todos os recursos do módulo "SETEBAN — Site"
 * com permissões granulares por recurso (view, create, update, delete).
 */
abstract class SetebanSiteResourcePolicy
{
    abstract protected function resourceKey(): string;

    public function before(User $user, string $ability): ?bool
    {
        if (! $user->is_active) {
            return false;
        }

        return null;
    }

    public function viewAny(User $user): bool
    {
        return $user->canSetebanSiteAction($this->resourceKey(), 'view');
    }

    public function view(User $user, Model $record): bool
    {
        return $user->canSetebanSiteAction($this->resourceKey(), 'view');
    }

    public function create(User $user): bool
    {
        return $user->canSetebanSiteAction($this->resourceKey(), 'create');
    }

    public function update(User $user, Model $record): bool
    {
        return $user->canSetebanSiteAction($this->resourceKey(), 'update');
    }

    public function delete(User $user, Model $record): bool
    {
        return $user->canSetebanSiteAction($this->resourceKey(), 'delete');
    }

    public function deleteAny(User $user): bool
    {
        return $user->canSetebanSiteAction($this->resourceKey(), 'delete');
    }
}
