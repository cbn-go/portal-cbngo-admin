<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Passkey;
use App\Models\User;
use CBOR\ByteStringObject;
use CBOR\MapObject;
use CBOR\NegativeIntegerObject;
use CBOR\TextStringObject;
use CBOR\UnsignedIntegerObject;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Webauthn\AuthenticatorData;

use function Pest\Laravel\postJson;
use function Pest\Laravel\withToken;

/**
 * Gera um par de chaves EC P-256 (ES256) + chave pública em COSE CBOR.
 *
 * @return array{privateKey: OpenSSLAsymmetricKey, cosePublicKey: string, cosePublicKeyBase64Url: string}
 */
function generateEs256PasskeyMaterial(): array
{
    $configArgs = [
        'curve_name' => 'prime256v1',
        'private_key_type' => OPENSSL_KEYTYPE_EC,
    ];

    if (file_exists('C:/Program Files/Git/usr/ssl/openssl.cnf')) {
        $configArgs['config'] = 'C:/Program Files/Git/usr/ssl/openssl.cnf';
    }

    $privateKey = openssl_pkey_new($configArgs);
    if ($privateKey === false) {
        throw new RuntimeException('Falha ao gerar chave EC P-256 para teste WebAuthn.');
    }

    $details = openssl_pkey_get_details($privateKey);
    if (! is_array($details) || ! isset($details['ec']['x'], $details['ec']['y'])) {
        throw new RuntimeException('Detalhes EC indisponíveis na chave gerada.');
    }

    $x = str_pad((string) $details['ec']['x'], 32, "\0", STR_PAD_LEFT);
    $y = str_pad((string) $details['ec']['y'], 32, "\0", STR_PAD_LEFT);

    $coseKeyMap = MapObject::create()
        ->add(UnsignedIntegerObject::create(1), UnsignedIntegerObject::create(2))
        ->add(UnsignedIntegerObject::create(3), NegativeIntegerObject::create(-7))
        ->add(NegativeIntegerObject::create(-1), UnsignedIntegerObject::create(1))
        ->add(NegativeIntegerObject::create(-2), ByteStringObject::create($x))
        ->add(NegativeIntegerObject::create(-3), ByteStringObject::create($y));

    $coseBinary = (string) $coseKeyMap;

    return [
        'privateKey' => $privateKey,
        'cosePublicKey' => $coseBinary,
        'cosePublicKeyBase64Url' => Base64UrlSafe::encodeUnpadded($coseBinary),
    ];
}

/**
 * Constrói um payload de registro WebAuthn (attestation `none`) válido.
 *
 * @return array<string, mixed>
 */
function buildRegistrationPayload(
    string $rpId,
    string $origin,
    string $challenge,
    string $credentialIdBinary,
    string $cosePublicKeyBinary,
    bool $userVerified = true,
): array {
    $rpIdHash = hash('sha256', $rpId, true);
    $flags = AuthenticatorData::FLAG_UP | AuthenticatorData::FLAG_AT | AuthenticatorData::FLAG_BE;
    if ($userVerified) {
        $flags |= AuthenticatorData::FLAG_UV;
    }

    $aaguid = (string) hex2bin('0102030405060708090a0b0c0d0e0f10');
    $credIdLength = pack('n', strlen($credentialIdBinary));
    $authData = $rpIdHash.chr($flags).pack('N', 0).$aaguid.$credIdLength.$credentialIdBinary.$cosePublicKeyBinary;

    $attestationMap = MapObject::create()
        ->add(TextStringObject::create('fmt'), TextStringObject::create('none'))
        ->add(TextStringObject::create('attStmt'), MapObject::create())
        ->add(TextStringObject::create('authData'), ByteStringObject::create($authData));

    $encodedId = Base64UrlSafe::encodeUnpadded($credentialIdBinary);
    $clientDataJson = json_encode([
        'type' => 'webauthn.create',
        'challenge' => $challenge,
        'origin' => $origin,
    ], JSON_THROW_ON_ERROR);

    return [
        'id' => $encodedId,
        'rawId' => $encodedId,
        'type' => 'public-key',
        'response' => [
            'clientDataJSON' => Base64UrlSafe::encodeUnpadded($clientDataJson),
            'attestationObject' => Base64UrlSafe::encodeUnpadded((string) $attestationMap),
            'transports' => ['internal', 'hybrid'],
        ],
    ];
}

