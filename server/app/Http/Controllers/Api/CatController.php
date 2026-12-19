<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CatCare;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CatController extends Controller
{
    public function release(Request $request, string $cat, CatCare $care): JsonResponse
    {
        $data = $request->validate(['for' => ['sometimes', 'nullable', 'string', 'max:64']]);

        return response()->json($care->release($request->user(), $cat, $data['for'] ?? null));
    }

    public function pet(Request $request, string $cat, CatCare $care): JsonResponse
    {
        return response()->json($care->pet($request->user(), $cat));
    }

    public function update(Request $request, string $cat, CatCare $care): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:'.(int) config('porchlings.names.max') * 4], // filter enforces the real limit
            'bed' => ['sometimes', 'nullable', 'string', 'max:64'],
            'head' => ['sometimes', 'nullable', 'string', 'max:64'],
            'neck' => ['sometimes', 'nullable', 'string', 'max:64'],
        ]);
        $user = $request->user();
        DB::transaction(function () use ($data, $care, $user, $cat) {
            if (array_key_exists('name', $data)) {
                $care->rename($user, $cat, $data['name']);
            }
            if (array_key_exists('bed', $data)) {
                $care->setBed($user, $cat, $data['bed']);
            }
            foreach (array_keys(CatCare::SLOTS) as $slot) {
                if (array_key_exists($slot, $data)) {
                    $care->wear($user, $cat, $slot, $data[$slot]);
                }
            }
        });
        $pc = $care->bonded($user, $cat)->load(['bed', 'head', 'neck']);

        return response()->json(['cat' => $cat, 'name' => $pc->name, 'bed' => $pc->bed?->slug, 'head' => $pc->head?->slug,
            'neck' => $pc->neck?->slug, 'bonding' => $pc->bonding]);
    }
}
