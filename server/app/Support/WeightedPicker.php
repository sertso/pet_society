<?php

namespace App\Support;

use InvalidArgumentException;

class WeightedPicker
{
    public function __construct(private RandomSource $random) {}

    /**
     * @param  array<string|int, float>  $weights  key => weight (>= 0)
     */
    public function pick(array $weights): string|int
    {
        $total = array_sum($weights);
        if ($total <= 0) {
            throw new InvalidArgumentException('No positive weights to pick from.');
        }
        $roll = $this->random->float() * $total;
        foreach ($weights as $key => $w) {
            if ($roll < $w) {
                return $key;
            }
            $roll -= $w;
        }

        return array_key_last($weights);
    }
}