/**
 * Constrói uma asserção WebAuthn assinada com chave privada ES256 real.
 *
 * @return array<string, mixed>
 */
function buildAssertionPayload(
    string $rpId,
    string $origin,
    string $challenge,
    string $credentialIdEncoded,
    OpenSSLAsymmetricKey $privateKey,
    int $signCount = 1,
    bool $userVerified = true,
    ?string $userHandle = null,
    bool $tamperSignature = false,
): array {
    $clientDataJson = json_encode([
        'type' => 'webauthn.get',
        'challenge' => $challenge,
        'origin' => $origin,
    ], JSON_THROW_ON_ERROR);

    $flags = AuthenticatorData::FLAG_UP;
    if ($userVerified) {
        $flags |= AuthenticatorData::FLAG_UV;
    }

    $authData = hash('sha256', $rpId, true).chr($flags).pack('N', $signCount);
    $dataToSign = $authData.hash('sha256', $clientDataJson, true);

    $rawSignature = '';
    openssl_sign($dataToSign, $rawSignature, $privateKey, OPENSSL_ALGO_SHA256);

    if ($tamperSignature) {
        $rawSignature[10] = chr(ord($rawSignature[10]) ^ 0xFF);
    }

    return [
        'id' => $credentialIdEncoded,
        'rawId' => $credentialIdEncoded,
        'type' => 'public-key',
        'response' => [
            'clientDataJSON' => Base64UrlSafe::encodeUnpadded($clientDataJson),
            'authenticatorData' => Base64UrlSafe::encodeUnpadded($authData),
            'signature' => Base64UrlSafe::encodeUnpadded($rawSignature),
            'userHandle' => $userHandle !== null ? Base64UrlSafe::encodeUnpadded($userHandle) : null,
        ],
    ];
}

beforeEach(function (): void {
    config([
        'app.url' => 'https://painel.cbngo.org.br',
        'app.name' => 'CBN-GO',
        'webauthn.rp_id' => 'cbngo.org.br',
        'webauthn.rp_name' => 'CBN-GO',
        'webauthn.allowed_origins' => [
            'https://app.cbngo.org.br',
            'http://localhost:5173',
            'android:apk-key-hash:testAndroidHash123',
        ],
    ]);
});

