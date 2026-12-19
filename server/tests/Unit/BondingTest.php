<?php

use App\Services\VisitService;

it('follows the food tier vs cat tier table', function (int $food, int $cat, float $expected) {
    expect(app(VisitService::class)->bondingChange($food, $cat))->toBe($expected);
})->with([
    'legendary food for common cat' => [5, 1, 3.0],
    'one tier higher' => [3, 2, 2.0],
    'equal' => [4, 4, 1.0],
    'one lower' => [3, 4, 0.0],
    'two lower' => [3, 5, 0.0],
    'three lower' => [1, 4, -1.0],
    'common food for legendary' => [1, 5, -1.0],
]);

it('triples positive changes for the first bond only', function () {
    $svc = app(VisitService::class);
    expect($svc->bondingChange(2, 2, true))->toBe(3.0)
        ->and($svc->bondingChange(1, 5, true))->toBe(-1.0);
});
