<?php

namespace Database\Factories;

use App\Enums\SetebanUnidadeTipo;
use App\Models\SetebanUnidade;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SetebanUnidade>
 */
class SetebanUnidadeFactory extends Factory
{
    protected $model = SetebanUnidade::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'slug' => $this->faker->unique()->slug(2),
            'nome' => 'Extensão '.$this->faker->city(),
            'tipo' => SetebanUnidadeTipo::EXTENSAO,
            'vinculada_a' => null,
            'igreja' => 'Igreja Batista Nacional '.$this->faker->word(),
            'logradouro' => $this->faker->streetAddress(),
            'bairro' => 'Setor Central',
            'cidade' => $this->faker->city(),
            'uf' => 'GO',
            'cep' => '74045-010',
            'direcao' => 'Pr. '.$this->faker->name(),
            'telefone' => '(62) 3284-2899',
            'whatsapp' => '(62) 98163-1570',
            'email' => $this->faker->unique()->safeEmail(),
            'foto_caminho' => null,
            'foto_original' => null,
            'foto_alt' => null,
            'foto_largura' => null,
            'foto_altura' => null,
            'ordem' => 0,
            'ativa' => true,
            'updated_by' => null,
        ];
    }
}
