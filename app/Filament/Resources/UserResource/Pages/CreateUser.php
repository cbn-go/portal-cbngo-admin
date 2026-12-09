<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Models\User;
use App\Policies\UserPolicy;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        /** @var User|null $actor */
        $actor = auth()->user();
        if ($actor === null || ! app(UserPolicy::class)->manageSetebanAccess($actor)) {
            $data['can_access_seteban_inscricoes'] = false;
            $data['can_access_seteban_site'] = false;
        }

        return $data;
    }
}
