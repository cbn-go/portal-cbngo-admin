<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Sanctum\PersonalAccessToken;

class SessionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $currentToken = $user->currentAccessToken();
        $currentId = isset($currentToken->id) ? (int) $currentToken->id : null;

        $expirationMinutes = config('sanctum.expiration');
        $cutoff = is_numeric($expirationMinutes)
            ? now()->subMinutes((int) $expirationMinutes)
            : null;

        $sessions = $user->tokens()
            ->get()
            ->filter(static function (PersonalAccessToken $token) use ($cutoff): bool {
                if ($token->expires_at !== null && $token->expires_at->isPast()) {
                    return false;
                }

                if ($cutoff !== null && $token->created_at !== null && $token->created_at->lte($cutoff)) {
                    return false;
                }

                return true;
            })
            ->sortByDesc(static function (PersonalAccessToken $token) use ($currentId): array {
                return [
                    $token->id === $currentId ? 1 : 0,
                    $token->last_used_at?->getTimestamp() ?? 0,
                    $token->created_at?->getTimestamp() ?? 0,
                    $token->id,
                ];
            })
            ->map(static fn (PersonalAccessToken $token): array => [
                'id' => $token->id,
                'name' => $token->name,
                'is_current' => $token->id === $currentId,
                'last_used_at' => $token->last_used_at?->toIso8601String(),
                'expires_at' => $token->expires_at?->toIso8601String(),
                'created_at' => $token->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        return response()->json([
            'sessions' => $sessions,
        ]);
    }

    public function destroy(Request $request, int $tokenId): Response
    {
        /** @var User $user */
        $user = $request->user();

        $token = PersonalAccessToken::query()->find($tokenId);
        if (! $token instanceof PersonalAccessToken) {
            abort(Response::HTTP_NOT_FOUND);
        }

        if ((int) $token->tokenable_id !== $user->id || $token->tokenable_type !== $user->getMorphClass()) {
            throw new AuthorizationException;
        }

        $token->delete();

        return response()->noContent();
    }

    public function destroyOthers(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $currentToken = $user->currentAccessToken();
        $currentId = isset($currentToken->id) ? (int) $currentToken->id : null;

        $query = $user->tokens();
        if ($currentId !== null) {
            $query->whereKeyNot($currentId);
        }

        $revokedCount = (int) $query->delete();

        return response()->json([
            'revoked_count' => $revokedCount,
        ]);
    }
}
