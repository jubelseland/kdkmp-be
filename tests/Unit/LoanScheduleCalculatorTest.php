<?php

use App\Support\LoanScheduleCalculator;
use Illuminate\Support\Carbon;

it('menghitung totals pinjaman flat dengan pokok dibulatkan ke atas', function (): void {
    $totals = LoanScheduleCalculator::totals(1_000_000, 12, 1.5);

    expect($totals['principal_per_month'])->toBe(83334.0)
        ->and($totals['remaining_principal'])->toBe(1_000_000 - (83334.0 * 12))
        ->and($totals['interest_per_month'])->toBe(15000.0)
        ->and($totals['monthly_payment'])->toBe(98334.0)
        ->and($totals['total_interest'])->toBe(180000.0)
        ->and($totals['total_payment'])->toBe(1_180_000.0);
});

it('membangun jadwal angsuran dengan sisa pokok di cicilan terakhir', function (): void {
    Carbon::setTestNow('2026-01-15 10:00:00');

    $schedules = LoanScheduleCalculator::buildSchedule(100_000, 3, 2.0);

    expect($schedules)->toHaveCount(3)
        ->and($schedules[0]['installment_number'])->toBe(1)
        ->and($schedules[0]['due_date'])->toBe('2026-02-15')
        ->and($schedules[0]['principal_amount'])->toBe(33334.0)
        ->and($schedules[2]['principal_amount'])->toBe(round(33334.0 + (100_000 - 33334.0 * 3), 2))
        ->and($schedules[2]['due_date'])->toBe('2026-04-15');

    Carbon::setTestNow();
});

it('menghitung fee nominal dan persentase', function (): void {
    expect(LoanScheduleCalculator::feeAmount(1_000_000, 25_000, 'nominal'))->toBe(25000.0)
        ->and(LoanScheduleCalculator::feeAmount(1_000_000, 2.5, 'percentage'))->toBe(25000.0);
});
