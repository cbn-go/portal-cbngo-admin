<?php

namespace App\Models;

use App\Models\Concerns\TracksSetebanContent;
use Database\Factories\SetebanCursoFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Curso oferecido pelo SETEBAN-GO (exibido em /cursos, /cursos/{slug}, matrícula e JSON-LD Course).
 *
 * @property int $id
 * @property string $slug
 * @property string $nome
 * @property string|null $tipo
 * @property string $modalidade
 * @property string|null $duracao
 * @property int|null $carga_horaria_total
 * @property string|null $objetivo
 * @property list<string>|null $publico
 * @property string|null $requisitos_admissao
 * @property bool $inclui_projeto_final
 * @property int $ordem
 * @property bool $ativo
 * @property int|null $updated_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read User|null $updater
 */
class SetebanCurso extends Model
{
    /** @use HasFactory<SetebanCursoFactory> */
    use HasFactory;

    use TracksSetebanContent;

    protected $table = 'seteban_cursos';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'slug',
        'nome',
        'tipo',
        'modalidade',
        'duracao',
        'carga_horaria_total',
        'objetivo',
        'publico',
        'requisitos_admissao',
        'inclui_projeto_final',
        'ordem',
        'ativo',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'carga_horaria_total' => 'integer',
            'publico' => 'array',
            'inclui_projeto_final' => 'boolean',
            'ordem' => 'integer',
            'ativo' => 'boolean',
            'updated_by' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $curso): void {
            if (blank($curso->slug) && filled($curso->nome)) {
                $curso->slug = Str::slug($curso->nome);
            } else {
                $curso->slug = Str::slug((string) $curso->slug);
            }

            if ($curso->ordem === 0) {
                $maxOrdem = (int) (static::query()->max('ordem') ?? 0);
                $curso->ordem = $maxOrdem + 1;
            }
        });

        static::updating(function (self $curso): void {
            // Slug imutável após criado (usado em URLs do site e nas pré-inscrições).
            if ($curso->isDirty('slug')) {
                $curso->slug = (string) $curso->getOriginal('slug');
            }
        });
    }

    /**
     * @return HasMany<SetebanDisciplina, $this>
     */
    public function disciplinas(): HasMany
    {
        return $this->hasMany(SetebanDisciplina::class, 'curso_id')
            ->orderBy('ordem')
            ->orderBy('id');
    }

    /**
     * @return BelongsToMany<SetebanUnidade, $this>
     */
    public function unidades(): BelongsToMany
    {
        return $this->belongsToMany(SetebanUnidade::class, 'seteban_curso_unidade', 'curso_id', 'unidade_id');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeAtivos(Builder $query): Builder
    {
        return $query->where('seteban_cursos.ativo', true)
            ->orderBy('seteban_cursos.ordem')
            ->orderBy('seteban_cursos.id');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOrdenados(Builder $query): Builder
    {
        return $query->orderBy('seteban_cursos.ordem')
            ->orderBy('seteban_cursos.id');
    }

    /**
     * Opções [slug => nome] apenas dos cursos ativos (site e formulário de matrícula).
     *
     * @return array<string, string>
     */
    public static function opcoesAtivos(): array
    {
        /** @var array<string, string> $options */
        $options = static::query()
            ->ativos()
            ->pluck('nome', 'slug')
            ->all();

        return $options;
    }

    /**
     * Opções [slug => nome] de todos os cursos (ativos e inativos), preservando histórico de inscrições.
     *
     * @return array<string, string>
     */
    public static function opcoesTodos(): array
    {
        /** @var array<string, string> $options */
        $options = static::query()
            ->ordenados()
            ->pluck('nome', 'slug')
            ->all();

        return $options;
    }

    /**
     * Soma das cargas horárias cadastradas nas disciplinas (exibida como apoio à coordenação).
     */
    public function cargaHorariaCalculada(): int
    {
        return (int) $this->disciplinas()->sum('carga_horaria');
    }

    /**
     * Retorna o total manual quando definido pela coordenação; caso contrário, a soma das disciplinas se > 0.
     */
    public function cargaHorariaEfetiva(): ?int
    {
        if ($this->carga_horaria_total !== null) {
            return $this->carga_horaria_total;
        }

        $calculada = $this->cargaHorariaCalculada();

        return $calculada > 0 ? $calculada : null;
    }
}
