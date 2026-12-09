<?php

namespace App\Filament\Resources\SetebanMidiaResource\Pages;

use App\Filament\Resources\SetebanMidiaResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListSetebanMidias extends ListRecords
{
    protected static string $resource = SetebanMidiaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('Enviar imagem'),
        ];
    }
}
