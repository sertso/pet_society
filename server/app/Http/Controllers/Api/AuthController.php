<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\GameRuleException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\PlayerSetup;
use App\Support\Auth\GoogleTokenVerifier;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AuthController extends Controller
{
    public function guest(Request $request, PlayerSetup $setup): JsonResponse
    {
        $data = $request->validate(['locale' => ['nullable', 'string', 'max:10']]);
        $user = $setup->createGuest($data['locale'] ?? 'en');

        return response()->json([
            'token' => $user->createToken('device')->plainTextToken,
            'user_id' => $user->id,
        ], 201);
    }

    /** Sign in with Google on a new device: the existing account, or a fresh one. */
    public function google(Request $request, PlayerSetup $setup, GoogleTokenVerifier $google): JsonResponse
    {
        $data = $request->validate([
            'id_token' => ['required', 'string', 'max:4096'],
            'locale' => ['nullable', 'string', 'max:10'],
        ]);
        $sub = $this->sub($google, $data['id_token']);
        $user = User::where('google_sub', $sub)->first();
        $created = false;
        if (! $user) {
            try {
                $user = $setup->createGuest($data['locale'] ?? 'en', $sub);
                $created = true;
            } catch (UniqueConstraintViolationException) {
                $user = User::where('google_sub', $sub)->firstOrFail(); // parallel first sign-in
            }
        }

        return response()->json([
            'token' => $user->createToken('device')->plainTextToken,
            'user_id' => $user->id,
            'created' => $created,
        ], $created ? 201 : 200);
    }

    /** Keep a guest's progress by linking it to a Google account. */
    public function linkGoogle(Request $request, GoogleTokenVerifier $google): JsonResponse
    {
        $data = $request->validate(['id_token' => ['required', 'string', 'max:4096']]);
        $sub = $this->sub($google, $data['id_token']);
        $user = $request->user();
        if ($user->google_sub === $sub) {
            return response()->json(['linked' => true]);
        }
        if ($user->google_sub !== null) {
            throw new GameRuleException('already_linked', 'This game is already linked to another Google account.');
        }
        if (User::where('google_sub', $sub)->exists()) {
            throw new GameRuleException('google_account_in_use', 'That Google account already has a Porchlings yard. Sign in with it instead.');
        }
        try {
            $user->forceFill(['google_sub' => $sub, 'auth_provider' => 'google'])->save();
        } catch (UniqueConstraintViolationException) {
            throw new GameRuleException('google_account_in_use', 'That Google account already has a Porchlings yard. Sign in with it instead.');
        }

        return response()->json(['linked' => true]);
    }

    /** Signs this device out (revokes only the current token). */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * Deletes the account and all its game data. Game tables cascade from users;
     * Sanctum tokens are polymorphic (no foreign key), so they are deleted explicitly.
     */
    public function deleteAccount(Request $request): JsonResponse
    {
        $request->validate(['confirm' => ['required', 'in:DELETE']]);
        $user = $request->user();
        DB::transaction(function () use ($user) {
            $user->tokens()->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->delete();
        });

        return response()->json(['deleted' => true]);
    }

    private function sub(GoogleTokenVerifier $google, string $idToken): string
    {
        $sub = $google->verify($idToken);
        if ($sub === null) {
            throw new GameRuleException('invalid_google_token', 'Google sign-in failed. Please try again.');
        }

        return $sub;
    }
}
