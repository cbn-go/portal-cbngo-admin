<?php

namespace Database\Factories;

use App\Enums\SetebanDisciplinaTipo;
use App\Models\SetebanCurso;
use App\Models\SetebanDisciplina;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SetebanDisciplina>
 */
class SetebanDisciplinaFactory extends Factory
{
    protected $model = SetebanDisciplina::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'curso_id' => SetebanCurso::factory(),
            'semestre' => 1,
            'ordem' => 0,
            'nome' => 'Disciplina '.$this->faker->words(2, true),
            'tipo' => SetebanDisciplinaTipo::DISCIPLINA,
            'carga_horaria' => 40,
            'ementa' => $this->faker->sentence(10),
            'updated_by' => null,
        ];
    }
}
