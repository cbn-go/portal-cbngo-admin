<?php

namespace App\Policies;

use App\Models\SetebanInscricao;
use App\Models\User;

/**
 * Política de acesso das pré-inscrições do SETEBAN-GO.
 * Na v1, o módulo é estritamente somente leitura no painel para todos os perfis.
 */
class SetebanInscricaoPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        if (! $user->is_active) {
            return false;
        }

        return null;
    }

    public function viewAny(User $user): bool
    {
        return $user->role->canViewSetebanInscricoes();
    }

    public function view(User $user, SetebanInscricao $inscricao): bool
    {
        return $user->role->canViewSetebanInscricoes();
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, SetebanInscricao $inscricao): bool
    {
        return false;
    }

    public function delete(User $user, SetebanInscricao $inscricao): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
