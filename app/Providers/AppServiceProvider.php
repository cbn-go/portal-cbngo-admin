<?php

namespace App\Providers;

use App\Events\EventAnnouncementPublished;
use App\Listeners\EnqueueEventAnnouncementPush;
use App\Models\Article;
use App\Models\Banner;
use App\Models\BoardMember;
use App\Models\Church;
use App\Models\Document;
use App\Models\EventAnnouncement;
use App\Models\JubanCategory;
use App\Models\JubanReport;
use App\Models\JubanTransaction;
use App\Models\Minister;
use App\Models\Municipality;
use App\Models\News;
use App\Models\Notice;
use App\Models\SetebanCategoriaBlog;
use App\Models\SetebanCurso;
use App\Models\SetebanDisciplina;
use App\Models\SetebanHorario;
use App\Models\SetebanInscricao;
use App\Models\SetebanMidia;
use App\Models\SetebanPost;
use App\Models\SetebanUnidade;
use App\Models\SetebanValor;
use App\Models\SocialProject;
use App\Models\User;
use App\Policies\ArticlePolicy;
use App\Policies\BannerPolicy;
use App\Policies\BoardMemberPolicy;
use App\Policies\ChurchPolicy;
use App\Policies\DocumentPolicy;
use App\Policies\EventAnnouncementPolicy;
use App\Policies\JubanCategoryPolicy;
use App\Policies\JubanReportPolicy;
use App\Policies\JubanTransactionPolicy;
use App\Policies\MinisterPolicy;
use App\Policies\MunicipalityPolicy;
use App\Policies\NewsPolicy;
use App\Policies\NoticePolicy;
use App\Policies\SetebanCategoriaBlogPolicy;
use App\Policies\SetebanCursoPolicy;
use App\Policies\SetebanDisciplinaPolicy;
use App\Policies\SetebanHorarioPolicy;
use App\Policies\SetebanInscricaoPolicy;
use App\Policies\SetebanMidiaPolicy;
use App\Policies\SetebanPostPolicy;
use App\Policies\SetebanUnidadePolicy;
use App\Policies\SetebanValorPolicy;
use App\Policies\SocialProjectPolicy;
use App\Policies\UserPolicy;
use App\Services\Ormiban\MinisterDemographics;
use App\Services\Push\FcmPushSender;
use App\Services\Push\LogPushSender;
use App\Services\Push\PushSender;
use App\Services\Strategy\StateIndicatorService;
use App\Support\AppAbilities;
use App\Support\SetebanSitePermissions;
use App\Support\UserIdentifierResolver;
use Filament\Support\Assets\AlpineComponent;
use Filament\Support\Assets\Css;
use Filament\Support\Assets\Js;
use Filament\Support\Facades\FilamentAsset;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $publicHtml = base_path('public_html');

        if (is_dir($publicHtml)) {
            $this->app->usePublicPath($publicHtml);
        }

        // Indicadores lidos uma vez por requisição nas telas do Painel de Estratégia.
        $this->app->scoped(StateIndicatorService::class);
        $this->app->scoped(MinisterDemographics::class);

        $this->app->bind(PushSender::class, function (): PushSender {
            return match ((string) config('push.driver', 'log')) {
                'fcm' => new FcmPushSender,
                default => new LogPushSender,
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen(EventAnnouncementPublished::class, EnqueueEventAnnouncementPush::class);

        Gate::policy(Article::class, ArticlePolicy::class);
        Gate::policy(Banner::class, BannerPolicy::class);
        Gate::policy(BoardMember::class, BoardMemberPolicy::class);
        Gate::policy(Church::class, ChurchPolicy::class);
        Gate::policy(Document::class, DocumentPolicy::class);
        Gate::policy(EventAnnouncement::class, EventAnnouncementPolicy::class);
        Gate::policy(JubanCategory::class, JubanCategoryPolicy::class);
        Gate::policy(JubanReport::class, JubanReportPolicy::class);
        Gate::policy(JubanTransaction::class, JubanTransactionPolicy::class);
        Gate::policy(Minister::class, MinisterPolicy::class);
        Gate::policy(Municipality::class, MunicipalityPolicy::class);
        Gate::policy(News::class, NewsPolicy::class);
        Gate::policy(Notice::class, NoticePolicy::class);
        Gate::policy(SetebanCategoriaBlog::class, SetebanCategoriaBlogPolicy::class);
        Gate::policy(SetebanCurso::class, SetebanCursoPolicy::class);
        Gate::policy(SetebanDisciplina::class, SetebanDisciplinaPolicy::class);
        Gate::policy(SetebanHorario::class, SetebanHorarioPolicy::class);
        Gate::policy(SetebanInscricao::class, SetebanInscricaoPolicy::class);
        Gate::policy(SetebanMidia::class, SetebanMidiaPolicy::class);
        Gate::policy(SetebanPost::class, SetebanPostPolicy::class);
        Gate::policy(SetebanUnidade::class, SetebanUnidadePolicy::class);
        Gate::policy(SetebanValor::class, SetebanValorPolicy::class);
        Gate::policy(SocialProject::class, SocialProjectPolicy::class);
        Gate::policy(User::class, UserPolicy::class);

        Gate::define('seteban_inscricoes.view', fn (User $user): bool => $user->canViewSetebanInscricoes());

        foreach (SetebanSitePermissions::RESOURCES as $resource) {
            foreach (SetebanSitePermissions::ACTIONS as $action) {
                Gate::define(
                    SetebanSitePermissions::gateName($resource, $action),
                    fn (User $user): bool => $user->canSetebanSiteAction($resource, $action)
                );
            }
        }

        AppAbilities::registerGates();

        // Mapa do Painel de Estratégia: Leaflet versionado no repositório e
        // carregado só na Visão de Goiás. Publicado em public/ com `filament:assets`.
        FilamentAsset::register([
            Css::make('leaflet', resource_path('vendor/leaflet/leaflet.css'))->loadedOnRequest(),
            Js::make('leaflet', resource_path('vendor/leaflet/leaflet.js'))->loadedOnRequest(),
            AlpineComponent::make('strategy-map', resource_path('js/filament/strategy-map.js')),
            AlpineComponent::make('passkey-register', resource_path('js/filament/passkey-register.js')),
            AlpineComponent::make('passkey-sign', resource_path('js/filament/passkey-sign.js')),
        ]);

        $this->configureApiRateLimiting();
    }

    private function configureApiRateLimiting(): void
    {
        RateLimiter::for('api-login', function (Request $request): array {
            $rawIdentifier = (string) ($request->input('identifier') ?? $request->input('email') ?? '');
            $identifierKey = UserIdentifierResolver::normalizeForRateLimit($rawIdentifier);
            $ip = (string) $request->ip();

            $tooManyAttempts = static fn (Request $req, array $headers): JsonResponse => response()->json([
                'message' => 'Muitas tentativas de login. Tente novamente em instantes.',
            ], 429, $headers);

            return [
                Limit::perMinute(5)->by($identifierKey.'|'.$ip)->response($tooManyAttempts),
                Limit::perMinute(20)->by('ip:'.$ip)->response($tooManyAttempts),
            ];
        });

        RateLimiter::for('api-passkey-login', function (Request $request): Limit {
            $tooManyAttempts = static fn (Request $req, array $headers): JsonResponse => response()->json([
                'message' => 'Muitas tentativas de login. Tente novamente em instantes.',
            ], 429, $headers);

            return Limit::perMinute(20)
                ->by('passkey-ip:'.$request->ip())
                ->response($tooManyAttempts);
        });

        RateLimiter::for('api', function (Request $request): Limit {
            $userId = $request->user()?->getAuthIdentifier();
            $key = $userId !== null ? 'user:'.$userId : 'ip:'.$request->ip();

            return Limit::perMinute(60)->by($key);
        });
    }
}
