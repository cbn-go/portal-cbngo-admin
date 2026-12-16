<?php

declare(strict_types=1);

namespace App\Services\WebAuthn;

use App\Models\Passkey;
use App\Models\User;
use App\Services\WebAuthn\Exceptions\WebAuthnCeremonyException;
use App\Support\WebAuthnConfig;
use CBOR\Decoder;
use CBOR\Normalizable;
use CBOR\StringStream;
use Cose\Algorithm\Manager;
use Cose\Algorithm\Signature\ECDSA\ES256;
use Cose\Algorithm\Signature\RSA\RS256;
use Cose\Algorithm\Signature\Signature;
use Cose\Key\Key;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Throwable;
use Webauthn\AuthenticatorData;
use Webauthn\Util\CoseSignatureFixer;

class WebAuthnAuthenticationService
{
    public const CHALLENGE_TTL_SECONDS = 300; // 5 minutos

    /**
     * Gera o challenge e opções para navigator.credentials.get() (ou provedor mobile).
     *
     * @return array{ceremony_id: string, options: array<string, mixed>}
     */
    public function generateAssertionOptions(?User $user = null): array
    {
        $ceremonyId = Str::uuid()->toString();
        $rawChallenge = random_bytes(32);
        $challenge = Base64UrlSafe::encodeUnpadded($rawChallenge);

        Cache::put(
            $this->cacheKey($ceremonyId),
            [
                'challenge' => $challenge,
                'user_id' => $user?->id,
            ],
            self::CHALLENGE_TTL_SECONDS,
        );

        $allowCredentials = [];

        if ($user !== null && $user->is_active) {
            $allowCredentials = $user->passkeys()
                ->get(['credential_id', 'transports'])
                ->map(static fn (Passkey $p): array => array_filter([
                    'type' => 'public-key',
                    'id' => $p->credential_id,
                    'transports' => $p->transports,
                ]))
                ->values()
                ->all();
        }

        return [
            'ceremony_id' => $ceremonyId,
            'options' => [
                'challenge' => $challenge,
                'rpId' => WebAuthnConfig::rpId(),
                'allowCredentials' => $allowCredentials,
                'userVerification' => 'required',
                'timeout' => 60000,
            ],
        ];
    }

    /**
     * Valida a asserção WebAuthn (challenge de uso único, origem, RP ID, UV, assinatura e sign_count).
     *
     * @param  array<string, mixed>  $payload
     * @return array{user: User, passkey: Passkey, sign_count: int}
     */
    public function verifyAssertion(string $ceremonyId, array $payload): array
    {
        // 1. Consome o challenge imediatamente (uso único, anti-replay)
        $cached = Cache::pull($this->cacheKey($ceremonyId));

        if (! is_array($cached) || ! is_string($cached['challenge'] ?? null)) {
            throw new WebAuthnCeremonyException('Sessão de autenticação com passkey expirada ou inválida.');
        }

        $expectedChallengeBinary = Base64UrlSafe::decodeNoPadding($cached['challenge']);
        $boundUserId = is_int($cached['user_id'] ?? null) ? $cached['user_id'] : null;

        // 2. Localiza a credencial cadastrada
        $credentialId = $payload['id'] ?? $payload['rawId'] ?? null;
        if (! is_string($credentialId) || trim($credentialId) === '') {
            throw new WebAuthnCeremonyException('Identificador da passkey não fornecido.');
        }

        $passkey = Passkey::query()->with('user')->where('credential_id', $credentialId)->first();
        if (! $passkey instanceof Passkey || ! $passkey->user instanceof User) {
            throw new WebAuthnCeremonyException('Passkey não reconhecida.');
        }

        if ($boundUserId !== null && $passkey->user_id !== $boundUserId) {
            throw new WebAuthnCeremonyException('A passkey utilizada não pertence à conta informada.');
        }

        $response = is_array($payload['response'] ?? null) ? $payload['response'] : [];

        // Se userHandle vier na resposta, deve bater com o ID do dono da passkey
        $rawUserHandle = $response['userHandle'] ?? null;
        if (is_string($rawUserHandle) && trim($rawUserHandle) !== '') {
            try {
                $decodedUserHandle = Base64UrlSafe::decodeNoPadding($rawUserHandle);
            } catch (Throwable $e) {
                throw new WebAuthnCeremonyException('userHandle contém base64url inválido.', previous: $e);
            }

            if ($decodedUserHandle !== (string) $passkey->user_id) {
                throw new WebAuthnCeremonyException('Identificador de usuário na passkey não confere.');
            }
        }

        // 3. Valida clientDataJSON (type, challenge, origin)
        $clientDataJSONRaw = $this->decodeBase64Url($response['clientDataJSON'] ?? null, 'clientDataJSON');
        $clientData = json_decode($clientDataJSONRaw, true);

        if (! is_array($clientData) || ($clientData['type'] ?? null) !== 'webauthn.get') {
            throw new WebAuthnCeremonyException('Tipo de operação WebAuthn inválido.');
        }

        try {
            $receivedChallengeBinary = Base64UrlSafe::decodeNoPadding((string) ($clientData['challenge'] ?? ''));
        } catch (Throwable $e) {
            throw new WebAuthnCeremonyException('Challenge inválido em clientDataJSON.', previous: $e);
        }

        if (! hash_equals($expectedChallengeBinary, $receivedChallengeBinary)) {
            throw new WebAuthnCeremonyException('Challenge não confere ou expirou.');
        }

        $receivedOrigin = rtrim((string) ($clientData['origin'] ?? ''), '/');
        if (! WebAuthnConfig::isOriginAllowed($receivedOrigin)) {
            throw new WebAuthnCeremonyException("Origem não autorizada: {$receivedOrigin}");
        }

        // 4. Valida authenticatorData (rpIdHash, UP, UV, sign_count)
        $authDataRaw = $this->decodeBase64Url($response['authenticatorData'] ?? null, 'authenticatorData');
        if (strlen($authDataRaw) < 37) {
            throw new WebAuthnCeremonyException('authenticatorData corrompido ou incompleto.');
        }

        $expectedRpIdHash = hash('sha256', WebAuthnConfig::rpId(), true);
        if (! hash_equals($expectedRpIdHash, substr($authDataRaw, 0, 32))) {
            throw new WebAuthnCeremonyException('RP ID hash não confere com o domínio esperado.');
        }

        $flagsByte = ord($authDataRaw[32]);
        if (($flagsByte & AuthenticatorData::FLAG_UP) === 0) {
            throw new WebAuthnCeremonyException('Presença de usuário (UP) não confirmada pelo autenticador.');
        }

        if (($flagsByte & AuthenticatorData::FLAG_UV) === 0) {
            throw new WebAuthnCeremonyException('A validação de usuário (biometria ou PIN) é estritamente obrigatória.');
        }

        /** @var array{1: int} $unpack */
        $unpack = unpack('N', substr($authDataRaw, 33, 4));
        $newSignCount = $unpack[1];

        if ($passkey->sign_count > 0 && $newSignCount > 0 && $newSignCount <= $passkey->sign_count) {
            throw new WebAuthnCeremonyException('Contador de uso da passkey inválido (possível credencial clonada).');
        }

        // 5. Verificação criptográfica da assinatura via webauthn-lib
        $this->verifySignature($authDataRaw, $clientDataJSONRaw, $response['signature'] ?? null, $passkey);

        return [
            'user' => $passkey->user,
            'passkey' => $passkey,
            'sign_count' => $newSignCount,
        ];
    }