test('POST /api/auth/passkeys/register/options enforces auth, active status, current password, and returns WebAuthn creation options', function (): void {
    postJson('/api/auth/passkeys/register/options', ['password' => 'Senha123!'])
        ->assertUnauthorized();

    $inactive = User::factory()->create([
        'password' => 'Senha123!',
        'is_active' => false,
    ]);
    withToken($inactive->createToken('web')->plainTextToken)
        ->postJson('/api/auth/passkeys/register/options', ['password' => 'Senha123!'])
        ->assertForbidden()
        ->assertJsonPath('code', 'account_inactive');

    Auth::forgetGuards();

    $user = User::factory()->create([
        'email' => null,
        'cpf' => '52998224725',
        'name' => 'Ministro Sem Email',
        'password' => 'SenhaValida123!',
        'is_active' => true,
    ]);
    Passkey::factory()->create([
        'user_id' => $user->id,
        'credential_id' => 'existing-passkey-1',
    ]);
    $token = $user->createToken('web')->plainTextToken;

    withToken($token)
        ->postJson('/api/auth/passkeys/register/options', ['password' => 'SenhaErrada'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['password']);

    Auth::forgetGuards();

    withToken($token)
        ->postJson('/api/auth/passkeys/register/options', ['password' => 'SenhaValida123!'])
        ->assertOk()
        ->assertJsonPath('options.rp.id', 'cbngo.org.br')
        ->assertJsonPath('options.rp.name', 'CBN-GO')
        ->assertJsonPath('options.user.name', '52998224725')
        ->assertJsonPath('options.user.displayName', 'Ministro Sem Email')
        ->assertJsonPath('options.authenticatorSelection.userVerification', 'required')
        ->assertJsonPath('options.excludeCredentials.0.id', 'existing-passkey-1');
});

test('POST /api/auth/passkeys/register/verify saves a passkey from an allowed SPA origin and rejects replay or invalid origin', function (): void {
    $user = User::factory()->create([
        'email' => 'pastor@cbngo.org.br',
        'password' => 'SenhaValida123!',
        'is_active' => true,
    ]);
    $token = $user->createToken('web')->plainTextToken;

    $optionsResponse = withToken($token)
        ->postJson('/api/auth/passkeys/register/options', ['password' => 'SenhaValida123!'])
        ->assertOk();

    $challenge = (string) $optionsResponse->json('options.challenge');
    $material = generateEs256PasskeyMaterial();
    $credIdBinary = random_bytes(32);
    $payload = buildRegistrationPayload(
        rpId: 'cbngo.org.br',
        origin: 'https://app.cbngo.org.br',
        challenge: $challenge,
        credentialIdBinary: $credIdBinary,
        cosePublicKeyBinary: $material['cosePublicKey'],
    );

    Auth::forgetGuards();

    withToken($token)
        ->postJson('/api/auth/passkeys/register/verify', [
            'name' => 'Chrome Desktop',
            'credential' => $payload,
        ])
        ->assertCreated()
        ->assertJsonPath('passkey.name', 'Chrome Desktop')
        ->assertJsonPath('passkey.credential_id', Base64UrlSafe::encodeUnpadded($credIdBinary))
        ->assertJsonPath('passkey.backup_eligible', true);

    expect(Passkey::query()->where('user_id', $user->id)->count())->toBe(1);

    // Replay of same challenge must fail
    Auth::forgetGuards();
    withToken($token)
        ->postJson('/api/auth/passkeys/register/verify', [
            'name' => 'Replay Attempt',
            'credential' => $payload,
        ])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'webauthn_error');

    // Unauthorized origin must fail
    Auth::forgetGuards();
    $options2 = withToken($token)
        ->postJson('/api/auth/passkeys/register/options', ['password' => 'SenhaValida123!'])
        ->assertOk();

    $badOriginPayload = buildRegistrationPayload(
        rpId: 'cbngo.org.br',
        origin: 'https://phishing.example.com',
        challenge: (string) $options2->json('options.challenge'),
        credentialIdBinary: random_bytes(32),
        cosePublicKeyBinary: $material['cosePublicKey'],
    );

    Auth::forgetGuards();
    withToken($token)
        ->postJson('/api/auth/passkeys/register/verify', [
            'name' => 'Evil Origin',
            'credential' => $badOriginPayload,
        ])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'webauthn_error');
});

test('POST /api/auth/passkeys/login/options supports identifier, discoverable flow, and prevents account enumeration', function (): void {
    $user = User::factory()->create([
        'email' => 'tesouraria@cbngo.org.br',
        'cpf' => '52998224725',
        'is_active' => true,
    ]);
    Passkey::factory()->create([
        'user_id' => $user->id,
        'credential_id' => 'cred-juban-1',
        'transports' => ['internal'],
    ]);

    postJson('/api/auth/passkeys/login/options', ['identifier' => 'tesouraria@cbngo.org.br'])
        ->assertOk()
        ->assertJsonPath('options.rpId', 'cbngo.org.br')
        ->assertJsonPath('options.userVerification', 'required')
        ->assertJsonPath('options.allowCredentials.0.id', 'cred-juban-1')
        ->assertJsonStructure(['ceremony_id', 'options' => ['challenge', 'rpId', 'allowCredentials']]);

    postJson('/api/auth/passkeys/login/options', ['identifier' => '529.982.247-25'])
        ->assertOk()
        ->assertJsonPath('options.allowCredentials.0.id', 'cred-juban-1');

    // Unknown identifier returns empty allowCredentials without revealing existence
    postJson('/api/auth/passkeys/login/options', ['identifier' => 'naoexiste@cbngo.org.br'])
        ->assertOk()
        ->assertJsonPath('options.allowCredentials', []);

    // Discoverable (no identifier)
    postJson('/api/auth/passkeys/login/options', [])
        ->assertOk()
        ->assertJsonPath('options.allowCredentials', []);
});

