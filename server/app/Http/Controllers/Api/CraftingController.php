<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Crafting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CraftingController extends Controller
{
    public function index(Request $request, Crafting $crafting): JsonResponse
    {
        return response()->json($crafting->overview($request->user()));
    }

    public function choose(Request $request, Crafting $crafting, string $item): JsonResponse
    {
        $crafting->choose($request->user(), $item);

        return response()->json($crafting->overview($request->user()->fresh()));
    }

    public function start(Request $request, Crafting $crafting): JsonResponse
    {
        return response()->json($crafting->start($request->user()));
    }

    public function result(Request $request, Crafting $crafting): JsonResponse
    {
        $data = $request->validate([
            'session' => ['required', 'string', 'max:40'],
            'positions' => ['required', 'array', 'max:64'],
        ]);
        $result = $crafting->finish($request->user(), $data['session'], $data['positions']);

        return response()->json($result + ['blueprints' => $crafting->overview($request->user()->fresh())]);
    }
}
