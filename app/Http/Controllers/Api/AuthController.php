<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Auth\LoginRequest;
use App\Http\Resources\Api\AuthenticatedUserResource;
use App\Models\User;
use App\Support\UserIdentifierResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function login(LoginRequest $request): JsonResponse
    {
        $user = UserIdentifierResolver::resolve($request->resolvedIdentifier());
        $password = (string) $request->input('password', '');

        if ($user === null || $user->password === null || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                $request->identifierField() => ['As credenciais informadas não coincidem com nossos registros.'],
            ]);
        }

        if (! $user->is_active) {
            return response()->json([
                'message' => 'Sua conta está desativada. Entre em contato com a administração.',
                'code' => 'account_inactive',
            ], Response::HTTP_FORBIDDEN);
        }

        $expirationMinutes = config('sanctum.expiration');
        $expiresAt = is_numeric($expirationMinutes)
            ? now()->addMinutes((int) $expirationMinutes)
            : null;

        $newToken = $user->createToken(
            $request->resolvedDeviceName(),
            ['*'],
            $expiresAt,
        );

        $userPayload = AuthenticatedUserResource::make($user)->toArray($request);

        return response()->json([
            'token' => $newToken->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt?->toIso8601String(),
            ...$userPayload,
        ]);
    }

    public function me(Request $request): AuthenticatedUserResource
    {
        /** @var User $user */
        $user = $request->user();

        return AuthenticatedUserResource::make($user);
    }

    public function logout(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        if ($request->boolean('all_devices')) {
            $user->tokens()->delete();
        } else {
            $currentToken = $user->currentAccessToken();

            if ($currentToken instanceof PersonalAccessToken) {
                $currentToken->delete();
            }
        }

        return response()->noContent();
    }
}
