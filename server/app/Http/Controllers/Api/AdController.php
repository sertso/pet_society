<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AdReward;
use App\Services\AdRewards;
use App\Support\Ads\AdMobSsv;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class AdController extends Controller
{
    /** Player tapped "watch". The client passes `id` (custom data) and `user_id` to AdMob's SSV options. */
    public function start(Request $request, AdRewards $ads): JsonResponse
    {
        $data = $request->validate([
            'placement' => ['required', 'string', Rule::in(AdRewards::PLACEMENTS)],
            'visit_id' => ['required_if:placement,visit_double', 'integer'],
        ]);
        $ad = $ads->start($request->user(), $data['placement'], isset($data['visit_id']) ? (int) $data['visit_id'] : null);

        return response()->json(['id' => $ad->id, 'user_id' => (string) $request->user()->id, 'fake' => $ads->fake()]);
    }

    /** The client polls this after the ad closes until the SSV callback has granted (or refused) it. */
    public function show(Request $request, AdRewards $ads, string $id): JsonResponse
    {
        $ad = AdReward::whereKey($id)->where('user_id', $request->user()->id)->firstOrFail();

        return $this->result($request, $ad, $ads);
    }

    /** Test servers only (ADS_FAKE): grants without SSV, since Google's test ads never call back. */
    public function fakeComplete(Request $request, AdRewards $ads, string $id): JsonResponse
    {
        abort_unless($ads->fake(), 404);
        Log::info('ads: fake grant (ADS_FAKE)', ['user' => $request->user()->id]);
        $ad = AdReward::whereKey($id)->where('user_id', $request->user()->id)->firstOrFail();

        return $this->result($request, $ads->grant($ad, null), $ads);
    }

    /** AdMob SSV callback (GET, signed). Answers 200 for any validly signed call so AdMob stops retrying. */
    public function callback(Request $request, AdMobSsv $ssv, AdRewards $ads): Response
    {
        $params = $ssv->verify((string) $request->server('QUERY_STRING', ''));
        if ($params === null) {
            return response('bad signature', 400);
        }
        // Google signs callbacks for every AdMob app, so only our own rewarded units count.
        // Config holds full ids (ca-app-pub-<publisher>/<unit>); the callback sends only <unit>.
        $units = array_map(fn ($u) => substr((string) strrchr('/'.$u, '/'), 1), config('porchlings.ads.ad_units'));
        $unit = $params['ad_unit'] ?? '';
        if ($unit === '' || ! in_array($unit, $units, true)) {
            Log::warning('admob ssv: ad unit not ours', ['ad_unit' => $unit]);

            return response('ok');
        }
        $ad = AdReward::find($params['custom_data'] ?? '');
        $tx = $params['transaction_id'] ?? null;
        // No matching view: AdMob's console sends a test callback when the URL is saved.
        if (! $ad || (string) $ad->user_id !== ($params['user_id'] ?? '') || ! $tx || strlen($tx) > 128
            || AdReward::where('transaction_id', $tx)->where('id', '!=', $ad->id)->exists()) {
            return response('ok');
        }
        try {
            $ads->grant($ad, $tx);
        } catch (UniqueConstraintViolationException) {
            // The same transaction raced in through another view: it already counted once.
        }

        return response('ok');
    }

    private function result(Request $request, AdReward $ad, AdRewards $ads): JsonResponse
    {
        return response()->json([
            'status' => $ad->status,
            'placement' => $ad->placement,
            'reward' => $ad->status === 'granted' ? array_diff_key($ad->reward ?? [], ['ledger_id' => 1]) : null,
            'gold' => $request->user()->wallet()->first()->gold,
            'ads' => $ads->offers($request->user()->fresh()),
        ]);
    }
}
