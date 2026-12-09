<?php

namespace App\Services\Seteban;

use App\DTOs\Seteban\SetebanGradeCsvPreview;
use App\Enums\SetebanDisciplinaTipo;
use App\Models\SetebanConteudoAuditLog;
use App\Models\SetebanConteudoVersao;
use App\Models\SetebanCurso;
use App\Models\SetebanDisciplina;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Parser, validador com prévia e importador transacional de grade curricular em CSV,
 * compatível com `cbn-go/site-seteban-go/content/cursos/modelo-grade-coordenacao.csv`
 * (UTF-8 com ou sem BOM, delimitador `;` ou `,`, e bloco opcional `campo;valor`).
 */
class SetebanGradeCsvImporter
{
    public function parse(string $csvContent): SetebanGradeCsvPreview
    {
        $normalized = preg_replace('/^\xEF\xBB\xBF/', '', $csvContent) ?? $csvContent;
        $normalized = str_replace(["\r\n", "\r"], "\n", $normalized);

        $rawLines = explode("\n", $normalized);
        $headerLineIndex = null;

        foreach ($rawLines as $idx => $line) {
            if (trim($line) !== '') {
                $headerLineIndex = $idx;
                break;
            }
        }

        if ($headerLineIndex === null) {
            return new SetebanGradeCsvPreview(
                valido: false,
                disciplinas: [],
                erros: [['linha' => 1, 'motivo' => 'O arquivo CSV está vazio.']],
                cargaHorariaCalculada: 0,
            );
        }

        $headerRaw = $rawLines[$headerLineIndex];
        $delimiter = substr_count($headerRaw, ';') >= substr_count($headerRaw, ',') ? ';' : ',';
        $headerCols = array_map(
            fn (?string $col): string => mb_strtolower(trim((string) $col)),
            str_getcsv($headerRaw, $delimiter),
        );

        $colIndex = [];
        foreach ($headerCols as $i => $colName) {
            if ($colName !== '') {
                $colIndex[$colName] = $i;
            }
        }

        $ordemCol = $colIndex['ordem'] ?? null;
        $nomeCol = $colIndex['disciplina'] ?? ($colIndex['nome'] ?? null);
        $semestreCol = $colIndex['semestre'] ?? null;
        $cargaCol = $colIndex['carga_horaria'] ?? null;
        $ementaCol = $colIndex['ementa'] ?? null;
        $tipoCol = $colIndex['tipo'] ?? null;

        $missing = [];
        if ($ordemCol === null) {
            $missing[] = 'ordem';
        }
        if ($nomeCol === null) {
            $missing[] = 'disciplina';
        }

        if ($missing !== []) {
            return new SetebanGradeCsvPreview(
                valido: false,
                disciplinas: [],
                erros: [[
                    'linha' => $headerLineIndex + 1,
                    'motivo' => 'Cabeçalho inválido: colunas obrigatórias ausentes ('.implode(', ', $missing).'). Esperado: ordem;disciplina;semestre;carga_horaria;ementa.',
                ]],
                cargaHorariaCalculada: 0,
            );
        }

        $disciplinas = [];
        $erros = [];
        $metadados = [];
        $ordensVistas = [];
        $inMetadataSection = false;
        $cargaTotal = 0;

        for ($idx = $headerLineIndex + 1; $idx < count($rawLines); $idx++) {
            $lineNumber = $idx + 1;
            $rawLine = $rawLines[$idx];

            if (trim($rawLine) === '') {
                continue;
            }

            $cols = str_getcsv($rawLine, $delimiter);
            $firstColLower = mb_strtolower(trim((string) ($cols[0] ?? '')));
            $secondColLower = mb_strtolower(trim((string) ($cols[1] ?? '')));

            if ($firstColLower === 'campo' && $secondColLower === 'valor') {
                $inMetadataSection = true;

                continue;
            }

            if ($inMetadataSection) {
                $valor = trim((string) ($cols[1] ?? ''));
                if ($valor === '') {
                    continue;
                }

                if ($firstColLower === 'duracao_total' || $firstColLower === 'duracao') {
                    $metadados['duracao'] = Str::limit($valor, 80, '');
                } elseif ($firstColLower === 'carga_horaria_total') {
                    if (preg_match('/^\d+$/', $valor) === 1 && (int) $valor > 0) {
                        $metadados['carga_horaria_total'] = (int) $valor;
                    } else {
                        $erros[] = [
                            'linha' => $lineNumber,
                            'motivo' => "Linha {$lineNumber}: 'carga_horaria_total' deve ser um número inteiro positivo.",
                        ];
                    }
                } elseif ($firstColLower === 'requisitos_admissao') {
                    $metadados['requisitos_admissao'] = $valor;
                }

                continue;
            }

            $ordemRaw = trim((string) ($cols[$ordemCol] ?? ''));
            $nomeRaw = trim((string) ($cols[$nomeCol] ?? ''));
            $semestreRaw = $semestreCol !== null ? trim((string) ($cols[$semestreCol] ?? '')) : '';
            $cargaRaw = $cargaCol !== null ? trim((string) ($cols[$cargaCol] ?? '')) : '';
            $ementaRaw = $ementaCol !== null ? trim((string) ($cols[$ementaCol] ?? '')) : '';
            $tipoRaw = $tipoCol !== null ? mb_strtolower(trim((string) ($cols[$tipoCol] ?? ''))) : '';

            $lineErrors = [];

            $ordem = null;
            if ($ordemRaw === '' || preg_match('/^\d+$/', $ordemRaw) !== 1 || (int) $ordemRaw < 1) {
                $lineErrors[] = "'ordem' deve ser um número inteiro positivo.";
            } else {
                $ordem = (int) $ordemRaw;
                if (isset($ordensVistas[$ordem])) {
                    $lineErrors[] = "ordem {$ordem} duplicada no CSV (já usada na linha {$ordensVistas[$ordem]}).";
                } else {
                    $ordensVistas[$ordem] = $lineNumber;
                }
            }

            if ($nomeRaw === '') {
                $lineErrors[] = 'nome da disciplina é obrigatório.';
            } elseif (mb_strlen($nomeRaw) > 180) {
                $lineErrors[] = 'nome da disciplina ultrapassa o limite de 180 caracteres.';
            }

            $semestre = null;
            if ($semestreRaw !== '') {
                if (preg_match('/^\d+$/', $semestreRaw) !== 1 || (int) $semestreRaw < 1 || (int) $semestreRaw > 16) {
                    $lineErrors[] = "'semestre' deve ser um número inteiro entre 1 e 16.";
                } else {
                    $semestre = (int) $semestreRaw;
                }
            }

            $cargaHoraria = null;
            if ($cargaRaw !== '') {
                if (preg_match('/^\d+$/', $cargaRaw) !== 1 || (int) $cargaRaw < 1 || (int) $cargaRaw > 2000) {
                    $lineErrors[] = "'carga_horaria' deve ser um número inteiro positivo (1 a 2000).";
                } else {
                    $cargaHoraria = (int) $cargaRaw;
                }
            }

            $tipo = SetebanDisciplinaTipo::DISCIPLINA->value;
            if ($tipoRaw !== '') {
                $parsedTipo = SetebanDisciplinaTipo::tryFrom($tipoRaw);
                if ($parsedTipo === null) {
                    $lineErrors[] = "'tipo' deve ser 'disciplina' ou 'projeto-final'.";
                } else {
                    $tipo = $parsedTipo->value;
                }
            } elseif (mb_strtolower($nomeRaw) === 'projeto final') {
                $tipo = SetebanDisciplinaTipo::PROJETO_FINAL->value;
            }

            if ($lineErrors !== []) {
                $erros[] = [
                    'linha' => $lineNumber,
                    'motivo' => "Linha {$lineNumber}: ".implode(' ', $lineErrors),
                ];

                continue;
            }

            $cargaTotal += $cargaHoraria ?? 0;

            $disciplinas[] = [
                'linha' => $lineNumber,
                'ordem' => (int) $ordem,
                'nome' => $nomeRaw,
                'tipo' => $tipo,
                'semestre' => $semestre,
                'carga_horaria' => $cargaHoraria,
                'ementa' => $ementaRaw !== '' ? $ementaRaw : null,
            ];
        }

        if ($disciplinas === [] && $erros === []) {
            $erros[] = [
                'linha' => 1,
                'motivo' => 'Nenhuma disciplina encontrada no arquivo CSV.',
            ];
        }

        return new SetebanGradeCsvPreview(
            valido: $erros === [] && $disciplinas !== [],
            disciplinas: $disciplinas,
            erros: $erros,
            cargaHorariaCalculada: $cargaTotal,
            metadadosCurso: $metadados,
        );
    }

