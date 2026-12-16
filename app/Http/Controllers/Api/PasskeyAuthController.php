<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\AuthenticatedUserResource;
use App\Models\User;
use App\Services\WebAuthn\Exceptions\WebAuthnCeremonyException;
use App\Services\WebAuthn\WebAuthnAuthenticationService;
use App\Services\WebAuthn\WebAuthnRegistrationService;
use App\Support\UserIdentifierResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class PasskeyAuthController extends Controller
{
    public function __construct(
        private readonly WebAuthnRegistrationService $registrationService,
        private readonly WebAuthnAuthenticationService $authenticationService,
    ) {}

    public function registerOptions(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $password = (string) $validated['password'];

        if ($user->password === null || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'password' => ['A senha atual está incorreta.'],
            ]);
        }

        return response()->json([
            'options' => $this->registrationService->generateCreationOptions($user),
        ]);
    }

    public function registerVerify(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'credential' => ['required', 'array'],
            'credential.id' => ['nullable', 'string'],
            'credential.rawId' => ['nullable', 'string'],
            'credential.type' => ['nullable', 'string'],
            'credential.response' => ['required', 'array'],
            'credential.response.clientDataJSON' => ['required', 'string'],
            'credential.response.attestationObject' => ['required', 'string'],
            'credential.response.transports' => ['nullable', 'array'],
        ]);

        /** @var User $user */
        $user = $request->user();

        try {
            /** @var array<string, mixed> $credential */
            $credential = $validated['credential'];
            $passkey = $this->registrationService->verifyAndSave(
                $user,
                (string) $validated['name'],
                $credential,
            );
        } catch (WebAuthnCeremonyException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'code' => 'webauthn_error',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return response()->json([
            'passkey' => [
                'id' => $passkey->id,
                'name' => $passkey->name,
                'credential_id' => $passkey->credential_id,
                'transports' => $passkey->transports ?? [],
                'backup_eligible' => (bool) $passkey->backup_eligible,
                'last_used_at' => $passkey->last_used_at?->toIso8601String(),
                'created_at' => $passkey->created_at?->toIso8601String(),
            ],
        ], Response::HTTP_CREATED);
    }

    public function loginOptions(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'identifier' => ['nullable', 'string', 'max:255'],
        ]);

        $identifier = trim((string) ($validated['identifier'] ?? ''));
        $user = $identifier !== '' ? UserIdentifierResolver::resolve($identifier) : null;

        return response()->json(
            $this->authenticationService->generateAssertionOptions($user),
        );
    }

    public function loginVerify(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ceremony_id' => ['required', 'string', 'max:100'],
            'device_name' => ['nullable', 'string', 'max:120'],
            'credential' => ['required', 'array'],
            'credential.id' => ['required_without:credential.rawId', 'nullable', 'string'],
            'credential.rawId' => ['required_without:credential.id', 'nullable', 'string'],
            'credential.type' => ['nullable', 'string'],
            'credential.response' => ['required', 'array'],
            'credential.response.clientDataJSON' => ['required', 'string'],
            'credential.response.authenticatorData' => ['required', 'string'],
            'credential.response.signature' => ['required', 'string'],
            'credential.response.userHandle' => ['nullable', 'string'],
        ]);

        try {
            /** @var array<string, mixed> $credential */
            $credential = $validated['credential'];
            $result = $this->authenticationService->verifyAssertion(
                (string) $validated['ceremony_id'],
                $credential,
            );
        } catch (WebAuthnCeremonyException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'code' => 'webauthn_error',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $user = $result['user'];
        $passkey = $result['passkey'];

        if (! $user->is_active) {
            return response()->json([
                'message' => 'Sua conta está desativada. Entre em contato com a administração.',
                'code' => 'account_inactive',
            ], Response::HTTP_FORBIDDEN);
        }

        $passkey->update([
            'sign_count' => $result['sign_count'],
            'last_used_at' => now(),
        ]);

        $expirationMinutes = config('sanctum.expiration');
        $expiresAt = is_numeric($expirationMinutes)
            ? now()->addMinutes((int) $expirationMinutes)
            : null;

        $deviceName = trim((string) ($validated['device_name'] ?? ''));
        $newToken = $user->createToken(
            $deviceName !== '' ? $deviceName : 'app-passkey',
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
}
