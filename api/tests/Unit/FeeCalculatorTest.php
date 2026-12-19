<?php

use App\Services\FeeCalculator;

it('calculates fees', function (array $rule, int $price, int $qty, int $total, int $buyer, int $org) {
    $f = FeeCalculator::calculate($rule, $price, $qty);
    expect([$f->totalFee, $f->buyerFee, $f->organizerFee])->toBe([$total, $buyer, $org]);
})->with([
    'no rule' => [['type' => 'percent', 'value' => 0, 'payer' => 'buyer'], 150000, 2, 0, 0, 0],
    '5% buyer, whole taka' => [['type' => 'percent', 'value' => 500, 'payer' => 'buyer'], 150000, 2, 15000, 15000, 0],
    '2.5% buyer rounds half up' => [['type' => 'percent', 'value' => 250, 'payer' => 'buyer'], 10100, 1, 300, 300, 0], // 252.5 paisa -> 300
    '2.5% buyer rounds down' => [['type' => 'percent', 'value' => 250, 'payer' => 'buyer'], 9900, 1, 200, 200, 0],     // 247.5 -> 200
    'exact half taka goes up' => [['type' => 'percent', 'value' => 100, 'payer' => 'buyer'], 5000, 1, 100, 100, 0],    // 50 paisa -> 100
    'organizer pays' => [['type' => 'percent', 'value' => 500, 'payer' => 'organizer'], 150000, 2, 15000, 0, 15000],
    'split 50/50' => [['type' => 'percent', 'value' => 500, 'payer' => 'split', 'split_buyer_percent' => 50], 150000, 2, 15000, 7500 + 0, 7500],
    'split 30% buyer rounds' => [['type' => 'percent', 'value' => 500, 'payer' => 'split', 'split_buyer_percent' => 30], 99900, 1, 4995, 1500, 3495],
    'flat per ticket' => [['type' => 'flat_per_ticket', 'value' => 2000, 'payer' => 'buyer'], 50000, 3, 6000, 6000, 0],
    'min clamp' => [['type' => 'percent', 'value' => 100, 'payer' => 'buyer', 'min_fee_paisa' => 2000], 10000, 1, 2000, 2000, 0],
    'max clamp' => [['type' => 'percent', 'value' => 1000, 'payer' => 'buyer', 'max_fee_paisa' => 50000], 1000000, 1, 50000, 50000, 0],
    'flat per event is invoiced, not per order' => [['type' => 'flat_per_event', 'value' => 500000, 'payer' => 'organizer'], 50000, 3, 0, 0, 0],
    'null rule' => [[], 50000, 1, 0, 0, 0],
]);

it('rounds half-up to whole taka', function () {
    expect(FeeCalculator::roundHalfUpTaka(149))->toBe(100)
        ->and(FeeCalculator::roundHalfUpTaka(150))->toBe(200)
        ->and(FeeCalculator::roundHalfUpTaka(0))->toBe(0);
});
