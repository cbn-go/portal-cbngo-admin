<?php

namespace Database\Factories;

use App\Models\SetebanCurso;
use App\Models\SetebanValor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SetebanValor>
 */
class SetebanValorFactory extends Factory
{
    protected $model = SetebanValor::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'curso_id' => SetebanCurso::factory(),
            'unidade_id' => null,
            'descricao' => 'Mensalidade',
            'valor_centavos' => 15000,
            'parcelas' => 12,
            'observacao' => null,
            'vigencia_inicio' => now()->subMonth()->toDateString(),
            'vigencia_fim' => null,
            'ordem' => 0,
            'updated_by' => null,
        ];
    }
}
