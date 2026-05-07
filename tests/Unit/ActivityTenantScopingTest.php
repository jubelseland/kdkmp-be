<?php

use App\Models\Activity;
use App\Models\Cooperative;
use Spatie\Activitylog\Models\Activity as SpatieActivity;
use Tests\TestCase;

uses(TestCase::class);

test('activity model menggunakan custom model app', function () {
    expect(config('activitylog.activity_model'))->toBe(Activity::class);
});

test('activity model extends spatie activity model', function () {
    expect(is_subclass_of(Activity::class, SpatieActivity::class))->toBeTrue();
});

test('activity memiliki relasi cooperative untuk tenancy filament', function () {
    $relation = (new Activity)->cooperative();

    expect($relation->getRelated()::class)->toBe(Cooperative::class);
});