test('full passkey login ceremony authenticates user, updates sign_count/last_used_at, and issues working Sanctum token for web and mobile origins', function (): void {
    $user = User::factory()->create([
        'name' => 'Pr. Carlos',
        'email' => 'carlos@cbngo.org.br',
        'role' => UserRole::MINISTER,
        'is_active' => true,
    ]);
    $material = generateEs256PasskeyMaterial();
    $credentialId = Base64UrlSafe::encodeUnpadded(random_bytes(32));

    $passkey = Passkey::factory()->create([
        'user_id' => $user->id,
        'credential_id' => $credentialId,
        'public_key' => $material['cosePublicKeyBase64Url'],
        'sign_count' => 0,
        'last_used_at' => null,
    ]);

    // 1) Web SPA login with identifier
    $optionsRes = postJson('/api/auth/passkeys/login/options', [
        'identifier' => 'carlos@cbngo.org.br',
    ])->assertOk();

    $assertion = buildAssertionPayload(
        rpId: 'cbngo.org.br',
        origin: 'https://app.cbngo.org.br',
        challenge: (string) $optionsRes->json('options.challenge'),
        credentialIdEncoded: $credentialId,
        privateKey: $material['privateKey'],
        signCount: 5,
        userHandle: (string) $user->id,
    );

    $verifyRes = postJson('/api/auth/passkeys/login/verify', [
        'ceremony_id' => $optionsRes->json('ceremony_id'),
        'device_name' => 'web-passkey',
        'credential' => $assertion,
    ])->assertOk()
        ->assertJsonPath('token_type', 'Bearer')
        ->assertJsonPath('user.id', $user->id)
        ->assertJsonPath('roles', ['minister'])
        ->assertJsonPath('abilities', ['module:igrejas', 'panel:ormiban', 'strategy:view']);

    $token = (string) $verifyRes->json('token');
    expect($token)->not->toBeEmpty();

    $passkey->refresh();
    expect($passkey->sign_count)->toBe(5);
    expect($passkey->last_used_at)->not->toBeNull();

    withToken($token)->getJson('/api/me')->assertOk()->assertJsonPath('user.id', $user->id);

    // 2) Discoverable login from Android origin (sign_count = 0 synced passkey allowed)
    Auth::forgetGuards();
    $mobileOptions = postJson('/api/auth/passkeys/login/options', [])->assertOk();
    $mobileAssertion = buildAssertionPayload(
        rpId: 'cbngo.org.br',
        origin: 'android:apk-key-hash:testAndroidHash123',
        challenge: (string) $mobileOptions->json('options.challenge'),
        credentialIdEncoded: $credentialId,
        privateKey: $material['privateKey'],
        signCount: 0,
        userHandle: (string) $user->id,
    );

    postJson('/api/auth/passkeys/login/verify', [
        'ceremony_id' => $mobileOptions->json('ceremony_id'),
        'device_name' => 'android-passkey',
        'credential' => $mobileAssertion,
    ])->assertOk()
        ->assertJsonPath('user.id', $user->id);

    expect(PersonalAccessToken::query()->count())->toBe(2);
});

