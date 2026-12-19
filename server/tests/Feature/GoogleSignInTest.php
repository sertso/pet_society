<?php

use App\Models\User;
use App\Support\Auth\GoogleJwksVerifier;
use App\Support\Auth\GoogleTokenVerifier;
use Database\Seeders\CatalogSeeder;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->seed(CatalogSeeder::class);
    // Fake verifier: "good:<sub>" is a valid token for Google account <sub>.
    app()->instance(GoogleTokenVerifier::class, new class implements GoogleTokenVerifier
    {
        public function verify(string $idToken): ?string
        {
            return str_starts_with($idToken, 'good:') ? substr($idToken, 5) : null;
        }
    });
});

it('creates an account on first Google sign-in and returns it on the next device', function () {
    $first = $this->postJson('/api/v1/auth/google', ['id_token' => 'good:abc'])->assertCreated()->assertJsonPath('created', true);
    $again = $this->postJson('/api/v1/auth/google', ['id_token' => 'good:abc'])->assertOk()->assertJsonPath('created', false);
    expect($again->json('user_id'))->toBe($first->json('user_id'));
    $user = User::find($first->json('user_id'));
    expect($user->auth_provider)->toBe('google')->and($user->wallet->gold)->toBe(50)->and($user->email)->toBeNull();
});

it('links a guest to Google so the yard survives a new phone', function () {
    $guest = $this->postJson('/api/v1/auth/guest')->assertCreated();
    $this->withToken($guest->json('token'))->postJson('/api/v1/auth/google/link', ['id_token' => 'good:xyz'])->assertOk();
    app('auth')->forgetGuards();
    $this->postJson('/api/v1/auth/google', ['id_token' => 'good:xyz'])->assertOk()->assertJsonPath('user_id', $guest->json('user_id'));
});

it('refuses bad tokens and Google accounts that already have a yard', function () {
    $this->postJson('/api/v1/auth/google', ['id_token' => 'forged'])->assertStatus(422)->assertJsonPath('error', 'invalid_google_token');
    $this->postJson('/api/v1/auth/google', ['id_token' => 'good:taken'])->assertCreated();
    app('auth')->forgetGuards();
    $guest = $this->postJson('/api/v1/auth/guest')->assertCreated();
    $this->withToken($guest->json('token'))->postJson('/api/v1/auth/google/link', ['id_token' => 'good:taken'])
        ->assertStatus(422)->assertJsonPath('error', 'google_account_in_use');
    $this->withToken($guest->json('token'))->postJson('/api/v1/auth/google/link', ['id_token' => 'good:other'])->assertOk();
    $this->withToken($guest->json('token'))->postJson('/api/v1/auth/google/link', ['id_token' => 'good:third'])
        ->assertStatus(422)->assertJsonPath('error', 'already_linked');
});

it('verifies real signatures, audience and issuer against Google keys', function () {
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key, $pem);
    $d = openssl_pkey_get_details($key)['rsa'];
    $b64 = fn ($v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
    Http::fake(['www.googleapis.com/*' => Http::response(['keys' => [[
        'kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', 'kid' => 'k1', 'n' => $b64($d['n']), 'e' => $b64($d['e']),
    ]]], 200, ['Cache-Control' => 'public, max-age=100'])]);
    config(['services.google.client_ids' => ['web-client', 'android-client']]);

    $token = fn (array $c) => JWT::encode($c + ['iat' => time(), 'exp' => time() + 600], $pem, 'RS256', 'k1');
    $v = new GoogleJwksVerifier;
    expect($v->verify($token(['iss' => 'https://accounts.google.com', 'aud' => 'android-client', 'sub' => '42'])))->toBe('42')
        ->and($v->verify($token(['iss' => 'https://accounts.google.com', 'aud' => 'someone-else', 'sub' => '42'])))->toBeNull()
        ->and($v->verify($token(['iss' => 'https://evil.example', 'aud' => 'web-client', 'sub' => '42'])))->toBeNull()
        ->and($v->verify(JWT::encode(['iss' => 'accounts.google.com', 'aud' => 'web-client', 'sub' => '1', 'exp' => time() - 3600], $pem, 'RS256', 'k1')))->toBeNull()
        ->and($v->verify('not.a.jwt'))->toBeNull();

    config(['services.google.client_ids' => []]);
    expect($v->verify($token(['iss' => 'accounts.google.com', 'aud' => 'web-client', 'sub' => '42'])))->toBeNull();
});
