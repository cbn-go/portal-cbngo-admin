<?php

namespace App\Services\Seteban;

use App\Enums\SetebanHorarioTipo;
use App\Models\SetebanHorario;
use Illuminate\Validation\ValidationException;

/**
 * Valida regras de domínio dos horários de aula e atendimento do SETEBAN-GO:
 * - dias da semana válidos e não vazios;
 * - formato HH:MM válido e hora_fim > hora_inicio;
 * - sem sobreposição de intervalos para o mesmo dia e mesmo tipo dentro da unidade.
 */
class SetebanHorarioValidator
{
    /**
     * @param  array<int, string>  $diasSemana
     *
     * @throws ValidationException
     */
    public function validate(
        int $unidadeId,
        SetebanHorarioTipo|string $tipo,
        array $diasSemana,
        string $horaInicio,
        string $horaFim,
        ?int $ignoreId = null,
    ): void {
        $dias = SetebanHorario::normalizeDias($diasSemana);

        if ($dias === []) {
            throw ValidationException::withMessages([
                'dias_semana' => 'Selecione ao menos um dia da semana válido.',
            ]);
        }

        $inicio = SetebanHorario::normalizeHora($horaInicio);
        $fim = SetebanHorario::normalizeHora($horaFim);

        if (! $this->isValidTime($inicio)) {
            throw ValidationException::withMessages([
                'hora_inicio' => 'Informe um horário de início válido no formato HH:MM.',
            ]);
        }

        if (! $this->isValidTime($fim)) {
            throw ValidationException::withMessages([
                'hora_fim' => 'Informe um horário de término válido no formato HH:MM.',
            ]);
        }

        if ($fim <= $inicio) {
            throw ValidationException::withMessages([
                'hora_fim' => 'O horário de término deve ser posterior ao horário de início.',
            ]);
        }

        $conflict = $this->findOverlap($unidadeId, $tipo, $dias, $inicio, $fim, $ignoreId);

        if ($conflict !== null) {
            $sharedDays = array_values(array_intersect($dias, $conflict->dias_semana));
            $daysLabel = implode(', ', array_map(
                fn (string $dia): string => SetebanHorario::DIAS_SEMANA[$dia] ?? $dia,
                $sharedDays,
            ));

            throw ValidationException::withMessages([
                'hora_fim' => "Este horário sobrepõe outro cadastro ({$conflict->faixaFormatada()}) em {$daysLabel}.",
            ]);
        }
    }

    /**
     * @param  array<int, string>  $diasSemana
     */
    public function findOverlap(
        int $unidadeId,
        SetebanHorarioTipo|string $tipo,
        array $diasSemana,
        string $horaInicio,
        string $horaFim,
        ?int $ignoreId = null,
    ): ?SetebanHorario {
        $tipoValue = $tipo instanceof SetebanHorarioTipo ? $tipo->value : $tipo;
        $dias = SetebanHorario::normalizeDias($diasSemana);
        $inicio = SetebanHorario::normalizeHora($horaInicio);
        $fim = SetebanHorario::normalizeHora($horaFim);

        if ($dias === [] || ! $this->isValidTime($inicio) || ! $this->isValidTime($fim) || $fim <= $inicio) {
            return null;
        }

        $existing = SetebanHorario::query()
            ->where('unidade_id', $unidadeId)
            ->where('tipo', $tipoValue)
            ->when($ignoreId !== null, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->get();

        foreach ($existing as $horario) {
            $sharedDays = array_intersect($dias, $horario->dias_semana);

            if ($sharedDays === []) {
                continue;
            }

            if ($inicio < $horario->hora_fim && $fim > $horario->hora_inicio) {
                return $horario;
            }
        }

        return null;
    }

    public function isValidTime(string $value): bool
    {
        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1;
    }
}
