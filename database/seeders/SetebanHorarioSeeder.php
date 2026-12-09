<?php

namespace Database\Seeders;

use App\Enums\SetebanHorarioTipo;
use App\Models\SetebanHorario;
use App\Models\SetebanUnidade;
use Illuminate\Database\Seeder;

/**
 * Reproduz de forma idempotente os horários atuais de aulas e atendimento
 * registrados em `cbn-go/site-seteban-go/content/dados/unidades.json`.
 */
class SetebanHorarioSeeder extends Seeder
{
    public function run(): void
    {
        if (SetebanUnidade::query()->count() === 0) {
            $this->call(SetebanUnidadeSeeder::class);
        }

        $horariosPorUnidade = [
            'sede' => [
                [
                    'tipo' => SetebanHorarioTipo::ATENDIMENTO,
                    'dias_semana' => ['seg', 'ter', 'qui'],
                    'hora_inicio' => '19:00',
                    'hora_fim' => '22:00',
                    'observacao' => null,
                    'ordem' => 1,
                ],
                [
                    'tipo' => SetebanHorarioTipo::AULA,
                    'dias_semana' => ['seg', 'ter', 'qui'],
                    'hora_inicio' => '19:30',
                    'hora_fim' => '20:50',
                    'observacao' => null,
                    'ordem' => 1,
                ],
                [
                    'tipo' => SetebanHorarioTipo::AULA,
                    'dias_semana' => ['seg', 'ter', 'qui'],
                    'hora_inicio' => '21:00',
                    'hora_fim' => '22:20',
                    'observacao' => null,
                    'ordem' => 2,
                ],
            ],
            'renovo' => [
                [
                    'tipo' => SetebanHorarioTipo::AULA,
                    'dias_semana' => ['sex'],
                    'hora_inicio' => '19:30',
                    'hora_fim' => '21:45',
                    'observacao' => null,
                    'ordem' => 1,
                ],
                [
                    'tipo' => SetebanHorarioTipo::AULA,
                    'dias_semana' => ['sab'],
                    'hora_inicio' => '14:00',
                    'hora_fim' => '20:00',
                    'observacao' => null,
                    'ordem' => 2,
                ],
            ],
            'filadelfia' => [
                [
                    'tipo' => SetebanHorarioTipo::AULA,
                    'dias_semana' => ['sex'],
                    'hora_inicio' => '19:30',
                    'hora_fim' => '21:45',
                    'observacao' => null,
                    'ordem' => 1,
                ],
                [
                    'tipo' => SetebanHorarioTipo::AULA,
                    'dias_semana' => ['sab'],
                    'hora_inicio' => '14:00',
                    'hora_fim' => '20:00',
                    'observacao' => null,
                    'ordem' => 2,
                ],
            ],
        ];

        foreach ($horariosPorUnidade as $slug => $registros) {
            /** @var SetebanUnidade|null $unidade */
            $unidade = SetebanUnidade::query()->where('slug', $slug)->first();

            if ($unidade === null) {
                continue;
            }

            // Agrupa por tipo para manter idempotência sem sobrescrever edições manuais.
            $porTipo = [];
            foreach ($registros as $registro) {
                $porTipo[$registro['tipo']->value][] = $registro;
            }

            foreach ($porTipo as $tipoValue => $itens) {
                if ($unidade->horarios()->where('tipo', $tipoValue)->exists()) {
                    continue;
                }

                foreach ($itens as $item) {
                    SetebanHorario::query()->create([
                        'unidade_id' => $unidade->id,
                        ...$item,
                    ]);
                }
            }
        }
    }
}
