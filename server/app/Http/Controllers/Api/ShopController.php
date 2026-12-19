<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Services\Shop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShopController extends Controller
{
    public function buy(Request $request, Shop $shop): JsonResponse
    {
        $data = $request->validate([
            'item' => ['required', 'string', 'exists:items,slug'],
            'quantity' => ['sometimes', 'integer', 'between:1,99'],
        ]);
        $shop->buyWithGold($request->user(), Item::where('slug', $data['item'])->firstOrFail(), $data['quantity'] ?? 1);

        return response()->json(['gold' => $request->user()->wallet()->value('gold')]);
    }
}
