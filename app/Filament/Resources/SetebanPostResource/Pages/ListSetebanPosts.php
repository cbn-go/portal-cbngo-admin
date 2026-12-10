<?php

namespace App\Filament\Resources\SetebanPostResource\Pages;

use App\Filament\Resources\SetebanPostResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListSetebanPosts extends ListRecords
{
    protected static string $resource = SetebanPostResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('Nova postagem'),
        ];
    }
}
