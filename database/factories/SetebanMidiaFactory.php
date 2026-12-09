<?php

namespace Database\Factories;

use App\Models\SetebanMidia;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SetebanMidia>
 */
class SetebanMidiaFactory extends Factory
{
    protected $model = SetebanMidia::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $slug = $this->faker->unique()->slug(2);

        return [
            'titulo' => $this->faker->sentence(3),
            'pasta' => 'geral',
            'caminho' => "midias/{$slug}-1600.webp",
            'caminho_original' => "midias/{$slug}.jpg",
            'texto_alternativo' => $this->faker->sentence(6),
            'largura' => 1200,
            'altura' => 800,
            'mime_type' => 'image/webp',
            'tamanho_bytes' => 45_000,
            'updated_by' => null,
        ];
    }
}
