<?php

namespace App\Filament\Resources\SetebanCategoriaBlogResource\Pages;

use App\Filament\Resources\SetebanCategoriaBlogResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditSetebanCategoriaBlog extends EditRecord
{
    protected static string $resource = SetebanCategoriaBlogResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
