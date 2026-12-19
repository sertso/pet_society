<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\VisitResource;
use App\Models\Item;
use App\Models\Visit;
use App\Models\YardSlot;
use App\Services\VisitService;
use App\Services\Yard;
use App\Services\YardExpansion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The client never sends amounts: only ids/slugs of things it wants to use. */
class YardController extends Controller
{
    public function tick(Request $request, VisitService $visits): JsonResponse
    {
        $active = $visits->tick($request->user())->load('cat');

        return response()->json([
            'visit' => $active->isEmpty() ? null : new VisitResource($active->first()), // clients before 2nd bowl
            'visits' => VisitResource::collection($active),
        ]);
    }

    public function feed(Request $request, VisitService $visits): JsonResponse
    {
        $data = $request->validate([
            'visit_id' => ['required', 'integer'],
            'food' => ['required', 'string', 'exists:items,slug'],
        ]);
        $visit = Visit::where('user_id', $request->user()->id)->findOrFail($data['visit_id']);
        $food = Item::where('slug', $data['food'])->firstOrFail();

        return response()->json(['visit' => new VisitResource($visits->feed($request->user(), $visit, $food)->load('cat'))]);
    }

    public function expand(Request $request, YardExpansion $expansion): JsonResponse
    {
        $data = $request->validate(['side' => ['required', 'string', 'in:'.implode(',', YardExpansion::SIDES)]]);
        $user = $expansion->expand($request->user(), $data['side']);

        return response()->json(['gold' => $user->wallet()->value('gold'), 'expansion' => $expansion->summary($user)]);
    }

    public function openSpot(Request $request, YardExpansion $expansion): JsonResponse
    {
        $user = $expansion->openSpot($request->user());

        return response()->json(['gold' => $user->wallet()->value('gold'), 'expansion' => $expansion->summary($user)]);
    }

    public function collect(Request $request, VisitService $visits): JsonResponse
    {
        $data = $request->validate(['visit_id' => ['required', 'integer']]);
        $visit = Visit::where('user_id', $request->user()->id)->findOrFail($data['visit_id']);
        $visit = $visits->collect($request->user(), $visit);

        return response()->json(['gold' => $request->user()->wallet()->value('gold'), 'collected' => $visit->gold_left]);
    }

    public function place(Request $request, Yard $yard): JsonResponse
    {
        $data = $request->validate([
            'item' => ['required', 'string', 'exists:items,slug'],
            'x' => ['required', 'integer', 'between:0,'.(config('porchlings.yard.size') - 1)],
            'y' => ['required', 'integer', 'between:0,'.(config('porchlings.yard.size') - 1)],
        ]);
        $slot = $yard->place($request->user(), Item::where('slug', $data['item'])->firstOrFail(), $data['x'], $data['y']);

        return response()->json(['slot_id' => $slot->id], 201);
    }

    public function remove(Request $request, Yard $yard): JsonResponse
    {
        $data = $request->validate(['slot_id' => ['required', 'integer']]);
        $yard->remove($request->user(), YardSlot::where('user_id', $request->user()->id)->findOrFail($data['slot_id']));

        return response()->json(['ok' => true]);
    }
}
