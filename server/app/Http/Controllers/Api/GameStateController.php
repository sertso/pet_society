<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\VisitResource;
use App\Models\Cat;
use App\Models\Item;
use App\Services\VisitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GameStateController extends Controller
{
    public function show(Request $request, VisitService $visits): JsonResponse
    {
        $user = $request->user();
        $user->forceFill(['last_login_at' => now()])->save();
        $visit = $visits->current($user);

        return response()->json([
            'wallet' => ['gold' => $user->wallet->gold, 'paid' => $user->wallet->paid],
            'inventory' => $user->inventory()->where('count', '>', 0)->with('item:id,slug')->get()
                ->map(fn ($r) => ['item' => $r->item->slug, 'count' => $r->count])->values(),
            'yard' => $user->yardSlots()->with('item:id,slug')->get()
                ->map(fn ($s) => ['id' => $s->id, 'item' => $s->item->slug, 'x' => $s->x, 'y' => $s->y])->values(),
            'cats' => $user->playerCats()->with('cat:id,slug')->get()
                ->map(fn ($pc) => ['cat' => $pc->cat->slug, 'bonding' => $pc->bonding, 'status' => $pc->status, 'name' => $pc->name])->values(),
            'visit' => $visit ? new VisitResource($visit->load('cat')) : null,
            'catalog' => [
                'items' => Item::all(['slug', 'name', 'type', 'tier', 'gold_price']),
                'cats' => Cat::all(['slug', 'name', 'rarity']),
            ],
        ]);
    }
}
