<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Registro imutável de auditoria de alterações no conteúdo do site SETEBAN-GO.
 * Tabela estritamente interna (nunca exposta ao usuário MySQL `seteban_site_leitura`).
 *
 * @property int $id
 * @property string $recurso
 * @property int $registro_id
 * @property string $acao
 * @property int|null $user_id
 * @property array<string, mixed>|null $valores_anteriores
 * @property array<string, mixed>|null $valores_novos
 * @property string|null $ip
 * @property string|null $user_agent
 * @property Carbon $created_at
 * @property-read User|null $user
 */
class SetebanConteudoAuditLog extends Model
{
    protected $table = 'seteban_conteudo_audit_logs';

    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'recurso',
        'registro_id',
        'acao',
        'user_id',
        'valores_anteriores',
        'valores_novos',
        'ip',
        'user_agent',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'registro_id' => 'integer',
            'user_id' => 'integer',
            'valores_anteriores' => 'array',
            'valores_novos' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
