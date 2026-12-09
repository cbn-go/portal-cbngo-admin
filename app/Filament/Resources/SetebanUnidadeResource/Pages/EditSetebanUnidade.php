<?php

namespace App\Filament\Resources\SetebanUnidadeResource\Pages;

use App\Filament\Resources\SetebanUnidadeResource;
use App\Models\SetebanUnidade;
use App\Services\Seteban\SetebanImageService;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditSetebanUnidade extends EditRecord
{
    protected static string $resource = SetebanUnidadeResource::class;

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
        // O slug é imutável após criado.
        unset($data['slug']);

        /** @var SetebanUnidade $record */
        $record = $this->getRecord();
        $service = app(SetebanImageService::class);

        $newOriginal = is_string($data['foto_original'] ?? null) ? trim($data['foto_original']) : '';

        if ($newOriginal !== '' && $newOriginal !== (string) $record->foto_original) {
            $data['foto_alt'] = $service->validateAltText((string) ($data['foto_alt'] ?? ''));

            $processed = $service->processFromDisk($newOriginal, 'data.foto_original');
            $data['foto_caminho'] = $processed->caminho;
            $data['foto_original'] = $processed->caminhoOriginal;
            $data['foto_largura'] = $processed->largura;
            $data['foto_altura'] = $processed->altura;
        } elseif ($newOriginal === '' && filled($record->foto_original)) {
            $data['foto_original'] = null;
            $data['foto_caminho'] = null;
            $data['foto_largura'] = null;
            $data['foto_altura'] = null;
            $data['foto_alt'] = null;
        } else {
            $data['foto_alt'] = filled($data['foto_alt'] ?? null) ? trim((string) $data['foto_alt']) : null;
        }

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
