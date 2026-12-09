<?php

namespace App\Filament\Resources\SetebanValorResource\Pages;

use App\Filament\Resources\SetebanValorResource;
use App\Models\SetebanValor;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditSetebanValor extends EditRecord
{
    protected static string $resource = SetebanValorResource::class;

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
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['valor_reais'] = SetebanValor::centavosParaReais((int) ($data['valor_centavos'] ?? 0));

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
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
