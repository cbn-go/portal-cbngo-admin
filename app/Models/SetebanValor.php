<?php

namespace App\Models;

use App\Models\Concerns\TracksSetebanContent;
use Carbon\CarbonInterface;
use Database\Factories\SetebanValorFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Valor e condição de pagamento de um curso do SETEBAN-GO (geral ou específico por unidade).
 *
 * @property int $id
 * @property int $curso_id
 * @property int|null $unidade_id
 * @property string $descricao
 * @property int $valor_centavos
 * @property int|null $parcelas
 * @property string|null $observacao
 * @property Carbon $vigencia_inicio
 * @property Carbon|null $vigencia_fim
 * @property int $ordem
 * @property int|null $updated_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read SetebanCurso $curso
 * @property-read SetebanUnidade|null $unidade
 * @property-read User|null $updater
 */
class SetebanValor extends Model
{
    /** @use HasFactory<SetebanValorFactory> */
    use HasFactory;

    use TracksSetebanContent;

    public const MENSAGEM_CONSULTE_SECRETARIA = 'Consulte a secretaria';

    protected $table = 'seteban_valores';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'curso_id',
        'unidade_id',
        'descricao',
        'valor_centavos',
        'parcelas',
        'observacao',
        'vigencia_inicio',
        'vigencia_fim',
        'ordem',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'curso_id' => 'integer',
            'unidade_id' => 'integer',
            'valor_centavos' => 'integer',
            'parcelas' => 'integer',
            'vigencia_inicio' => 'date',
            'vigencia_fim' => 'date',
            'ordem' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $valor): void {
            if ($valor->ordem === 0) {
                $maxOrdem = (int) (static::query()
                    ->where('curso_id', $valor->curso_id)
                    ->max('ordem') ?? 0);

                $valor->ordem = $maxOrdem + 1;
            }
        });

        static::saving(function (self $valor): void {
            $valor->descricao = trim((string) $valor->descricao);
            $valor->observacao = filled($valor->observacao) ? trim((string) $valor->observacao) : null;

            if ($valor->valor_centavos < 0) {
                throw ValidationException::withMessages([
                    'valor_centavos' => 'O valor não pode ser negativo.',
                ]);
            }

            if ($valor->parcelas !== null && $valor->parcelas < 1) {
                throw ValidationException::withMessages([
                    'parcelas' => 'A quantidade de parcelas deve ser no mínimo 1.',
                ]);
            }

            if ($valor->vigencia_fim !== null && $valor->vigencia_fim->lt($valor->vigencia_inicio)) {
                throw ValidationException::withMessages([
                    'vigencia_fim' => 'A data final de vigência deve ser igual ou posterior à data inicial.',
                ]);
            }
        });
    }

    /**
     * @return BelongsTo<SetebanCurso, $this>
     */
    public function curso(): BelongsTo
    {
        return $this->belongsTo(SetebanCurso::class, 'curso_id');
    }

    /**
     * @return BelongsTo<SetebanUnidade, $this>
     */
    public function unidade(): BelongsTo
    {
        return $this->belongsTo(SetebanUnidade::class, 'unidade_id');
    }

    /**
     * Filtra apenas valores vigentes na data informada (ou hoje).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVigentesEm(Builder $query, ?CarbonInterface $data = null): Builder
    {
        $hoje = ($data ?? now())->toDateString();

        return $query
            ->whereDate('seteban_valores.vigencia_inicio', '<=', $hoje)
            ->where(function (Builder $subQuery) use ($hoje): void {
                $subQuery->whereNull('seteban_valores.vigencia_fim')
                    ->orWhereDate('seteban_valores.vigencia_fim', '>=', $hoje);
            });
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOrdenados(Builder $query): Builder
    {
        return $query->orderBy('seteban_valores.ordem')
            ->orderBy('seteban_valores.id');
    }

    /**
     * Converte entrada em reais (ex.: "185,50", "1.250,00", "185.50", "-50,00") para centavos inteiros.
     */
    public static function reaisParaCentavos(int|float|string|null $valor): ?int
    {
        if ($valor === null) {
            return null;
        }

        if (is_int($valor) || is_float($valor)) {
            return (int) round($valor * 100);
        }

        $clean = trim($valor);
        $clean = preg_replace('/^R\$\s*/i', '', $clean) ?? $clean;
        $clean = str_replace(' ', '', $clean);

        if ($clean === '') {
            return null;
        }

        $negative = false;
        if (str_starts_with($clean, '-')) {
            $negative = true;
            $clean = substr($clean, 1);
        }

        // Formato brasileiro (com vírgula decimal, ex.: 1.250,50 ou 185,50)
        if (str_contains($clean, ',')) {
            if (preg_match('/^\d{1,3}(?:\.\d{3})*,\d{1,2}$/', $clean) !== 1 && preg_match('/^\d+,\d{1,2}$/', $clean) !== 1) {
                return null;
            }

            $normalized = str_replace(['.', ','], ['', '.'], $clean);
        } else {
            if (preg_match('/^\d+(?:\.\d{1,2})?$/', $clean) !== 1) {
                return null;
            }

            $normalized = $clean;
        }

        $centavos = (int) round(((float) $normalized) * 100);

        return $negative ? -$centavos : $centavos;
    }

    public static function centavosParaReais(int $centavos): string
    {
        return number_format($centavos / 100, 2, ',', '.');
    }

    public function valorFormatado(): string
    {
        return 'R$ '.self::centavosParaReais($this->valor_centavos);
    }

    public function descricaoChave(): string
    {
        return mb_strtolower(trim($this->descricao));
    }

    public function statusVigencia(?CarbonInterface $data = null): string
    {
        $hoje = ($data ?? now())->toDateString();
        $inicio = $this->vigencia_inicio->toDateString();
        $fim = $this->vigencia_fim?->toDateString();

        if ($inicio > $hoje) {
            return 'futuro';
        }

        if ($fim !== null && $fim < $hoje) {
            return 'vencido';
        }

        return 'vigente';
    }
}
