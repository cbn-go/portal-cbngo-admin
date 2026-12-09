<?php

namespace Database\Seeders;

use App\Enums\SetebanDisciplinaTipo;
use App\Models\SetebanCurso;
use App\Models\SetebanDisciplina;
use App\Models\SetebanUnidade;
use Illuminate\Database\Seeder;

/**
 * Reproduz de forma idempotente o curso e as 37 entradas da grade curricular
 * registradas em `cbn-go/site-seteban-go/content/dados/cursos.json`.
 */
class SetebanCursoSeeder extends Seeder
{
    public function run(): void
    {
        if (SetebanUnidade::query()->count() === 0) {
            $this->call(SetebanUnidadeSeeder::class);
        }

        $curso = SetebanCurso::query()->firstOrCreate(
            ['slug' => 'bacharel-livre-em-teologia'],
            [
                'nome' => 'Bacharel Livre em Teologia',
                'tipo' => 'Bacharelado Livre',
                'modalidade' => 'Presencial',
                'duracao' => null,
                'carga_horaria_total' => null,
                'objetivo' => 'Preparar líderes e obreiros fundamentados nas Escrituras e sólidos na doutrina para servir às igrejas batistas nacionais em Goiás, no Brasil e até aos confins da terra (Atos 1.8).',
                'publico' => [
                    'Vocacionados ao pastorado, missões ou capelania',
                    'Líderes e obreiros da igreja local (escola bíblica, louvor, diaconato, evangelismo)',
                    'Pastores e igrejas parceiras que indicam membros para capacitação',
                ],
                'requisitos_admissao' => null,
                'inclui_projeto_final' => true,
                'ordem' => 1,
                'ativo' => true,
            ],
        );

        $unidadeIds = SetebanUnidade::query()
            ->whereIn('slug', ['sede', 'renovo', 'filadelfia', 'anapolis', 'rio-verde'])
            ->pluck('id')
            ->all();

        if ($unidadeIds !== []) {
            $curso->unidades()->syncWithoutDetaching($unidadeIds);
        }

        if ($curso->disciplinas()->exists()) {
            return;
        }

        $grade = [
            [1, 'Língua Portuguesa Aplicada I', SetebanDisciplinaTipo::DISCIPLINA],
            [2, 'Aconselhamento Familiar', SetebanDisciplinaTipo::DISCIPLINA],
            [3, 'Exegese Bíblica', SetebanDisciplinaTipo::DISCIPLINA],
            [4, 'Liderança Cristã', SetebanDisciplinaTipo::DISCIPLINA],
            [5, 'Introdução ao Antigo Testamento', SetebanDisciplinaTipo::DISCIPLINA],
            [6, 'Ética Cristã', SetebanDisciplinaTipo::DISCIPLINA],
            [7, 'Língua Portuguesa Aplicada II', SetebanDisciplinaTipo::DISCIPLINA],
            [8, 'Plantação, Revitalização e Crescimento de Igrejas', SetebanDisciplinaTipo::DISCIPLINA],
            [9, 'Teologia Bíblica do Antigo Testamento', SetebanDisciplinaTipo::DISCIPLINA],
            [10, 'Capelania', SetebanDisciplinaTipo::DISCIPLINA],
            [11, 'Introdução ao Novo Testamento', SetebanDisciplinaTipo::DISCIPLINA],
            [12, 'Teologia Sistemática I e II – Teontologia e Bibliologia', SetebanDisciplinaTipo::DISCIPLINA],
            [13, 'Apologética', SetebanDisciplinaTipo::DISCIPLINA],
            [14, 'Didática', SetebanDisciplinaTipo::DISCIPLINA],
            [15, 'Evangelização e Discipulado', SetebanDisciplinaTipo::DISCIPLINA],
            [16, 'Formação Espiritual', SetebanDisciplinaTipo::DISCIPLINA],
            [17, 'História do Cristianismo I (Antiga e Medieval)', SetebanDisciplinaTipo::DISCIPLINA],
            [18, 'Teologia Sistemática III e IV – Antropologia Bíblica e Hamartiologia', SetebanDisciplinaTipo::DISCIPLINA],
            [19, 'Administração e Direito Eclesiástico', SetebanDisciplinaTipo::DISCIPLINA],
            [20, 'Evangelho e Cultura', SetebanDisciplinaTipo::DISCIPLINA],
            [21, 'Teologia Bíblica do Novo Testamento', SetebanDisciplinaTipo::DISCIPLINA],
            [22, 'Teologia Prática dos Batistas Nacionais', SetebanDisciplinaTipo::DISCIPLINA],
            [23, 'História do Cristianismo II (Moderna e Contemporânea)', SetebanDisciplinaTipo::DISCIPLINA],
            [24, 'Teologia Sistemática V e VI – Cristologia e Soteriologia', SetebanDisciplinaTipo::DISCIPLINA],
            [25, 'Filosofia e Fé Cristã', SetebanDisciplinaTipo::DISCIPLINA],
            [26, 'Teologia Bíblica de Missões', SetebanDisciplinaTipo::DISCIPLINA],
            [27, 'Homilética I', SetebanDisciplinaTipo::DISCIPLINA],
            [28, 'Hermenêutica I', SetebanDisciplinaTipo::DISCIPLINA],
            [29, 'História do Cristianismo III (Brasil, Batistas Nacionais e Avivamentos)', SetebanDisciplinaTipo::DISCIPLINA],
            [30, 'Teologia Sistemática VII e VIII – Pneumatologia e Eclesiologia', SetebanDisciplinaTipo::DISCIPLINA],
            [31, 'Seitas e Heresias', SetebanDisciplinaTipo::DISCIPLINA],
            [32, 'Missão Urbana', SetebanDisciplinaTipo::DISCIPLINA],
            [33, 'Homilética II', SetebanDisciplinaTipo::DISCIPLINA],
            [34, 'Hermenêutica II', SetebanDisciplinaTipo::DISCIPLINA],
            [35, 'Teologia, Vocação e Práticas Pastorais', SetebanDisciplinaTipo::DISCIPLINA],
            [36, 'Teologia Sistemática IX – Escatologia', SetebanDisciplinaTipo::DISCIPLINA],
            [37, 'Projeto Final', SetebanDisciplinaTipo::PROJETO_FINAL],
        ];

        foreach ($grade as [$ordem, $nome, $tipo]) {
            SetebanDisciplina::query()->create([
                'curso_id' => $curso->id,
                'semestre' => null,
                'ordem' => $ordem,
                'nome' => $nome,
                'tipo' => $tipo,
                'carga_horaria' => null,
                'ementa' => null,
            ]);
        }
    }
}
