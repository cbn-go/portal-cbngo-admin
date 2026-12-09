<?php

namespace App\Filament\Resources\SetebanMidiaResource\Pages;

use App\Filament\Resources\SetebanMidiaResource;
use App\Services\Seteban\SetebanImageService;
use Filament\Resources\Pages\CreateRecord;

class CreateSetebanMidia extends CreateRecord
{
    protected static string $resource = SetebanMidiaResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $service = app(SetebanImageService::class);
        $originalPath = (string) ($data['caminho_original'] ?? '');

        $data['texto_alternativo'] = $service->validateAltText((string) ($data['texto_alternativo'] ?? ''));

        $processed = $service->processFromDisk($originalPath, 'data.caminho_original');

        $data['caminho'] = $processed->caminho;
        $data['caminho_original'] = $processed->caminhoOriginal;
        $data['largura'] = $processed->largura;
        $data['altura'] = $processed->altura;
        $data['mime_type'] = $processed->mimeType;
        $data['tamanho_bytes'] = $processed->tamanhoBytes;

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
