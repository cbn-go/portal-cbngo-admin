<?php

namespace App\Models;

use App\Enums\SetebanHorarioTipo;
use App\Models\Concerns\TracksSetebanContent;
use App\Services\Seteban\SetebanHorarioValidator;
use Database\Factories\SetebanHorarioFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Horário de aula ou atendimento da secretaria vinculado a uma unidade do SETEBAN-GO.
 *
 * @property int $id
 * @property int $unidade_id
 * @property SetebanHorarioTipo $tipo
 * @property list<string> $dias_semana
 * @property string $hora_inicio
 * @property string $hora_fim
 * @property string|null $observacao
 * @property int $ordem
 * @property int|null $updated_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read SetebanUnidade $unidade
 * @property-read User|null $updater
 */
class SetebanHorario extends Model
{
    /** @use HasFactory<SetebanHorarioFactory> */
    use HasFactory;

    use TracksSetebanContent;

    public const MENSAGEM_SEM_HORARIO = 'Horário a confirmar com a secretaria';

    /**
     * @var array<string, string>
     */
    public const DIAS_SEMANA = [
        'seg' => 'Segunda-feira',
        'ter' => 'Terça-feira',
        'qua' => 'Quarta-feira',
        'qui' => 'Quinta-feira',
        'sex' => 'Sexta-feira',
        'sab' => 'Sábado',
        'dom' => 'Domingo',
    ];

    /**
     * @var array<string, string>
     */
    public const DIAS_CURTOS = [
        'seg' => 'Seg',
        'ter' => 'Ter',
        'qua' => 'Qua',
        'qui' => 'Qui',
        'sex' => 'Sex',
        'sab' => 'Sáb',
        'dom' => 'Dom',
    ];

    protected $table = 'seteban_horarios';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'unidade_id',
        'tipo',
        'dias_semana',
        'hora_inicio',
        'hora_fim',
        'observacao',
        'ordem',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unidade_id' => 'integer',
            'tipo' => SetebanHorarioTipo::class,
            'dias_semana' => 'array',
            'ordem' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $horario): void {
            if ($horario->ordem === 0) {
                $tipoValue = $horario->tipo->value;
                $maxOrdem = (int) (static::query()
                    ->where('unidade_id', $horario->unidade_id)
                    ->where('tipo', $tipoValue)
                    ->max('ordem') ?? 0);

                $horario->ordem = $maxOrdem + 1;
            }
        });

        static::saving(function (self $horario): void {
            $horario->dias_semana = self::normalizeDias($horario->dias_semana);
            $horario->hora_inicio = self::normalizeHora((string) $horario->hora_inicio);
            $horario->hora_fim = self::normalizeHora((string) $horario->hora_fim);
            $horario->observacao = filled($horario->observacao) ? trim((string) $horario->observacao) : null;

            app(SetebanHorarioValidator::class)->validate(
                unidadeId: $horario->unidade_id,
                tipo: $horario->tipo,
                diasSemana: $horario->dias_semana,
                horaInicio: $horario->hora_inicio,
                horaFim: $horario->hora_fim,
                ignoreId: $horario->exists ? $horario->id : null,
            );
        });
    }

    /**
     * @return BelongsTo<SetebanUnidade, $this>
     */
    public function unidade(): BelongsTo
    {
        return $this->belongsTo(SetebanUnidade::class, 'unidade_id');
    }

    /**
     * Deduplica e ordena os dias da semana na sequência canônica (seg..dom).
     *
     * @param  array<int, mixed>  $dias
     * @return list<string>
     */
    public static function normalizeDias(array $dias): array
    {
        $validKeys = array_keys(self::DIAS_SEMANA);
        $clean = [];

        foreach ($dias as $dia) {
            if (is_string($dia)) {
                $slug = mb_strtolower(trim($dia));
                if (in_array($slug, $validKeys, true)) {
                    $clean[$slug] = true;
                }
            }
        }

        $ordered = [];
        foreach ($validKeys as $key) {
            if (isset($clean[$key])) {
                $ordered[] = $key;
            }
        }

        return $ordered;
    }

    public static function normalizeHora(string $hora): string
    {
        $trimmed = trim($hora);

        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d):[0-5]\d$/', $trimmed, $matches) === 1) {
            return "{$matches[1]}:{$matches[2]}";
        }

        return $trimmed;
    }

    public function diasFormatados(): string
    {
        $dias = self::normalizeDias($this->dias_semana);

        if ($dias === []) {
            return '—';
        }

        if (count($dias) === 1) {
            return self::DIAS_SEMANA[$dias[0]] ?? $dias[0];
        }

        $labels = array_map(
            fn (string $dia): string => self::DIAS_CURTOS[$dia] ?? $dia,
            $dias,
        );

        $last = array_pop($labels);

        return implode(', ', $labels).' e '.$last;
    }

    public function faixaFormatada(): string
    {
        return "{$this->hora_inicio}–{$this->hora_fim}";
    }

    public function descricaoCompleta(): string
    {
        $base = "{$this->diasFormatados()}, {$this->faixaFormatada()}";

        if (filled($this->observacao)) {
            return "{$base} ({$this->observacao})";
        }

        return $base;
    }
}
