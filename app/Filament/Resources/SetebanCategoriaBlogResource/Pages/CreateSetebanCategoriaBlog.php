<?php

namespace App\Filament\Resources\SetebanCategoriaBlogResource\Pages;

use App\Filament\Resources\SetebanCategoriaBlogResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSetebanCategoriaBlog extends CreateRecord
{
    protected static string $resource = SetebanCategoriaBlogResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
