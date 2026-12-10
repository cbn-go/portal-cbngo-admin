<?php

namespace Database\Factories;

use App\Models\SetebanCategoriaBlog;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SetebanCategoriaBlog>
 */
class SetebanCategoriaBlogFactory extends Factory
{
    protected $model = SetebanCategoriaBlog::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $nome = ucfirst($this->faker->unique()->words(2, true));

        return [
            'nome' => $nome,
            'slug' => Str::slug($nome).'-'.$this->faker->unique()->numberBetween(10, 9999),
            'ordem' => $this->faker->numberBetween(1, 50),
        ];
    }
}
