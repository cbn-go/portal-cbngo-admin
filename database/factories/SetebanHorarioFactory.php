<?php

namespace Database\Factories;

use App\Enums\SetebanHorarioTipo;
use App\Models\SetebanHorario;
use App\Models\SetebanUnidade;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SetebanHorario>
 */
class SetebanHorarioFactory extends Factory
{
    protected $model = SetebanHorario::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'unidade_id' => SetebanUnidade::factory(),
            'tipo' => SetebanHorarioTipo::AULA,
            'dias_semana' => ['seg', 'ter', 'qui'],
            'hora_inicio' => '19:30',
            'hora_fim' => '20:50',
            'observacao' => null,
            'ordem' => 0,
            'updated_by' => null,
        ];
    }
}
