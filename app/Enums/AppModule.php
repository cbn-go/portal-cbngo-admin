<?php

declare(strict_types=1);

namespace App\Enums;

use App\Models\Article;
use App\Models\Church;
use App\Models\Document;
use App\Models\EventAnnouncement;
use App\Models\JubanReport;
use App\Models\JubanTransaction;
use App\Models\Minister;
use App\Models\News;
use App\Models\Notice;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

enum AppModule: string
{
    case FINANCEIRO = 'financeiro';
    case EVENTOS = 'eventos';
    case IGREJAS = 'igrejas';
    case PASTORES = 'pastores';
    case SITE = 'site';
    case DOCUMENTOS = 'documentos';

    public function label(): string
    {
        return match ($this) {
            self::FINANCEIRO => 'Financeiro',
            self::EVENTOS => 'Eventos',
            self::IGREJAS => 'Igrejas',
            self::PASTORES => 'Pastores',
            self::SITE => 'Site',
            self::DOCUMENTOS => 'Documentos',
        };
    }

    public function ability(): string
    {
        return 'module:'.$this->value;
    }

    /**
     * Lista ordenada de ações autorizadas neste módulo segundo as Laravel Policies reais.
     *
     * @return list<string>
     */
    public function allowedActionsFor(User $user): array
    {
        if (! $user->is_active) {
            return [];
        }

        $gate = Gate::forUser($user);
        $actions = [];

        match ($this) {
            self::FINANCEIRO => (function () use ($gate, &$actions): void {
                if ($gate->allows('viewAny', JubanTransaction::class)) {
                    $actions[] = 'transactions.view';
                }
                if ($gate->allows('create', JubanTransaction::class)) {
                    $actions[] = 'transactions.create';
                }
                if ($gate->allows('export', JubanTransaction::class)) {
                    $actions[] = 'transactions.export';
                }
                if ($gate->allows('viewAny', JubanReport::class)) {
                    $actions[] = 'reports.view';
                }
                if ($gate->allows('create', JubanReport::class)) {
                    $actions[] = 'reports.create';
                }
            })(),
            self::EVENTOS => (function () use ($gate, $user, &$actions): void {
                if ($user->role->hasAdminPanelAccess()) {
                    $actions[] = 'events.view';
                }
                if ($gate->allows('create', EventAnnouncement::class)) {
                    $actions[] = 'events.create';
                }
            })(),
            self::IGREJAS => (function () use ($gate, &$actions): void {
                if ($gate->allows('viewAny', Church::class)) {
                    $actions[] = 'churches.view';
                }
                if ($gate->allows('create', Church::class)) {
                    $actions[] = 'churches.create';
                }
            })(),
            self::PASTORES => (function () use ($gate, &$actions): void {
                if ($gate->allows('viewAny', Minister::class)) {
                    $actions[] = 'ministers.view';
                }
                if ($gate->allows('create', Minister::class)) {
                    $actions[] = 'ministers.create';
                }
            })(),
            self::SITE => (function () use ($gate, $user, &$actions): void {
                if ($gate->allows('viewAny', Article::class)) {
                    $actions[] = 'articles.view';
                }
                if ($gate->allows('create', Article::class)) {
                    $actions[] = 'articles.create';
                }
                if ($gate->allows('viewAny', News::class)) {
                    $actions[] = 'news.view';
                }
                if ($gate->allows('create', News::class)) {
                    $actions[] = 'news.create';
                }
                if ($gate->allows('viewAny', Notice::class)) {
                    $actions[] = 'notices.view';
                }
                if ($gate->allows('create', Notice::class)) {
                    $actions[] = 'notices.create';
                }
                if ($user->canManageSetebanSite()) {
                    $actions[] = 'seteban_site.manage';
                }
            })(),
            self::DOCUMENTOS => (function () use ($gate, &$actions): void {
                if ($gate->allows('viewAny', Document::class)) {
                    $actions[] = 'documents.view';
                }
                if ($gate->allows('create', Document::class)) {
                    $actions[] = 'documents.create';
                }
            })(),
        };

        $actions = array_values(array_unique($actions));
        sort($actions);

        return $actions;
    }

    /**
     * @return array{id: string, label: string, ability: string, allowed_actions: list<string>}
     */
    public function toApiArray(User $user): array
    {
        return [
            'id' => $this->value,
            'label' => $this->label(),
            'ability' => $this->ability(),
            'allowed_actions' => $this->allowedActionsFor($user),
        ];
    }
}
