<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Every cat in the game: revealed ones (bonding >= album.reveal_bonding) with the player's progress, the rest as silhouettes with a toy hint. */
class AlbumController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        // Every arrival counts as a visit, fed or not.
        $seen = $user->visits()->selectRaw('cat_id, count(*) as n')->groupBy('cat_id')->pluck('n', 'cat_id');
        $mine = $user->playerCats()->get()->keyBy('cat_id');
        $reveal = (float) config('porchlings.album.reveal_bonding');
        $cats = Cat::with('favoriteItem:id,slug,name')->get()
            ->sortBy(fn (Cat $c) => [$c->tier(), $c->id])->values()
            ->map(function (Cat $c) use ($seen, $mine, $reveal) {
                $pc = $mine->get($c->id);
                // Revealed once bonding reached the threshold; residents and cats that left always count.
                $isSeen = $pc !== null && ((float) $pc->bonding >= $reveal || in_array($pc->status, ['bonded', 'left'], true));

                return [
                    'cat' => $c->slug,
                    'rarity' => $c->rarity,
                    'seen' => $isSeen,
                    'name' => $isSeen ? ($pc?->name ?? $c->name) : null,
                    'visits' => max((int) ($seen[$c->id] ?? 0), (int) ($pc?->visits_count ?? 0)),
                    'bonding' => (float) ($pc?->bonding ?? 0),
                    'reveal_at' => $reveal,
                    'status' => $pc?->status,
                    'favorite' => $c->favoriteItem?->slug,
                    'favorite_name' => $c->favoriteItem?->name,
                ];
            });

        return response()->json(['cats' => $cats, 'seen' => $cats->where('seen', true)->count(), 'total' => $cats->count()]);
    }
}
