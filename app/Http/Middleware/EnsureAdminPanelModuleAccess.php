<?php

namespace App\Http\Middleware;

use App\Filament\Resources\SetebanInscricaoResource;
use App\Filament\Resources\SetebanMidiaResource;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Garante que usuários sem acesso administrativo pleno (`hasAdminPanelAccess() === false`)
 * que entram no painel `/admin` por capacidades SETEBAN (`seteban_secretary`, `seteban_site_editor`
 * ou capacidades adicionais equivalentes) acessem somente os módulos SETEBAN para os quais
 * possuem autorização explícita, sem expor recursos compartilhados da CBN-GO.
 */
class EnsureAdminPanelModuleAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user === null || $user->hasAdminPanelAccess()) {
            return $next($request);
        }

        $canInscricoes = $user->canViewSetebanInscricoes();
        $canSite = $user->canManageSetebanSite();

        if (! $canInscricoes && ! $canSite) {
            abort(403);
        }

        $routeName = (string) ($request->route()?->getName() ?? '');

        if ($routeName === 'filament.admin.pages.dashboard') {
            if ($canSite && ! $canInscricoes) {
                return redirect()->to(SetebanMidiaResource::getUrl('index', panel: 'admin'));
            }

            return redirect()->to(SetebanInscricaoResource::getUrl('index', panel: 'admin'));
        }

        if ($routeName === 'filament.admin.auth.logout' || str_starts_with($routeName, 'livewire.')) {
            return $next($request);
        }

        if ($canInscricoes && str_starts_with($routeName, 'filament.admin.resources.seteban.inscricoes.')) {
            return $next($request);
        }

        if (
            $canSite
            && (
                str_starts_with($routeName, 'filament.admin.resources.seteban.site.')
                || str_starts_with($routeName, 'filament.admin.pages.seteban.site.')
                || str_starts_with($routeName, 'filament.admin.pages.seteban-site-')
            )
        ) {
            return $next($request);
        }

        abort(403);
    }
}
