<?php

namespace App\Support;

/** Server-side randomness. Bound in the container so tests can script outcomes. */
interface RandomSource
{
    /** Inclusive integer in [min, max]. */
    public function int(int $min, int $max): int;

    /** Float in [0, 1). */
    public function float(): float;
}
