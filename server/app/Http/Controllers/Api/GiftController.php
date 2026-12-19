<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\MorningGift;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GiftController extends Controller
{
    public function claim(Request $request, MorningGift $gift): JsonResponse
    {
        $gifts = $gift->claim($request->user());

        return response()->json(['gifts' => $gifts, 'gold' => $request->user()->wallet()->first()->gold]);
    }
}
