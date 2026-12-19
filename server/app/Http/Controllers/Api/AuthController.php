<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PlayerSetup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
}
