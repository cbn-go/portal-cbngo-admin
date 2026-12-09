<?php

namespace App\DTOs\Seteban;

readonly class SetebanGradeCsvPreview
{
    /**
     * @param  list<array{linha: int, ordem: int, nome: string, tipo: string, semestre: ?int, carga_horaria: ?int, ementa: ?string}>  $disciplinas
     * @param  list<array{linha: int, motivo: string}>  $erros
     * @param  array{duracao?: ?string, carga_horaria_total?: ?int, requisitos_admissao?: ?string}  $metadadosCurso
     */
    public function __construct(
        public bool $valido,
        public array $disciplinas,
        public array $erros,
        public int $cargaHorariaCalculada,
        public array $metadadosCurso = [],
    ) {}
}
