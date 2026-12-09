<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Registro singleton (id = 1) incrementado a cada alteração em conteúdo do site SETEBAN-GO,
 * permitindo ao site público invalidar o cache consultando apenas uma linha.
 *
 * @property int $id
 * @property int $versao
 * @property string|null $ultimo_recurso
 * @property int|null $updated_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read User|null $updater
 */
class SetebanConteudoVersao extends Model
{
    protected $table = 'seteban_conteudo_versao';

    public $incrementing = false;

    protected $keyType = 'int';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'versao',
        'ultimo_recurso',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'versao' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function current(): self
    {
        $record = static::query()->find(1);

        if ($record !== null) {
            return $record;
        }

        DB::table('seteban_conteudo_versao')->insertOrIgnore([
            'id' => 1,
            'versao' => 1,
            'ultimo_recurso' => null,
            'updated_by' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        /** @var self $fresh */
        $fresh = static::query()->findOrFail(1);

        return $fresh;
    }

    public static function currentVersion(): int
    {
        return (int) self::current()->versao;
    }

    public static function bump(?string $recurso = null, ?int $userId = null): int
    {
        $now = now();

        DB::table('seteban_conteudo_versao')->insertOrIgnore([
            'id' => 1,
            'versao' => 1,
            'ultimo_recurso' => null,
            'updated_by' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('seteban_conteudo_versao')
            ->where('id', 1)
            ->update([
                'versao' => DB::raw('versao + 1'),
                'ultimo_recurso' => $recurso,
                'updated_by' => $userId,
                'updated_at' => $now,
            ]);

        return (int) DB::table('seteban_conteudo_versao')
            ->where('id', 1)
            ->value('versao');
    }
}
