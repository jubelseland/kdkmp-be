<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\PaymentMethod;
use App\Models\PosShift;
use App\Models\PosTransaction;
use App\Models\Store;
use App\Models\User;
use App\Services\PosShiftService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Shift',
        'slug' => 'koperasi-shift',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $this->store = Store::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Toko Shift',
        'slug' => 'toko-shift',
        'store_type' => 'grocery',
        'is_official' => true,
        'is_active' => true,
    ]);

    $this->cashier = User::factory()->create(['cooperative_id' => $this->cooperative->id]);

    $this->cash = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
    ]);

    $this->qris = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'QRIS',
        'type' => 'qris',
        'is_active' => true,
    ]);

    $this->service = app(PosShiftService::class);

    $this->sale = function (PosShift $shift, PaymentMethod $method, float $total, string $status = 'completed', float $discount = 0): PosTransaction {
        return PosTransaction::create([
            'store_id' => $this->store->id,
            'cooperative_id' => $this->cooperative->id,
            'cashier_id' => $this->cashier->id,
            'pos_shift_id' => $shift->id,
            'customer_name' => 'Umum',
            'subtotal' => $total + $discount,
            'discount_amount' => $discount,
            'total_amount' => $total,
            'payment_method_id' => $method->id,
            'cash_received' => $total,
            'change_amount' => 0,
            'status' => $status,
            'transaction_date' => now(),
        ]);
    };
});

it('opens a shift at the official store with the opening cash', function () {
    $shift = $this->service->open($this->cashier, 200000, 'Modal dari bendahara');

    expect($shift->isOpen())->toBeTrue()
        ->and($shift->store_id)->toBe($this->store->id)
        ->and($shift->cashier_id)->toBe($this->cashier->id)
        ->and((float) $shift->opening_cash)->toBe(200000.0)
        ->and($shift->opening_note)->toBe('Modal dari bendahara')
        ->and($this->service->currentShift($this->cashier)?->is($shift))->toBeTrue();
});

it('refuses a second open shift for the same cashier', function () {
    $this->service->open($this->cashier, 0);

    $this->service->open($this->cashier, 50000);
})->throws(RuntimeException::class, 'masih punya shift yang terbuka');

it('blocks a second open shift at database level', function () {
    PosShift::factory()->create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'cashier_id' => $this->cashier->id,
    ]);

    PosShift::factory()->create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'cashier_id' => $this->cashier->id,
    ]);
})->throws(UniqueConstraintViolationException::class);

it('lets different cashiers open their own shifts', function () {
    $otherCashier = User::factory()->create(['cooperative_id' => $this->cooperative->id]);

    $this->service->open($this->cashier, 0);
    $this->service->open($otherCashier, 0);

    expect(PosShift::query()->open()->count())->toBe(2);
});

it('rejects opening without an official store or with negative cash', function (bool $hasStore, float $openingCash, string $message) {
    if (! $hasStore) {
        $this->store->update(['is_official' => false]);
    }

    expect(fn () => $this->service->open($this->cashier, $openingCash))
        ->toThrow(RuntimeException::class, $message);
})->with([
    'tanpa toko official' => [false, 0, 'Toko official'],
    'modal minus' => [true, -1, 'tidak boleh minus'],
]);

it('summarizes sales per payment method and counts only completed cash sales in the drawer', function () {
    $shift = $this->service->open($this->cashier, 100000);

    ($this->sale)($shift, $this->cash, 50000, discount: 5000);
    ($this->sale)($shift, $this->cash, 25000);
    ($this->sale)($shift, $this->qris, 40000);
    ($this->sale)($shift, $this->cash, 30000, 'refunded');

    $summary = $this->service->summarize($shift);

    expect($summary['transaction_count'])->toBe(3)
        ->and($summary['refunded_count'])->toBe(1)
        ->and($summary['gross_sales'])->toBe(115000.0)
        ->and($summary['discount_total'])->toBe(5000.0)
        ->and($summary['cash_sales'])->toBe(75000.0)
        ->and($summary['non_cash_sales'])->toBe(40000.0)
        ->and($summary['expected_cash'])->toBe(175000.0)
        ->and($summary['payment_methods'])->toHaveCount(2)
        ->and($summary['payment_methods'][0])->toMatchArray([
            'name' => 'Tunai',
            'is_cash' => true,
            'count' => 2,
            'total' => 75000.0,
        ]);
});

it('ignores sales from other shifts', function () {
    $shift = $this->service->open($this->cashier, 0);
    $otherShift = PosShift::factory()->closed()->create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $this->store->id,
        'cashier_id' => $this->cashier->id,
    ]);

    ($this->sale)($shift, $this->cash, 10000);
    ($this->sale)($otherShift, $this->cash, 99000);

    expect($this->service->summarize($shift)['cash_sales'])->toBe(10000.0);
});

it('closes a balanced shift and frees the cashier to open a new one', function () {
    $shift = $this->service->open($this->cashier, 100000);
    ($this->sale)($shift, $this->cash, 50000);

    $closed = $this->service->close($shift, $this->cashier, 150000);

    expect($closed->isOpen())->toBeFalse()
        ->and($closed->open_lock)->toBeNull()
        ->and($closed->closed_by)->toBe($this->cashier->id)
        ->and((float) $closed->expected_cash)->toBe(150000.0)
        ->and((float) $closed->counted_cash)->toBe(150000.0)
        ->and((float) $closed->cash_difference)->toBe(0.0)
        ->and($closed->closing_summary['transaction_count'])->toBe(1)
        ->and($this->service->currentShift($this->cashier))->toBeNull();

    expect($this->service->open($this->cashier, 0)->isOpen())->toBeTrue();
});

it('records a cash shortage with the required note', function () {
    $shift = $this->service->open($this->cashier, 100000);
    ($this->sale)($shift, $this->cash, 50000);

    $closed = $this->service->close($shift, $this->cashier, 140000, 'Kembalian salah ke pembeli');

    expect((float) $closed->cash_difference)->toBe(-10000.0)
        ->and($closed->closing_note)->toBe('Kembalian salah ke pembeli');
});

it('requires a note when the drawer does not balance', function () {
    $shift = $this->service->open($this->cashier, 100000);

    $this->service->close($shift, $this->cashier, 90000);
})->throws(RuntimeException::class, 'Ada selisih kas');

it('refuses to close a shift twice', function () {
    $shift = $this->service->open($this->cashier, 0);
    $this->service->close($shift, $this->cashier, 0);

    $this->service->close($shift, $this->cashier, 0);
})->throws(RuntimeException::class, 'sudah ditutup');

it('keeps the closing summary when a sale is refunded later', function () {
    $shift = $this->service->open($this->cashier, 0);
    $sale = ($this->sale)($shift, $this->cash, 20000);
    $closed = $this->service->close($shift, $this->cashier, 20000);

    $sale->updateQuietly(['status' => 'refunded']);

    expect($closed->fresh()->closing_summary['cash_sales'])->toEqual(20000)
        ->and((float) $closed->fresh()->expected_cash)->toBe(20000.0);
});
