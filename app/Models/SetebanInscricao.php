<?php

namespace App\Models;

use Database\Factories\SetebanInscricaoFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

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
     * Retorna todas as unidades (ativas e inativas) para preservar rótulos de inscrições antigas,
     * com fallback em `config('seteban.unidades')` quando a tabela ainda estiver vazia.
     *
     * @return array<string, string>
     */
    public static function unidadeOptions(): array
    {
        /** @var array<string, string> $fallback */
        $fallback = config('seteban.unidades', []);

        if (Schema::hasTable('seteban_unidades')) {
            $fromDb = SetebanUnidade::opcoesTodas();

            if ($fromDb !== []) {
                return $fromDb + $fallback;
            }
        }

        return $fallback;
    }

    /**
     * Retorna todos os cursos (ativos e inativos) para preservar rótulos de inscrições antigas,
     * com fallback em `config('seteban.cursos')` quando a tabela ainda estiver vazia.
     *
     * @return array<string, string>
     */
    public static function cursoOptions(): array
    {
        /** @var array<string, string> $fallback */
        $fallback = config('seteban.cursos', []);

        if (Schema::hasTable('seteban_cursos')) {
            $fromDb = SetebanCurso::opcoesTodos();

            if ($fromDb !== []) {
                return $fromDb + $fallback;
            }
        }

        return $fallback;
    }

    public static function unidadeLabel(string $slug): string
    {
        if ($slug === '') {
            return 'EAD';
        }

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

    public function whatsappUrl(): ?string
    {
        $raw = filled($this->whatsapp_digits) ? $this->whatsapp_digits : (string) $this->whatsapp;
        $digits = self::normalizeWhatsappSearchDigits($raw);

        if ($digits === '') {
            return null;
        }

        $curso = self::cursoLabel((string) $this->curso);
        $unidade = self::unidadeLabel((string) $this->unidade);
        $mensagem = "Olá, {$this->nome}! Aqui é da secretaria do SETEBAN-GO. Recebemos sua pré-inscrição para o curso {$curso} ({$unidade}) e estamos à disposição para auxiliar na sua matrícula.";

        return 'https://wa.me/55'.$digits.'?text='.rawurlencode($mensagem);
    }

    public function mailtoUrl(): ?string
    {
        $email = trim(preg_replace('/[\r\n\0]+/', '', (string) $this->email) ?? '');

        if ($email === '') {
            return null;
        }

        $curso = self::cursoLabel((string) $this->curso);
        $subject = "SETEBAN-GO — Pré-inscrição ({$curso})";

        return 'mailto:'.$email.'?subject='.rawurlencode($subject);
    }

    /**
     * @return HasMany<SetebanInscricaoAccessLog, $this>
     */
    public function accessLogs(): HasMany
    {
        return $this->hasMany(SetebanInscricaoAccessLog::class, 'inscricao_id');
    }

    public static function lgpdNotice(): string
    {
        return (string) config(
            'seteban.lgpd.notice',
            'LGPD: dados pessoais destinados exclusivamente ao contato de matrícula no SETEBAN-GO.'
        );
    }
}
