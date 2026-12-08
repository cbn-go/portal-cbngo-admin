<?php

namespace Database\Factories;

use App\Models\SetebanInscricao;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SetebanInscricao>
 */
class SetebanInscricaoFactory extends Factory
{
    protected $model = SetebanInscricao::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $ddd = fake()->randomElement(['62', '64', '61']);
        $firstPart = '9'.fake()->numerify('####');
        $secondPart = fake()->numerify('####');
        $digits = $ddd.$firstPart.$secondPart;
        $formattedPhone = sprintf('(%s) %s-%s', $ddd, $firstPart, $secondPart);

        return [
            'nome' => fake('pt_BR')->name(),
            'email' => fake()->safeEmail(),
            'whatsapp' => $formattedPhone,
            'whatsapp_digits' => $digits,
            'cidade_uf' => fake()->randomElement([
                'Goiânia/GO',
                'Anápolis/GO',
                'Rio Verde/GO',
                'Aparecida de Goiânia/GO',
                'Senador Canedo/GO',
            ]),
            'igreja' => 'Igreja Batista Nacional '.fake()->randomElement(['Sede', 'Renovo', 'Filadélfia', 'Esperança']),
            'pastor' => 'Pr. '.fake('pt_BR')->name(),
            'curso' => 'bacharel-livre-em-teologia',
            'modalidade' => fake()->randomElement(['Presencial', 'Semipresencial']),
            'unidade' => fake()->randomElement(['sede', 'renovo', 'filadelfia', 'anapolis', 'rio-verde']),
            'observacoes' => fake()->optional(0.4)->sentence(10),
            'lgpd_consentimento_em' => now(),
            'origem' => SetebanInscricao::ORIGEM_SITE,
            'created_at' => now(),
        ];
    }

    public function unidade(string $slug): static
    {
        return $this->state(fn () => [
            'unidade' => $slug,
        ]);
    }

    public function semCamposOpcionais(): static
    {
        return $this->state(fn () => [
            'cidade_uf' => null,
            'igreja' => null,
            'pastor' => null,
            'modalidade' => null,
            'observacoes' => null,
        ]);
    }
}
