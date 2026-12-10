<?php

namespace App\Filament\Resources\SetebanPostResource\Pages;

use App\Filament\Resources\SetebanPostResource;
use App\Models\SetebanPost;
use App\Services\Seteban\SetebanImageService;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditSetebanPost extends EditRecord
{
    protected static string $resource = SetebanPostResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('preview')
                ->label('Pré-visualizar')
                ->icon('heroicon-o-eye')
                ->color('gray')
                ->url(function (): string {
                    /** @var SetebanPost $record */
                    $record = $this->getRecord();

                    return $record->previewUrl();
                }, shouldOpenInNewTab: true),
            Actions\DeleteAction::make(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var SetebanPost $record */
        $record = $this->getRecord();

        // Bloqueia alteração de slug após a primeira publicação na interface.
        if ($record->foiPublicada()) {
            unset($data['slug']);
        }

        $service = app(SetebanImageService::class);
        $newOriginal = is_string($data['capa_original'] ?? null) ? trim($data['capa_original']) : '';

        if ($newOriginal !== '' && $newOriginal !== (string) $record->capa_original) {
            $data['capa_alt'] = $service->validateAltText((string) ($data['capa_alt'] ?? ''));

            $processed = $service->processFromDisk($newOriginal, 'data.capa_original');
            $data['capa_caminho'] = $processed->caminho;
            $data['capa_original'] = $processed->caminhoOriginal;
            $data['capa_largura'] = $processed->largura;
            $data['capa_altura'] = $processed->altura;
        } elseif ($newOriginal === '' && filled($record->capa_original)) {
            $data['capa_original'] = null;
            $data['capa_caminho'] = null;
            $data['capa_largura'] = null;
            $data['capa_altura'] = null;
            $data['capa_alt'] = null;
        } else {
            $data['capa_alt'] = filled($data['capa_alt'] ?? null) ? trim((string) $data['capa_alt']) : null;
        }

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