    private function cacheKey(string $ceremonyId): string
    {
        return "passkey_auth_challenge_{$ceremonyId}";
    }

    private function decodeBase64Url(mixed $encoded, string $field): string
    {
        if (! is_string($encoded) || trim($encoded) === '') {
            throw new WebAuthnCeremonyException("Campo {$field} ausente na resposta.");
        }

        try {
            return Base64UrlSafe::decodeNoPadding($encoded);
        } catch (Throwable $e) {
            throw new WebAuthnCeremonyException("Campo {$field} contém base64url inválido.", previous: $e);
        }
    }

    private function verifySignature(
        string $authDataRaw,
        string $clientDataJSONRaw,
        mixed $signatureEncoded,
        Passkey $passkey,
    ): void {
        $rawSignature = $this->decodeBase64Url($signatureEncoded, 'signature');

        try {
            $coseKeyBytes = Base64UrlSafe::decodeNoPadding($passkey->public_key);
            $stream = new StringStream($coseKeyBytes);
            $cborObject = Decoder::create()->decode($stream);

            if (! $cborObject instanceof Normalizable) {
                throw new WebAuthnCeremonyException('Objeto CBOR da chave pública não é normalizável.');
            }

            /** @var array<int|string, mixed> $normalizedKey */
            $normalizedKey = $cborObject->normalize();
            $key = Key::create($normalizedKey);

            $algorithmManager = Manager::create()
                ->add(ES256::create())
                ->add(RS256::create());

            $algorithm = $algorithmManager->get($key->alg());
            if (! $algorithm instanceof Signature) {
                throw new WebAuthnCeremonyException('Algoritmo de assinatura WebAuthn não suportado.');
            }

            $fixedSignature = CoseSignatureFixer::fix($rawSignature, $algorithm);
            $dataToVerify = $authDataRaw.hash('sha256', $clientDataJSONRaw, true);

            if (! $algorithm->verify($dataToVerify, $key, $fixedSignature)) {
                throw new WebAuthnCeremonyException('Assinatura WebAuthn inválida para a passkey cadastrada.');
            }
        } catch (Throwable $e) {
            if ($e instanceof WebAuthnCeremonyException) {
                throw $e;
            }

            throw new WebAuthnCeremonyException('Falha na verificação da assinatura WebAuthn.', previous: $e);
        }
    }
}
