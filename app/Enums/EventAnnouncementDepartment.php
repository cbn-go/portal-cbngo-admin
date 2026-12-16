<?php

declare(strict_types=1);

namespace App\Enums;

use App\Models\User;

enum EventAnnouncementDepartment: string
{
    case CONVENCAO = 'convencao';
    case ORMIBAN = 'ormiban';
    case JUBAN = 'juban';
    case CONSELHO_FISCAL = 'conselho_fiscal';
    case SETEBAN = 'seteban';

    public function label(): string
    {
        return match ($this) {
            self::CONVENCAO => 'Convenção / Geral',
            self::ORMIBAN => 'ORMIBAN',
            self::JUBAN => 'JUBAN',
            self::CONSELHO_FISCAL => 'Conselho Fiscal',
            self::SETEBAN => 'SETEBAN',
        };
    }

    /**
     * Papéis diretamente contemplados por este departamento.
     *
     * @return list<UserRole>
     */
    public function targetRoles(): array
    {
        return match ($this) {
            self::CONVENCAO => UserRole::cases(),
            self::ORMIBAN => [
                UserRole::SUPER_ADMIN,
                UserRole::CONVENTION_EDITOR,
                UserRole::MINISTER,
            ],
            self::JUBAN => [
                UserRole::SUPER_ADMIN,
                UserRole::CONVENTION_EDITOR,
                UserRole::JUBAN_TREASURER,
                UserRole::JUBAN_PRESIDENT,
            ],
            self::CONSELHO_FISCAL => [
                UserRole::SUPER_ADMIN,
                UserRole::FISCAL_COUNCIL,
            ],
            self::SETEBAN => [
                UserRole::SUPER_ADMIN,
                UserRole::SETEBAN_SECRETARY,
                UserRole::SETEBAN_SITE_EDITOR,
            ],
        };
    }

    public function includesUser(User $user): bool
    {
        if (! $user->is_active) {
            return false;
        }

        if (in_array($user->role, $this->targetRoles(), true)) {
            return true;
        }

        if ($this === self::SETEBAN) {
            return $user->canViewSetebanInscricoes() || $user->canManageSetebanSite();
        }

        return false;
    }

    /**
     * Todos os departamentos dos quais o usuário faz parte.
     *
     * @return list<self>
     */
    public static function forUser(User $user): array
    {
        $departments = [];

        foreach (self::cases() as $department) {
            if ($department->includesUser($user)) {
                $departments[] = $department;
            }
        }

        return $departments;
    }
}
