<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VisitResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'cat' => $this->cat->slug,
            'rarity' => $this->cat->rarity,
            'status' => $this->status,
            'bowl' => (int) $this->bowl,
            'bonding_change' => $this->bonding_change,
            'gold_left' => $this->status === 'fed' ? $this->gold_left : null,
        ];
    }
}
