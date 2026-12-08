<?php

namespace App\Http\Middleware;

use App\Filament\Resources\SetebanInscricaoResource;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Garante que usuários sem acesso administrativo pleno (`hasAdminPanelAccess() === false`)
 * que entram no painel `/admin` exclusivamente pela capacidade SETEBAN (`seteban_secretary`
 * ou `minister` + `can_access_seteban_inscricoes`) acessem somente o módulo de inscrições
 * do SETEBAN-GO, sem expor recursos compartilhados (ex.: igrejas, projetos sociais ou estratégia).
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

        if (! $user->canViewSetebanInscricoes()) {
            abort(403);
        }

        $routeName = (string) ($request->route()?->getName() ?? '');

        if ($routeName === 'filament.admin.pages.dashboard') {
            return redirect()->to(SetebanInscricaoResource::getUrl('index', panel: 'admin'));
        }

        if (
            str_starts_with($routeName, 'filament.admin.resources.seteban.inscricoes.')
            || $routeName === 'filament.admin.auth.logout'
            || str_starts_with($routeName, 'livewire.')
        ) {
            return $next($request);
        }

        abort(403);
    }
}
