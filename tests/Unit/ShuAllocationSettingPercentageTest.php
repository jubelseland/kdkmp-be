<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\ShuAllocationItem;
use App\Models\ShuAllocationSetting;
use App\Models\ShuAllocationType;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi SHU Test',
        'slug' => 'koperasi-shu-test',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $this->setting = ShuAllocationSetting::create([
        'cooperative_id' => $this->cooperative->id,
        'is_active' => true,
        'description' => 'Test',
    ]);

    $this->typeA = ShuAllocationType::create([
        'cooperative_id' => null,
        'name' => 'Alokasi A',
        'code' => 'alloc_a_'.uniqid(),
        'allocation_type' => 'wajib',
        'order' => 1,
    ]);

    $this->typeB = ShuAllocationType::create([
        'cooperative_id' => null,
        'name' => 'Alokasi B',
        'code' => 'alloc_b_'.uniqid(),
        'allocation_type' => 'wajib',
        'order' => 2,
    ]);
});

it('menghitung sisa kuota persentase dengan benar', function (): void {
    ShuAllocationItem::create([
        'shu_allocation_setting_id' => $this->setting->id,
        'shu_allocation_type_id' => $this->typeA->id,
        'is_active' => true,
        'percentage' => 60,
        'order' => 1,
    ]);

    expect($this->setting->fresh()->remainingPercentageCapacity())->toBe(40.0);
});

it('mengabaikan satu item saat menghitung sisa kuota', function (): void {
    $itemA = ShuAllocationItem::create([
        'shu_allocation_setting_id' => $this->setting->id,
        'shu_allocation_type_id' => $this->typeA->id,
        'is_active' => true,
        'percentage' => 60,
        'order' => 1,
    ]);

    ShuAllocationItem::create([
        'shu_allocation_setting_id' => $this->setting->id,
        'shu_allocation_type_id' => $this->typeB->id,
        'is_active' => true,
        'percentage' => 30,
        'order' => 2,
    ]);

    expect($this->setting->fresh()->remainingPercentageCapacity($itemA->id))->toBe(70.0);
});

it('mendeteksi tipe alokasi yang sudah dipakai pada pengaturan', function (): void {
    ShuAllocationItem::create([
        'shu_allocation_setting_id' => $this->setting->id,
        'shu_allocation_type_id' => $this->typeA->id,
        'is_active' => true,
        'percentage' => 10,
        'order' => 1,
    ]);

    $setting = $this->setting->fresh();

    expect($setting->allocationTypeAlreadyUsed($this->typeA->id))->toBeTrue()
        ->and($setting->allocationTypeAlreadyUsed($this->typeB->id))->toBeFalse();
});

it('mengabaikan satu item saat memeriksa duplikasi tipe alokasi', function (): void {
    $item = ShuAllocationItem::create([
        'shu_allocation_setting_id' => $this->setting->id,
        'shu_allocation_type_id' => $this->typeA->id,
        'is_active' => true,
        'percentage' => 10,
        'order' => 1,
    ]);

    expect($this->setting->fresh()->allocationTypeAlreadyUsed($this->typeA->id, $item->id))->toBeFalse();
});

it('mengizinkan tipe global dan menolak tipe yang hanya untuk koperasi lain', function (): void {
    $otherCoop = Cooperative::create([
        'name' => 'Koperasi Lain',
        'slug' => 'koperasi-lain-'.uniqid(),
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $typeOtherCoopOnly = ShuAllocationType::create([
        'cooperative_id' => $otherCoop->id,
        'name' => 'Khusus Koperasi Lain',
        'code' => 'alloc_other_'.uniqid(),
        'allocation_type' => 'opsional',
        'order' => 99,
    ]);

    $setting = $this->setting->fresh();

    expect($setting->allocationTypeIsAssignableToCooperative($this->typeA->id))->toBeTrue()
        ->and($setting->allocationTypeIsAssignableToCooperative($typeOtherCoopOnly->id))->toBeFalse();
});

it('basis data menolak dua item dengan tipe alokasi sama pada satu pengaturan', function (): void {
    ShuAllocationItem::create([
        'shu_allocation_setting_id' => $this->setting->id,
        'shu_allocation_type_id' => $this->typeA->id,
        'is_active' => true,
        'percentage' => 10,
        'order' => 1,
    ]);

    expect(fn () => ShuAllocationItem::create([
        'shu_allocation_setting_id' => $this->setting->id,
        'shu_allocation_type_id' => $this->typeA->id,
        'is_active' => true,
        'percentage' => 20,
        'order' => 2,
    ]))->toThrow(QueryException::class);
});
