<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Registro de auditoria (LGPD) de cada abertura de ficha de pré-inscrição do SETEBAN-GO.
 *
 * @property int $id
 * @property int $inscricao_id
 * @property int $user_id
 * @property string|null $ip
 * @property string|null $user_agent
 * @property Carbon $accessed_at
 * @property-read SetebanInscricao $inscricao
 * @property-read User $user
 */
class SetebanInscricaoAccessLog extends Model
{
    public $timestamps = false;

    protected $table = 'seteban_inscricao_access_logs';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'inscricao_id',
        'user_id',
        'ip',
        'user_agent',
        'accessed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'accessed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<SetebanInscricao, $this>
     */
    public function inscricao(): BelongsTo
    {
        return $this->belongsTo(SetebanInscricao::class, 'inscricao_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public static function recordAccess(
        SetebanInscricao $inscricao,
        User $user,
        ?string $ip = null,
        ?string $userAgent = null,
    ): self {
        $sanitizedAgent = filled($userAgent)
            ? Str::limit(trim((string) $userAgent), 255, '')
            : null;

        return self::query()->create([
            'inscricao_id' => $inscricao->id,
            'user_id' => $user->id,
            'ip' => filled($ip) ? Str::limit(trim((string) $ip), 45, '') : null,
            'user_agent' => $sanitizedAgent,
            'accessed_at' => now(),
        ]);
    }
}
