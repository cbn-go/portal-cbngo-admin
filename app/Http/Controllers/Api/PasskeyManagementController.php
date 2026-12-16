<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Passkey;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class PasskeyManagementController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $passkeys = $user->passkeys()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(static fn (Passkey $passkey): array => self::serializePasskey($passkey))
            ->values()
            ->all();

        return response()->json([
            'passkeys' => $passkeys,
        ]);
    }

    public function update(Request $request, Passkey $passkey): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($passkey->user_id !== $user->id) {
            throw new AuthorizationException;
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
        ]);

        $trimmed = trim((string) $validated['name']);
        if ($trimmed === '') {
            throw ValidationException::withMessages([
                'name' => ['O nome da passkey não pode ficar em branco.'],
            ]);
        }

        $passkey->update(['name' => $trimmed]);

        return response()->json([
            'passkey' => self::serializePasskey($passkey),
        ]);
    }

    public function destroy(Request $request, Passkey $passkey): Response
    {
        /** @var User $user */
        $user = $request->user();

        if ($passkey->user_id !== $user->id) {
            throw new AuthorizationException;
        }

        $passkey->delete();

        return response()->noContent();
    }

    /**
     * @return array{
     *     id: int,
     *     name: string,
     *     credential_id: string,
     *     transports: list<string>,
     *     backup_eligible: bool,
     *     last_used_at: string|null,
     *     created_at: string|null,
     * }
     */
    private static function serializePasskey(Passkey $passkey): array
    {
        return [
            'id' => $passkey->id,
            'name' => $passkey->name,
            'credential_id' => $passkey->credential_id,
            'transports' => $passkey->transports ?? [],
            'backup_eligible' => (bool) $passkey->backup_eligible,
            'last_used_at' => $passkey->last_used_at?->toIso8601String(),
            'created_at' => $passkey->created_at?->toIso8601String(),
        ];
    }
}
