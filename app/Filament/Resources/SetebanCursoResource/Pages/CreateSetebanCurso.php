<?php

namespace App\Filament\Resources\SetebanCursoResource\Pages;

use App\Filament\Resources\SetebanCursoResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSetebanCurso extends CreateRecord
{
    protected static string $resource = SetebanCursoResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
