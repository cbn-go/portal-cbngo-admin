<?php

namespace App\Filament\Resources\SetebanPostResource\Pages;

use App\Filament\Resources\SetebanPostResource;
use App\Services\Seteban\SetebanImageService;
use Filament\Resources\Pages\CreateRecord;

class CreateSetebanPost extends CreateRecord
{
    protected static string $resource = SetebanPostResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $service = app(SetebanImageService::class);
        $originalPath = is_string($data['capa_original'] ?? null) ? trim($data['capa_original']) : '';

        if ($originalPath !== '') {
            $data['capa_alt'] = $service->validateAltText((string) ($data['capa_alt'] ?? ''));

            $processed = $service->processFromDisk($originalPath, 'data.capa_original');
            $data['capa_caminho'] = $processed->caminho;
            $data['capa_original'] = $processed->caminhoOriginal;
            $data['capa_largura'] = $processed->largura;
            $data['capa_altura'] = $processed->altura;
        } else {
            $data['capa_original'] = null;
            $data['capa_caminho'] = null;
            $data['capa_largura'] = null;
            $data['capa_altura'] = null;
            $data['capa_alt'] = filled($data['capa_alt'] ?? null) ? trim((string) $data['capa_alt']) : null;
        }

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
