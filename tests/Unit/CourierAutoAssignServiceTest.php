<?php

use App\Models\Order;
use App\Services\CourierAutoAssignService;
use Tests\TestCase;

uses(TestCase::class);

test('auto assign skips non delivery orders', function () {
    $service = app(CourierAutoAssignService::class);

    $order = new Order([
        'delivery_type' => 'pickup',
        'courier_id' => null,
    ]);

    expect($service->autoAssign($order))->toBeFalse();
});

test('auto assign skips when order already has courier', function () {
    $service = app(CourierAutoAssignService::class);

    $order = new Order([
        'delivery_type' => 'delivery',
        'courier_id' => 123,
    ]);

    expect($service->autoAssign($order))->toBeFalse();
});
