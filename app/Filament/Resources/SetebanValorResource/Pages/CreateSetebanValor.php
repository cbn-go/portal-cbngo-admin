<?php

namespace App\Filament\Resources\SetebanValorResource\Pages;

use App\Filament\Resources\SetebanValorResource;
use App\Models\SetebanValor;
use Filament\Resources\Pages\CreateRecord;

class CreateSetebanValor extends CreateRecord
{
    protected static string $resource = SetebanValorResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $rawValor = $data['valor_reais'] ?? null;
        $data['valor_centavos'] = SetebanValor::reaisParaCentavos(is_scalar($rawValor) ? (string) $rawValor : null) ?? 0;
        unset($data['valor_reais']);

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
