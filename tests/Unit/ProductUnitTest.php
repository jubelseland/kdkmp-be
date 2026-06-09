<?php

use App\Models\ProductUnit;
use App\Models\ProductUnitTier;
use Illuminate\Database\Eloquent\Collection;
use Tests\TestCase;

uses(TestCase::class);

// --- effectivePrice tanpa tier ---

it('returns selling_price when no member and no tier', function () {
    $unit = new ProductUnit([
        'selling_price' => 10000,
        'member_selling_price' => null,
    ]);
    $unit->setRelation('tiers', new Collection);

    expect($unit->effectivePrice(1, null))->toBe(10000.0);
});

it('returns member_selling_price when member given and no tier', function () {
    $unit = new ProductUnit([
        'selling_price' => 10000,
        'member_selling_price' => 8500,
    ]);
    $unit->setRelation('tiers', new Collection);

    expect($unit->effectivePrice(1, memberId: 99))->toBe(8500.0);
});

it('falls back to selling_price when member given but member_selling_price is null', function () {
    $unit = new ProductUnit([
        'selling_price' => 10000,
        'member_selling_price' => null,
    ]);
    $unit->setRelation('tiers', new Collection);

    expect($unit->effectivePrice(1, memberId: 99))->toBe(10000.0);
});

// --- effectivePrice dengan tier ---

it('applies tier price when qty meets min_quantity', function () {
    $unit = new ProductUnit([
        'selling_price' => 10000,
        'member_selling_price' => null,
    ]);

    $tier = new ProductUnitTier([
        'min_quantity' => 5,
        'price' => 9000,
        'member_price' => null,
    ]);
    $unit->setRelation('tiers', new Collection([$tier]));

    expect($unit->effectivePrice(qty: 5, memberId: null))->toBe(9000.0);
    expect($unit->effectivePrice(qty: 10, memberId: null))->toBe(9000.0);
});

it('does NOT apply tier when qty is below min_quantity', function () {
    $unit = new ProductUnit([
        'selling_price' => 10000,
        'member_selling_price' => null,
    ]);

    $tier = new ProductUnitTier([
        'min_quantity' => 5,
        'price' => 9000,
        'member_price' => null,
    ]);
    $unit->setRelation('tiers', new Collection([$tier]));

    expect($unit->effectivePrice(qty: 4, memberId: null))->toBe(10000.0);
});

it('applies tier member_price for member when tier matches', function () {
    $unit = new ProductUnit([
        'selling_price' => 10000,
        'member_selling_price' => 9500,
    ]);

    $tier = new ProductUnitTier([
        'min_quantity' => 5,
        'price' => 9000,
        'member_price' => 8500,
    ]);
    $unit->setRelation('tiers', new Collection([$tier]));

    expect($unit->effectivePrice(qty: 5, memberId: 1))->toBe(8500.0);
});

it('applies best (highest min_quantity) tier when multiple tiers match', function () {
    $unit = new ProductUnit([
        'selling_price' => 10000,
        'member_selling_price' => null,
    ]);

    $tier1 = new ProductUnitTier(['min_quantity' => 5, 'price' => 9000, 'member_price' => null]);
    $tier2 = new ProductUnitTier(['min_quantity' => 10, 'price' => 8000, 'member_price' => null]);
    $unit->setRelation('tiers', new Collection([$tier1, $tier2]));

    // qty 10 — tier2 berlaku (harga lebih murah, level lebih tinggi)
    expect($unit->effectivePrice(qty: 10, memberId: null))->toBe(8000.0);
    // qty 7 — tier1 berlaku
    expect($unit->effectivePrice(qty: 7, memberId: null))->toBe(9000.0);
});

it('never returns negative price', function () {
    $unit = new ProductUnit([
        'selling_price' => 0,
        'member_selling_price' => -100,
    ]);
    $unit->setRelation('tiers', new Collection);

    expect($unit->effectivePrice(1, memberId: 1))->toBe(0.0);
});
