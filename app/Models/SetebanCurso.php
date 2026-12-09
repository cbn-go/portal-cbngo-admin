<?php

namespace App\Models;

use App\Models\Concerns\TracksSetebanContent;
use Carbon\CarbonInterface;
use Database\Factories\SetebanCursoFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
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
 * @property bool $exibir_valores_site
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
        'exibir_valores_site',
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
            'exibir_valores_site' => 'boolean',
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
     * @return HasMany<SetebanValor, $this>
     */
    public function valores(): HasMany
    {
        return $this->hasMany(SetebanValor::class, 'curso_id')
            ->orderBy('ordem')
            ->orderBy('id');
    }

    /**
     * Retorna os valores vigentes para exibição no site público:
     * - vazio quando `exibir_valores_site` está desligado;
     * - apenas registros vigentes na data informada (ou hoje);
     * - um valor específico da unidade substitui o valor geral com a mesma descrição.
     *
     * @return Collection<int, SetebanValor>
     */
    public function valoresVigentesParaSite(?int $unidadeId = null, ?CarbonInterface $data = null): Collection
    {
        if (! $this->exibir_valores_site) {
            return new Collection;
        }

        $candidatos = $this->valores()
            ->vigentesEm($data)
            ->where(function (Builder $query) use ($unidadeId): void {
                $query->whereNull('seteban_valores.unidade_id');

                if ($unidadeId !== null) {
                    $query->orWhere('seteban_valores.unidade_id', $unidadeId);
                }
            })
            ->orderByDesc('vigencia_inicio')
            ->orderBy('ordem')
            ->orderBy('id')
            ->get();

        /** @var array<string, SetebanValor> $resolvidos */
        $resolvidos = [];

        foreach ($candidatos as $valor) {
            $chave = $valor->descricaoChave();
            $atual = $resolvidos[$chave] ?? null;

            if ($atual === null) {
                $resolvidos[$chave] = $valor;

                continue;
            }

            // Valor específico da unidade sempre prevalece sobre o geral (unidade_id === null).
            if ($unidadeId !== null && $valor->unidade_id === $unidadeId && $atual->unidade_id === null) {
                $resolvidos[$chave] = $valor;
            }
        }

        $lista = array_values($resolvidos);

        usort(
            $lista,
            fn (SetebanValor $a, SetebanValor $b): int => [$a->ordem, $a->id] <=> [$b->ordem, $b->id],
        );

        return new Collection($lista);
    }

    /**
     * Resumo legível dos valores vigentes para o site; retorna "Consulte a secretaria"
     * quando `exibir_valores_site` está desligado ou não há valores vigentes.
     */
    public function resumoValoresParaSite(?int $unidadeId = null, ?CarbonInterface $data = null): string
    {
        $valores = $this->valoresVigentesParaSite($unidadeId, $data);

        if ($valores->isEmpty()) {
            return SetebanValor::MENSAGEM_CONSULTE_SECRETARIA;
        }

        return $valores
            ->map(function (SetebanValor $valor): string {
                $parcelas = $valor->parcelas !== null && $valor->parcelas > 1
                    ? " ({$valor->parcelas}x)"
                    : '';

                return "{$valor->descricao}: {$valor->valorFormatado()}{$parcelas}";
            })
            ->implode('; ');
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