    /**
     * @throws ValidationException
     */
    public function import(
        SetebanCurso $curso,
        string $csvContent,
        bool $substituirExistentes = true,
        string $errorField = 'csv',
    ): SetebanGradeCsvPreview {
        $preview = $this->parse($csvContent);

        if (! $preview->valido) {
            $messages = array_map(
                fn (array $erro): string => $erro['motivo'],
                $preview->erros,
            );

            throw ValidationException::withMessages([
                $errorField => $messages,
            ]);
        }

        $userId = Auth::check() ? (int) Auth::id() : null;

        DB::transaction(function () use ($curso, $preview, $substituirExistentes, $userId): void {
            SetebanDisciplina::withoutEvents(function () use ($curso, $preview, $substituirExistentes, $userId): void {
                if ($substituirExistentes) {
                    $curso->disciplinas()->delete();
                }

                $now = now();

                foreach ($preview->disciplinas as $row) {
                    $payload = [
                        'semestre' => $row['semestre'],
                        'nome' => $row['nome'],
                        'tipo' => $row['tipo'],
                        'carga_horaria' => $row['carga_horaria'],
                        'ementa' => $row['ementa'],
                        'updated_by' => $userId,
                        'updated_at' => $now,
                    ];

                    if ($substituirExistentes) {
                        SetebanDisciplina::query()->create([
                            'curso_id' => $curso->id,
                            'ordem' => $row['ordem'],
                            ...$payload,
                        ]);
                    } else {
                        SetebanDisciplina::query()->updateOrCreate(
                            ['curso_id' => $curso->id, 'ordem' => $row['ordem']],
                            $payload,
                        );
                    }
                }
            });

            if ($preview->metadadosCurso !== []) {
                $cursoUpdates = [];
                if (isset($preview->metadadosCurso['duracao'])) {
                    $cursoUpdates['duracao'] = $preview->metadadosCurso['duracao'];
                }
                if (isset($preview->metadadosCurso['carga_horaria_total'])) {
                    $cursoUpdates['carga_horaria_total'] = $preview->metadadosCurso['carga_horaria_total'];
                }
                if (isset($preview->metadadosCurso['requisitos_admissao'])) {
                    $cursoUpdates['requisitos_admissao'] = $preview->metadadosCurso['requisitos_admissao'];
                }

                if ($cursoUpdates !== []) {
                    $curso->update($cursoUpdates);
                }
            }

            $ip = null;
            $userAgent = null;

            if (app()->bound('request')) {
                $request = request();
                $ip = $request->ip();
                $rawAgent = $request->userAgent();
                $userAgent = is_string($rawAgent) && $rawAgent !== ''
                    ? Str::limit($rawAgent, 255, '')
                    : null;
            }

            SetebanConteudoAuditLog::query()->create([
                'recurso' => 'seteban_disciplinas',
                'registro_id' => $curso->id,
                'acao' => 'imported_csv',
                'user_id' => $userId,
                'valores_anteriores' => null,
                'valores_novos' => [
                    'curso_id' => $curso->id,
                    'total_importado' => count($preview->disciplinas),
                    'carga_horaria_calculada' => $preview->cargaHorariaCalculada,
                    'substituir_existentes' => $substituirExistentes,
                ],
                'ip' => $ip,
                'user_agent' => $userAgent,
                'created_at' => now(),
            ]);

            SetebanConteudoVersao::bump('seteban_disciplinas', $userId);
        });

        return $preview;
    }
}
