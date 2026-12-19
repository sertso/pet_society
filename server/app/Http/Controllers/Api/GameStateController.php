<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\VisitResource;
use App\Models\Cat;
use App\Models\Item;
use App\Services\AdRewards;
use App\Services\CatCare;
use App\Services\Decay;
use App\Services\MorningGift;
use App\Services\VisitService;
use App\Services\YardExpansion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GameStateController extends Controller
{
    public function show(Request $request, VisitService $visits, Decay $decay, YardExpansion $expansion, CatCare $care, MorningGift $gift, AdRewards $ads): JsonResponse
    {
        $user = $request->user();
        $decayed = $decay->apply($user);
        $care->assignFreeBeds($user);
        $user->refresh()->forceFill(['last_login_at' => now()])->save();
        $active = $visits->active($user)->load('cat');
        $warn = $decay->nextToLeave($user);

        return response()->json([
            // Shown in Settings so players can quote it in a web deletion request.
            'player' => ['id' => $user->id, 'google_linked' => $user->google_sub !== null],
            'wallet' => ['gold' => $user->wallet->gold],
            'inventory' => $user->inventory()->where('count', '>', 0)->with('item:id,slug')->get()
                ->map(fn ($r) => ['item' => $r->item->slug, 'count' => $r->count])->values(),
            'yard' => $user->yardSlots()->with('item:id,slug')->get()
                ->map(fn ($s) => ['id' => $s->id, 'item' => $s->item->slug, 'x' => $s->x, 'y' => $s->y])->values(),
            'cats' => $user->playerCats()->with(['cat:id,slug', 'bed:id,slug', 'head:id,slug', 'neck:id,slug'])->get()
                ->map(fn ($pc) => ['cat' => $pc->cat->slug, 'bonding' => $pc->bonding, 'status' => $pc->status, 'name' => $pc->name,
                    'bed' => $pc->bed?->slug, 'head' => $pc->head?->slug, 'neck' => $pc->neck?->slug])->values(),
            'sitter_tokens' => (int) $user->sitter_tokens,
            // Resident cats with a morning gift waiting (claim with POST /gifts/claim).
            'gifts_waiting' => $gift->waiting($user),
            // Since the last open: missed days, tokens used, cats that left.
            'decay' => $decayed,
            // For the local "come back within 24 h" notification; null when nobody would leave.
            'leave_warning' => $warn ? ['cat' => $warn->cat->slug, 'name' => $warn->name ?? $warn->cat->name] : null,
            'visit' => $active->isEmpty() ? null : new VisitResource($active->first()),
            'visits' => VisitResource::collection($active),
            'expansion' => $expansion->summary($user),
            // Opt-in rewarded videos left today; null while ads are switched off.
            'ads' => $ads->offers($user),
            'catalog' => [
                'items' => Item::all(['slug', 'name', 'type', 'tier', 'gold_price']),
                'cats' => Cat::all(['slug', 'name', 'rarity']),
                'food_pack' => (int) config('porchlings.food_pack'), // food gold_price is per pack
            ],
        ]);
    }
}
