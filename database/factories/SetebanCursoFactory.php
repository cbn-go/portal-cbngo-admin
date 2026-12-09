<?php

namespace Database\Factories;

use App\Models\SetebanCurso;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SetebanCurso>
 */
class SetebanCursoFactory extends Factory
{
    protected $model = SetebanCurso::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'slug' => $this->faker->unique()->slug(3),
            'nome' => 'Curso '.$this->faker->words(3, true),
            'tipo' => 'Bacharelado Livre',
            'modalidade' => 'Presencial',
            'duracao' => null,
            'carga_horaria_total' => null,
            'objetivo' => $this->faker->sentence(12),
            'publico' => ['Líderes e obreiros da igreja local'],
            'requisitos_admissao' => null,
            'inclui_projeto_final' => true,
            'ordem' => 0,
            'ativo' => true,
            'exibir_valores_site' => false,
            'updated_by' => null,
        ];
    }
}
