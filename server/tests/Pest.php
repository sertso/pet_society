<?php

use App\Support\RandomSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature', 'Unit');

/** Scripted randomness: floats and ints are returned in order. */
class FakeRandom implements RandomSource
{
    public function __construct(public array $floats = [], public array $ints = []) {}

    public function int(int $min, int $max): int
    {
        $v = array_shift($this->ints) ?? $min;

        return max($min, min($max, $v));
    }

    public function float(): float
    {
        return array_shift($this->floats) ?? 0.0;
    }
}

function fakeRandom(array $floats = [], array $ints = []): FakeRandom
{
    $r = new FakeRandom($floats, $ints);
    app()->instance(RandomSource::class, $r);

    return $r;
}
