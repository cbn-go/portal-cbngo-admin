<?php

namespace App\DTOs\Seteban;

readonly class ProcessedSetebanImage
{
    public function __construct(
        public string $caminho,
        public string $caminhoOriginal,
        public int $largura,
        public int $altura,
        public string $mimeType,
        public int $tamanhoBytes,
        public string $url,
    ) {}
}
