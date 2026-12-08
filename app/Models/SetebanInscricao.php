<?php

namespace App\Models;

use Database\Factories\SetebanInscricaoFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Pré-inscrição gravada pelo site do SETEBAN-GO (somente leitura no painel na v1).
 *
 * @property int $id
 * @property string $nome
 * @property string $email
 * @property string $whatsapp
 * @property string $whatsapp_digits
 * @property string|null $cidade_uf
 * @property string|null $igreja
 * @property string|null $pastor
 * @property string $curso
 * @property string|null $modalidade
 * @property string $unidade
 * @property string|null $observacoes
 * @property Carbon $lgpd_consentimento_em
 * @property string $origem
 * @property Carbon $created_at
 */
class SetebanInscricao extends Model
{
    /** @use HasFactory<SetebanInscricaoFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    public const ORIGEM_SITE = 'site-seteban';

    protected $table = 'seteban_inscricoes';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'nome',
        'email',
        'whatsapp',
        'whatsapp_digits',
        'cidade_uf',
        'igreja',
        'pastor',
        'curso',
        'modalidade',
        'unidade',
        'observacoes',
        'lgpd_consentimento_em',
        'origem',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'lgpd_consentimento_em' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function unidadeOptions(): array
    {
        /** @var array<string, string> $unidades */
        $unidades = config('seteban.unidades', []);

        return $unidades;
    }

    /**
     * @return array<string, string>
     */
    public static function cursoOptions(): array
    {
        /** @var array<string, string> $cursos */
        $cursos = config('seteban.cursos', []);

        return $cursos;
    }

    public static function unidadeLabel(string $slug): string
    {
        return self::unidadeOptions()[$slug] ?? $slug;
    }

    public static function cursoLabel(string $slug): string
    {
        return self::cursoOptions()[$slug] ?? $slug;
    }

    public static function normalizeWhatsappSearchDigits(string $search): string
    {
        $digits = preg_replace('/\D+/', '', $search) ?? '';

        if ((strlen($digits) === 12 || strlen($digits) === 13) && str_starts_with($digits, '55')) {
            $digits = substr($digits, 2);
        }

        return $digits;
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeUltimosDias(Builder $query, int $dias = 7): Builder
    {
        return $query->where('seteban_inscricoes.created_at', '>=', now()->subDays($dias));
    }
}
