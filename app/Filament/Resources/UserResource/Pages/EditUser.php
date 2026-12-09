<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Models\User;
use App\Policies\UserPolicy;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->hidden(fn (User $record): bool => $record->id === auth()->id()),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var User $record */
        $record = $this->getRecord();

        if ($record->id === auth()->id()) {
            $data['is_active'] = true;
        }

        /** @var User|null $actor */
        $actor = auth()->user();
        if ($actor === null || ! app(UserPolicy::class)->manageSetebanAccess($actor)) {
            unset($data['can_access_seteban_inscricoes'], $data['can_access_seteban_site']);
        }

        return $data;
    }
}
