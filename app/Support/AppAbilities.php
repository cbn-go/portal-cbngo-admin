<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\AppModule;
use App\Models\Article;
use App\Models\Church;
use App\Models\Document;
use App\Models\JubanReport;
use App\Models\JubanTransaction;
use App\Models\Minister;
use App\Models\News;
use App\Models\Notice;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

final class AppAbilities
{
    /**
     * Catálogo completo de abilities reconhecidas pela API e shell do App CBN-GO.
     *
     * @var list<string>
     */
    public const ALL = [
        'juban:treasury.manage',
        'juban:treasury.view',
        'module:documentos',
        'module:eventos',
        'module:financeiro',
        'module:igrejas',
        'module:pastores',
        'module:site',
        'panel:admin',
        'panel:conselho-fiscal',
        'panel:juban',
        'panel:ormiban',
        'panel:portal',
        'seteban:inscricoes.view',
        'seteban:site.manage',
        'strategy:view',
    ];

    /**
     * Registra um Gate nomeado para cada ability do catálogo, usando a mesma regra de `forUser()`.
     */
    public static function registerGates(): void
    {
        foreach (self::ALL as $ability) {
            Gate::define($ability, static fn (User $user): bool => self::has($user, $ability));
        }
    }

    public static function has(User $user, string $ability): bool
    {
        return in_array($ability, self::forUser($user), true);
    }

    /**
     * Resolve a lista ordenada e única de abilities do usuário para o shell e API do App CBN-GO.
     * Os módulos de alto nível derivam diretamente das Laravel Policies via Gate.
     *
     * @return list<string>
     */
    public static function forUser(User $user): array
    {
        if (! $user->is_active) {
            return [];
        }

        $role = $user->role;
        $gate = Gate::forUser($user);
        $abilities = [];

        // Módulos de alto nível do shell (alinhados às Laravel Policies e a packages/app-core/src/modules.ts)
        if ($gate->allows('viewAny', JubanTransaction::class) || $gate->allows('viewAny', JubanReport::class)) {
            $abilities[] = AppModule::FINANCEIRO->ability();
        }

        if ($role->hasAdminPanelAccess()) {
            $abilities[] = AppModule::EVENTOS->ability();
        }

        if ($gate->allows('viewAny', Church::class)) {
            $abilities[] = AppModule::IGREJAS->ability();
        }

        if ($gate->allows('viewAny', Minister::class)) {
            $abilities[] = AppModule::PASTORES->ability();
        }

        if (
            $gate->allows('viewAny', Article::class)
            || $gate->allows('viewAny', News::class)
            || $gate->allows('viewAny', Notice::class)
            || $user->canManageSetebanSite()
        ) {
            $abilities[] = AppModule::SITE->ability();
        }

        if ($gate->allows('viewAny', Document::class)) {
            $abilities[] = AppModule::DOCUMENTOS->ability();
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
