<?php

namespace App\Providers\Filament;

use App\Filament\Ormiban\Widgets\AgeChartWidget;
use App\Filament\Ormiban\Widgets\MinisterSummaryWidget;
use App\Filament\Ormiban\Widgets\MinistryAgeChartWidget;
use App\Filament\Ormiban\Widgets\OrdinationsByYearChartWidget;
use App\Filament\Pages\Dashboard;
use App\Filament\Strategy\Widgets\AgeGroupChartWidget;
use App\Filament\Strategy\Widgets\MunicipalityMapWidget;
use App\Filament\Strategy\Widgets\StrategyKpisWidget;
use App\Http\Controllers\Strategy\MunicipalityMapGeoJsonController;
use App\Http\Middleware\EnsureAdminPanelModuleAccess;
use App\Models\User;
use App\Providers\Filament\Concerns\ConfiguresCbngoTheme;
use Filament\Http\Middleware\Authenticate;
use Filament\Navigation\MenuItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Route;

class AdminPanelProvider extends PanelProvider
{
    use ConfiguresCbngoTheme;

    public function panel(Panel $panel): Panel
    {
        $panel = $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->brandName('CBN Goiás - Administração Central')
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->navigationGroups([
                'Secretaria',
                'SETEBAN-GO',
                'SETEBAN — Site',
                'Estratégia',
                'Portal',
                'Sistema',
            ])
            ->databaseNotifications()
            // O layout do mockup (#34) é só claro; o modo escuro deixava a topbar escura com a sidebar branca.
            ->darkMode(false)
            ->sidebarWidth('16rem')
            ->font('Plus Jakarta Sans')
            ->renderHook(
                PanelsRenderHook::HEAD_START,
                fn (): View => view('filament.components.fonts-head')
            )
            ->renderHook(
                PanelsRenderHook::GLOBAL_SEARCH_AFTER,
                fn (): View => view('filament.components.view-site-link')
            )
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            // Widgets da Visão de Goiás: fora da descoberta para não irem ao Dashboard,
            // mas precisam estar no Livewire, senão toda atualização volta 419.
            // O Filament só lê os valores do array; as chaves do docblock não são usadas.
            // @phpstan-ignore argument.type
            ->livewireComponents([
                StrategyKpisWidget::class,
                MunicipalityMapWidget::class,
                AgeGroupChartWidget::class,
                MinisterSummaryWidget::class,
                AgeChartWidget::class,
                MinistryAgeChartWidget::class,
                OrdinationsByYearChartWidget::class,
            ])
            // Malha do IBGE para o mapa da Visão de Goiás, servida pelo próprio painel.
            ->authenticatedRoutes(function (): void {
                Route::get('estrategia/malha.geojson', MunicipalityMapGeoJsonController::class)
                    ->name('strategy.map-geojson');
            });

        return $this->applyCbngoConfiguration($panel)
            ->userMenuItems([
                'ormiban' => MenuItem::make()
                    ->label('Painel Ormiban')
                    ->url('/ormiban')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->visible(function (): bool {
                        /** @var User|null $user */
                        $user = auth()->user();

                        return $user !== null && $user->is_active && $user->role->isMinister();
                    }),
            ])
            ->authMiddleware([
                Authenticate::class,
                EnsureAdminPanelModuleAccess::class,
            ]);
    }
}
