<?php

namespace App\Models\Concerns;

use App\Models\SetebanConteudoAuditLog;
use App\Models\SetebanConteudoVersao;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Convenção padrão para tabelas `seteban_*` de conteúdo do site:
 * - preenche `updated_by` automaticamente em criação e edição;
 * - registra auditoria imutável (`seteban_conteudo_audit_logs`) com diff antes/depois;
 * - incrementa atomicamente `seteban_conteudo_versao` para invalidação de cache no site.
 *
 * @mixin Model
 */
trait TracksSetebanContent
{
    public static function bootTracksSetebanContent(): void
    {
        static::creating(function (self $model): void {
            if (Auth::check() && blank($model->getAttribute('updated_by'))) {
                $model->setAttribute('updated_by', (int) Auth::id());
            }
        });

        static::updating(function (self $model): void {
            if (Auth::check()) {
                $model->setAttribute('updated_by', (int) Auth::id());
            }
        });

        static::created(function (self $model): void {
            $userId = self::resolveAuditUserId($model);

            self::recordSetebanAudit(
                model: $model,
                action: 'created',
                before: null,
                after: $model->filterAuditableAttributes($model->getAttributes()),
                userId: $userId,
            );

            SetebanConteudoVersao::bump($model->getTable(), $userId);
        });

        static::updated(function (self $model): void {
            $changes = $model->filterAuditableAttributes($model->getChanges());

            if ($changes === []) {
                return;
            }

            $original = $model->getOriginal();
            $before = [];

            foreach (array_keys($changes) as $key) {
                $before[$key] = $original[$key] ?? null;
            }

            $userId = self::resolveAuditUserId($model);

            self::recordSetebanAudit(
                model: $model,
                action: 'updated',
                before: $before,
                after: $changes,
                userId: $userId,
            );

            SetebanConteudoVersao::bump($model->getTable(), $userId);
        });

        static::deleted(function (self $model): void {
            $userId = self::resolveAuditUserId($model);

            self::recordSetebanAudit(
                model: $model,
                action: 'deleted',
                before: $model->filterAuditableAttributes($model->getOriginal()),
                after: null,
                userId: $userId,
            );

            SetebanConteudoVersao::bump($model->getTable(), $userId);
        });
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    protected function filterAuditableAttributes(array $attributes): array
    {
        $ignored = ['created_at', 'updated_at'];

        return array_diff_key($attributes, array_flip($ignored));
    }

    private static function resolveAuditUserId(self $model): ?int
    {
        if (Auth::check()) {
            return (int) Auth::id();
        }

        $updatedBy = $model->getAttribute('updated_by');

        return is_numeric($updatedBy) ? (int) $updatedBy : null;
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    private static function recordSetebanAudit(
        self $model,
        string $action,
        ?array $before,
        ?array $after,
        ?int $userId,
    ): void {
        $ip = null;
        $userAgent = null;

        if (app()->bound('request')) {
            $request = request();
            $ip = $request->ip();
            $rawAgent = $request->userAgent();
            $userAgent = is_string($rawAgent) && $rawAgent !== ''
                ? Str::limit($rawAgent, 255, '')
                : null;
        }

        SetebanConteudoAuditLog::query()->create([
            'recurso' => $model->getTable(),
            'registro_id' => (int) $model->getKey(),
            'acao' => $action,
            'user_id' => $userId,
            'valores_anteriores' => $before,
            'valores_novos' => $after,
            'ip' => $ip,
            'user_agent' => $userAgent,
            'created_at' => now(),
        ]);
    }
}
