<?php

namespace App\Filament\Resources\SetebanMidiaResource\Pages;

use App\Filament\Resources\SetebanMidiaResource;
use App\Models\SetebanMidia;
use App\Services\Seteban\SetebanImageService;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditSetebanMidia extends EditRecord
{
    protected static string $resource = SetebanMidiaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var SetebanMidia $record */
        $record = $this->getRecord();
        $service = app(SetebanImageService::class);

        $data['texto_alternativo'] = $service->validateAltText((string) ($data['texto_alternativo'] ?? ''));

        $newOriginal = (string) ($data['caminho_original'] ?? '');

        if ($newOriginal !== '' && $newOriginal !== (string) $record->caminho_original) {
            $processed = $service->processFromDisk($newOriginal, 'data.caminho_original');

            $data['caminho'] = $processed->caminho;
            $data['caminho_original'] = $processed->caminhoOriginal;
            $data['largura'] = $processed->largura;
            $data['altura'] = $processed->altura;
            $data['mime_type'] = $processed->mimeType;
            $data['tamanho_bytes'] = $processed->tamanhoBytes;
        }

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
