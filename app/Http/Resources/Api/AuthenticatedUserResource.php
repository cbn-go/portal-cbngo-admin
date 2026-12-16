<?php

declare(strict_types=1);

namespace App\Http\Resources\Api;

use App\Models\User;
use App\Support\AppAbilities;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class AuthenticatedUserResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;

        return [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role->value,
                'role_label' => $user->role->getLabel(),
                'church_id' => $user->church_id,
                'content_church_id' => $user->contentChurchId(),
                'avatar_url' => $user->getFilamentAvatarUrl(),
                'must_set_password' => (bool) $user->must_set_password,
            ],
            'roles' => [$user->role->value],
            'abilities' => AppAbilities::forUser($user),
        ];
    }
}
