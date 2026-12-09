<?php

namespace App\Filament\Resources\SetebanCursoResource\Pages;

use App\Filament\Resources\SetebanCursoResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditSetebanCurso extends EditRecord
{
    protected static string $resource = SetebanCursoResource::class;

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

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
