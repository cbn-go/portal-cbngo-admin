<?php

namespace App\Filament\Resources\SetebanUnidadeResource\Pages;

use App\Filament\Resources\SetebanUnidadeResource;
use App\Services\Seteban\SetebanImageService;
use Filament\Resources\Pages\CreateRecord;

class CreateSetebanUnidade extends CreateRecord
{
    protected static string $resource = SetebanUnidadeResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $service = app(SetebanImageService::class);
        $originalPath = is_string($data['foto_original'] ?? null) ? trim($data['foto_original']) : '';

        if ($originalPath !== '') {
            $data['foto_alt'] = $service->validateAltText((string) ($data['foto_alt'] ?? ''));

            $processed = $service->processFromDisk($originalPath, 'data.foto_original');
            $data['foto_caminho'] = $processed->caminho;
            $data['foto_original'] = $processed->caminhoOriginal;
            $data['foto_largura'] = $processed->largura;
            $data['foto_altura'] = $processed->altura;
        } else {
            $data['foto_original'] = null;
            $data['foto_caminho'] = null;
            $data['foto_largura'] = null;
            $data['foto_altura'] = null;
            $data['foto_alt'] = filled($data['foto_alt'] ?? null) ? trim((string) $data['foto_alt']) : null;
        }

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
