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
                'duracao' => '6 semestres',
                'carga_horaria_total' => 1152,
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
            ->where('slug', 'sede')
            ->pluck('id')
            ->all();

        if ($unidadeIds !== []) {
            $curso->unidades()->sync($unidadeIds);
        }

        $this->seedTeologiaBasica();

        if ($curso->disciplinas()->exists()) {
            return;
        }

        // Matriz curricular versão 2027.1: [ordem, nome, semestre, tipo].
        // Cada disciplina tem 32 h/a; o Projeto Final não tem semestre nem carga horária.
        $grade = [
            [1, 'Capelania', 1, SetebanDisciplinaTipo::DISCIPLINA],
            [2, 'Aconselhamento Familiar', 1, SetebanDisciplinaTipo::DISCIPLINA],
            [3, 'Exegese Bíblica', 1, SetebanDisciplinaTipo::DISCIPLINA],
            [4, 'Liderança Cristã', 1, SetebanDisciplinaTipo::DISCIPLINA],
            [5, 'Introdução ao Antigo Testamento', 1, SetebanDisciplinaTipo::DISCIPLINA],
            [6, 'Ética Cristã', 1, SetebanDisciplinaTipo::DISCIPLINA],
            [7, 'Introdução às Línguas Bíblicas (Grego e Hebraico Instrumental)', 2, SetebanDisciplinaTipo::DISCIPLINA],
            [8, 'Plantação, Revitalização e Crescimento de Igrejas', 2, SetebanDisciplinaTipo::DISCIPLINA],
            [9, 'Didática', 2, SetebanDisciplinaTipo::DISCIPLINA],
            [10, 'Apologética', 2, SetebanDisciplinaTipo::DISCIPLINA],
            [11, 'Introdução ao Novo Testamento', 2, SetebanDisciplinaTipo::DISCIPLINA],
            [12, 'Teologia Sistemática I e II – Teontologia e Bibliologia', 2, SetebanDisciplinaTipo::DISCIPLINA],
            [13, 'Culto, Liturgia e Adoração', 3, SetebanDisciplinaTipo::DISCIPLINA],
            [14, 'Teologia Bíblica do Antigo Testamento', 3, SetebanDisciplinaTipo::DISCIPLINA],
            [15, 'Evangelização e Discipulado', 3, SetebanDisciplinaTipo::DISCIPLINA],
            [16, 'Formação Espiritual', 3, SetebanDisciplinaTipo::DISCIPLINA],
            [17, 'História do Cristianismo I (Antiga e Medieval)', 3, SetebanDisciplinaTipo::DISCIPLINA],
            [18, 'Teologia Sistemática III e IV – Antropologia Bíblica e Hamartiologia', 3, SetebanDisciplinaTipo::DISCIPLINA],
            [19, 'Administração Eclesiástica', 4, SetebanDisciplinaTipo::DISCIPLINA],
            [20, 'Evangelho e Cultura', 4, SetebanDisciplinaTipo::DISCIPLINA],
            [21, 'Teologia Bíblica do Novo Testamento', 4, SetebanDisciplinaTipo::DISCIPLINA],
            [22, 'Teologia Prática dos Batistas Nacionais', 4, SetebanDisciplinaTipo::DISCIPLINA],
            [23, 'História do Cristianismo II (Moderna e Contemporânea)', 4, SetebanDisciplinaTipo::DISCIPLINA],
            [24, 'Teologia Sistemática V e VI – Cristologia e Soteriologia', 4, SetebanDisciplinaTipo::DISCIPLINA],
            [25, 'Filosofia e Fé Cristã', 5, SetebanDisciplinaTipo::DISCIPLINA],
            [26, 'Teologia Bíblica da Missão', 5, SetebanDisciplinaTipo::DISCIPLINA],
            [27, 'Homilética I', 5, SetebanDisciplinaTipo::DISCIPLINA],
            [28, 'Hermenêutica I', 5, SetebanDisciplinaTipo::DISCIPLINA],
            [29, 'História do Cristianismo III (Brasil, Batistas Nacionais e Avivamentos)', 5, SetebanDisciplinaTipo::DISCIPLINA],
            [30, 'Teologia Sistemática VII e VIII – Pneumatologia e Eclesiologia', 5, SetebanDisciplinaTipo::DISCIPLINA],
            [31, 'Seitas e Heresias', 6, SetebanDisciplinaTipo::DISCIPLINA],
            [32, 'Missão Urbana', 6, SetebanDisciplinaTipo::DISCIPLINA],
            [33, 'Homilética II', 6, SetebanDisciplinaTipo::DISCIPLINA],
            [34, 'Hermenêutica II', 6, SetebanDisciplinaTipo::DISCIPLINA],
            [35, 'Teologia, Vocação e Práticas Pastorais', 6, SetebanDisciplinaTipo::DISCIPLINA],
            [36, 'Teologia Sistemática IX – Escatologia', 6, SetebanDisciplinaTipo::DISCIPLINA],
            [37, 'Projeto Final', null, SetebanDisciplinaTipo::PROJETO_FINAL],
        ];

        foreach ($grade as [$ordem, $nome, $semestre, $tipo]) {
            SetebanDisciplina::query()->create([
                'curso_id' => $curso->id,
                'semestre' => $semestre,
                'ordem' => $ordem,
                'nome' => $nome,
                'tipo' => $tipo,
                'carga_horaria' => $tipo === SetebanDisciplinaTipo::DISCIPLINA ? 32 : null,
                'ementa' => null,
            ]);
        }
    }

    private function seedTeologiaBasica(): void
    {
        $curso = SetebanCurso::query()->firstOrCreate(
            ['slug' => 'teologia-basica'],
            [
                'nome' => 'Teologia Básica',
                'tipo' => 'Curso Livre',
                'modalidade' => 'Presencial',
                'duracao' => '2 anos',
                'carga_horaria_total' => null,
                'objetivo' => 'Teologia Básica nas extensões Renovo e Filadélfia: 12 matérias em 2 anos.',
                'publico' => null,
                'requisitos_admissao' => null,
                'inclui_projeto_final' => false,
                'ordem' => 2,
                'ativo' => true,
                'exibir_valores_site' => false,
            ],
        );

        $unidadeIds = SetebanUnidade::query()
            ->whereIn('slug', ['renovo', 'filadelfia'])
            ->pluck('id')
            ->all();

        if ($unidadeIds !== []) {
            $curso->unidades()->sync($unidadeIds);
        }
    }
}
