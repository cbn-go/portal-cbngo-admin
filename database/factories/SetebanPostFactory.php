<?php

namespace Database\Factories;

use App\Enums\SetebanPostStatus;
use App\Models\SetebanCategoriaBlog;
use App\Models\SetebanPost;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SetebanPost>
 */
class SetebanPostFactory extends Factory
{
    protected $model = SetebanPost::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $titulo = $this->faker->sentence(5);

        return [
            'categoria_id' => SetebanCategoriaBlog::factory(),
            'titulo' => $titulo,
            'slug' => Str::slug($titulo).'-'.$this->faker->unique()->numberBetween(10, 9999),
            'resumo' => Str::limit($this->faker->sentence(12), 150, ''),
            'corpo' => '<p>'.$this->faker->paragraphs(2, true).'</p>',
            'capa_caminho' => null,
            'capa_original' => null,
            'capa_alt' => null,
            'capa_largura' => null,
            'capa_altura' => null,
            'autor_nome' => 'Secretaria SETEBAN-GO',
            'status' => SetebanPostStatus::RASCUNHO,
            'publicado_em' => null,
            'primeira_publicacao_em' => null,
            'seo_titulo' => Str::limit($titulo, 55, ''),
            'seo_descricao' => Str::limit($this->faker->sentence(12), 150, ''),
            'destaque_home' => false,
        ];
    }

    public function publicado(): static
    {
        return $this->state(fn (): array => [
            'status' => SetebanPostStatus::PUBLICADO,
            'publicado_em' => now()->subHour(),
            'primeira_publicacao_em' => now()->subHour(),
        ]);
    }

    public function agendado(): static
    {
        return $this->state(fn (): array => [
            'status' => SetebanPostStatus::AGENDADO,
            'publicado_em' => now()->addDay(),
            'primeira_publicacao_em' => null,
        ]);
    }
}
