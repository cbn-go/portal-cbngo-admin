<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;

final class AppAbilities
{
    /**
     * Resolve a lista ordenada e única de abilities do usuário para o shell e API do App CBN-GO.
     *
     * @return list<string>
     */
    public static function forUser(User $user): array
    {
        if (! $user->is_active) {
            return [];
        }

        $role = $user->role;
        $abilities = [];

        // Módulos de alto nível do shell (alinhados a packages/app-core/src/modules.ts)
        if ($role->canViewJubanTreasury() || $role->isFiscalCouncil()) {
            $abilities[] = 'module:financeiro';
        }

        if ($role->hasAdminPanelAccess()) {
            $abilities[] = 'module:eventos';
            $abilities[] = 'module:pastores';
        }

        if ($role->hasAdminPanelAccess() || $role->isMinister()) {
            $abilities[] = 'module:igrejas';
        }

        if (
            $role->hasAdminPanelAccess()
            || $role->isAuthor()
            || ($role->isChurchRepresentative() && $user->church_id !== null)
            || $user->canManageSetebanSite()
        ) {
            $abilities[] = 'module:site';
        }

        if ($role->isSuperAdmin()) {
            $abilities[] = 'module:documentos';
        }

        // Painéis do portal
        if ($user->hasAdminPanelAccess()) {
            $abilities[] = 'panel:admin';
        }

        if ($role->hasPortalPanelAccess()) {
            $abilities[] = 'panel:portal';
        }

        if ($role->hasOrmibanPanelAccess()) {
            $abilities[] = 'panel:ormiban';
        }

        if ($role->hasJubanPanelAccess()) {
            $abilities[] = 'panel:juban';
        }

        if ($role->hasFiscalCouncilPanelAccess()) {
            $abilities[] = 'panel:conselho-fiscal';
        }

        // Capacidades de domínio
        if ($role->canViewJubanTreasury()) {
            $abilities[] = 'juban:treasury.view';
        }

        if ($role->canManageJubanTreasury()) {
            $abilities[] = 'juban:treasury.manage';
        }

        if ($role->canAccessStrategy()) {
            $abilities[] = 'strategy:view';
        }

        if ($user->canViewSetebanInscricoes()) {
            $abilities[] = 'seteban:inscricoes.view';
        }

        if ($user->canManageSetebanSite()) {
            $abilities[] = 'seteban:site.manage';
        }

        $abilities = array_values(array_unique($abilities));
        sort($abilities);

        return $abilities;
    }
}