test('POST /api/auth/passkeys/login/verify rejects replay, tampered signature, bad origin, bad rpId, missing UV, sign_count regression, and wrong user', function (): void {
    $user = User::factory()->create(['email' => 'alice@cbngo.org.br', 'is_active' => true]);
    $otherUser = User::factory()->create(['email' => 'bob@cbngo.org.br', 'is_active' => true]);
    $material = generateEs256PasskeyMaterial();
    $credentialId = Base64UrlSafe::encodeUnpadded(random_bytes(32));

    Passkey::factory()->create([
        'user_id' => $user->id,
        'credential_id' => $credentialId,
        'public_key' => $material['cosePublicKeyBase64Url'],
        'sign_count' => 10,
    ]);

    // 1. Tampered signature (also consumes ceremony_id)
    $opt1 = postJson('/api/auth/passkeys/login/options', ['identifier' => 'alice@cbngo.org.br'])->assertOk();
    $tampered = buildAssertionPayload('cbngo.org.br', 'https://app.cbngo.org.br', (string) $opt1->json('options.challenge'), $credentialId, $material['privateKey'], signCount: 11, tamperSignature: true);
    postJson('/api/auth/passkeys/login/verify', ['ceremony_id' => $opt1->json('ceremony_id'), 'credential' => $tampered])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'webauthn_error');

    // Replay of consumed ceremony_id even with valid signature must fail
    $validLate = buildAssertionPayload('cbngo.org.br', 'https://app.cbngo.org.br', (string) $opt1->json('options.challenge'), $credentialId, $material['privateKey'], signCount: 11);
    postJson('/api/auth/passkeys/login/verify', ['ceremony_id' => $opt1->json('ceremony_id'), 'credential' => $validLate])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'webauthn_error');

    // 2. Unauthorized origin
    $opt2 = postJson('/api/auth/passkeys/login/options', [])->assertOk();
    $badOrigin = buildAssertionPayload('cbngo.org.br', 'https://evil.example.com', (string) $opt2->json('options.challenge'), $credentialId, $material['privateKey'], signCount: 11);
    postJson('/api/auth/passkeys/login/verify', ['ceremony_id' => $opt2->json('ceremony_id'), 'credential' => $badOrigin])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'webauthn_error');

    // 3. Mismatched rpId
    $opt3 = postJson('/api/auth/passkeys/login/options', [])->assertOk();
    $badRp = buildAssertionPayload('other-domain.org', 'https://app.cbngo.org.br', (string) $opt3->json('options.challenge'), $credentialId, $material['privateKey'], signCount: 11);
    postJson('/api/auth/passkeys/login/verify', ['ceremony_id' => $opt3->json('ceremony_id'), 'credential' => $badRp])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'webauthn_error');

    // 4. Missing UV flag
    $opt4 = postJson('/api/auth/passkeys/login/options', [])->assertOk();
    $noUv = buildAssertionPayload('cbngo.org.br', 'https://app.cbngo.org.br', (string) $opt4->json('options.challenge'), $credentialId, $material['privateKey'], signCount: 11, userVerified: false);
    postJson('/api/auth/passkeys/login/verify', ['ceremony_id' => $opt4->json('ceremony_id'), 'credential' => $noUv])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'webauthn_error');

    // 5. sign_count regression (possible cloned authenticator: 10 -> 9)
    $opt5 = postJson('/api/auth/passkeys/login/options', [])->assertOk();
    $regressed = buildAssertionPayload('cbngo.org.br', 'https://app.cbngo.org.br', (string) $opt5->json('options.challenge'), $credentialId, $material['privateKey'], signCount: 9);
    postJson('/api/auth/passkeys/login/verify', ['ceremony_id' => $opt5->json('ceremony_id'), 'credential' => $regressed])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'webauthn_error');

    // 6. Ceremony bound to Bob, assertion using Alice's passkey
    $opt6 = postJson('/api/auth/passkeys/login/options', ['identifier' => $otherUser->email])->assertOk();
    $wrongUser = buildAssertionPayload('cbngo.org.br', 'https://app.cbngo.org.br', (string) $opt6->json('options.challenge'), $credentialId, $material['privateKey'], signCount: 11);
    postJson('/api/auth/passkeys/login/verify', ['ceremony_id' => $opt6->json('ceremony_id'), 'credential' => $wrongUser])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'webauthn_error');

    expect(PersonalAccessToken::query()->count())->toBe(0);
});

test('POST /api/auth/passkeys/login/verify returns 403 account_inactive for inactive user without issuing token', function (): void {
    $user = User::factory()->create([
        'email' => 'desativado@cbngo.org.br',
        'is_active' => false,
    ]);
    $material = generateEs256PasskeyMaterial();
    $credentialId = Base64UrlSafe::encodeUnpadded(random_bytes(32));

    $passkey = Passkey::factory()->create([
        'user_id' => $user->id,
        'credential_id' => $credentialId,
        'public_key' => $material['cosePublicKeyBase64Url'],
        'last_used_at' => null,
    ]);

    $opt = postJson('/api/auth/passkeys/login/options', [])->assertOk();
    $assertion = buildAssertionPayload('cbngo.org.br', 'https://app.cbngo.org.br', (string) $opt->json('options.challenge'), $credentialId, $material['privateKey'], signCount: 1);

    postJson('/api/auth/passkeys/login/verify', [
        'ceremony_id' => $opt->json('ceremony_id'),
        'credential' => $assertion,
    ])->assertForbidden()
        ->assertJsonPath('code', 'account_inactive');

    expect(PersonalAccessToken::query()->count())->toBe(0);
    expect($passkey->fresh()?->last_used_at)->toBeNull();
});

test('passkey login endpoints enforce rate limiting', function (): void {
    for ($i = 0; $i < 20; $i++) {
        postJson('/api/auth/passkeys/login/options', [])->assertOk();
    }

    postJson('/api/auth/passkeys/login/options', [])
        ->assertTooManyRequests()
        ->assertHeader('Retry-After');
});
