<?php

use App\Enums\Affiliation;
use App\Enums\CooperativeType;
use App\Filament\Superadmin\Resources\PaymentReconciliations\Pages\ListPaymentReconciliations;
use App\Filament\Superadmin\Resources\PaymentReconciliations\Pages\ViewPaymentReconciliation;
use App\Filament\Superadmin\Resources\PaymentReconciliations\PaymentReconciliationResource;
use App\Filament\Superadmin\Resources\PaymentReviews\Pages\ListPaymentReviews;
use App\Filament\Superadmin\Resources\PaymentReviews\PaymentReviewResource;
use App\Models\Cooperative;
use App\Models\PaymentGatewayCallbackEvent;
use App\Models\PaymentGatewayReconciliation;
use App\Models\PaymentGatewaySession;
use App\Models\SavingTransaction;
use App\Models\User;
use App\Services\PaymentGateway\BtnVaReconciliationService;
use Carbon\CarbonInterface;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

beforeEach(function (): void {
    Schema::disableForeignKeyConstraints();
    Filament::setCurrentPanel(Filament::getPanel('superadmin'));
});

afterEach(function (): void {
    Schema::enableForeignKeyConstraints();
});

function monitoringReviewEvent(string $cooperativeName): PaymentGatewayCallbackEvent
{
    $cooperative = Cooperative::create([
        'village_id' => null,
        'name' => $cooperativeName,
        'slug' => 'koperasi-pantau-'.uniqid(),
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);
    $session = PaymentGatewaySession::factory()->create([
        'cooperative_id' => $cooperative->id,
        'payment_method_id' => 1,
        'member_id' => 1,
        'payable_type' => (new SavingTransaction)->getMorphClass(),
        'payable_id' => random_int(1, 999999),
        'external_order_id' => '96663272003260111',
        'external_trx_id' => 'TRX'.strtoupper(bin2hex(random_bytes(8))),
        'status' => PaymentGatewaySession::STATUS_EXPIRED,
    ]);

    return PaymentGatewayCallbackEvent::query()->create([
        'cooperative_id' => $cooperative->id,
        'provider' => 'btn',
        'payment_request_id' => 'PREQ-'.uniqid(),
        'external_trx_id' => $session->external_trx_id,
        'payment_gateway_session_id' => $session->id,
        'payload' => ['paidAmount' => ['value' => '50000.00', 'currency' => 'IDR']],
        'review_status' => PaymentGatewayCallbackEvent::REVIEW_PENDING,
        'review_reason' => 'Pembayaran diterima setelah Virtual Account kedaluwarsa.',
    ]);
}

it('hanya bisa diakses super admin', function (): void {
    $this->actingAs(User::factory()->create(['affiliation' => Affiliation::Cooperative]));

    expect(PaymentReviewResource::canAccess())->toBeFalse()
        ->and(PaymentReconciliationResource::canAccess())->toBeFalse();

    $this->actingAs(User::factory()->create(['affiliation' => Affiliation::Ops, 'cooperative_id' => null]));

    expect(PaymentReviewResource::canAccess())->toBeTrue()
        ->and(PaymentReconciliationResource::canAccess())->toBeTrue();
});

it('menampilkan antrean tinjau lintas koperasi tanpa aksi tindak lanjut', function (): void {
    $first = monitoringReviewEvent('Koperasi Cikuya');
    $second = monitoringReviewEvent('Koperasi Tobat');
    $this->actingAs(User::factory()->create(['affiliation' => Affiliation::Ops, 'cooperative_id' => null]));

    Livewire::test(ListPaymentReviews::class)
        ->assertCanSeeTableRecords([$first, $second])
        ->assertSee('Koperasi Cikuya')
        ->assertSee('Koperasi Tobat')
        ->assertTableActionDoesNotExist('settlePaymentReview')
        ->assertTableActionDoesNotExist('refundPaymentReview');
});

it('menampilkan hasil rekonsiliasi beserta detail selisih', function (): void {
    $reconciliation = PaymentGatewayReconciliation::query()->create([
        'provider' => 'btn',
        'reconciliation_date' => '2026-10-04',
        'status' => PaymentGatewayReconciliation::STATUS_DISCREPANCY,
        'bank_count' => 2,
        'local_count' => 1,
        'matched_count' => 1,
        'discrepancy_count' => 1,
        'discrepancies' => [[
            'type' => PaymentGatewayReconciliation::ISSUE_UNMATCHED_BANK_PAYMENT,
            'virtual_account_no' => '96663999999999999',
            'amount' => '75000.00',
            'paid_at' => '2026-10-04T10:00:00+07:00',
            'session_id' => null,
            'cooperative_id' => null,
            'note' => 'Lunas di BTN tetapi tidak ada tagihan yang cocok di sistem.',
        ]],
        'reconciled_at' => now(),
    ]);
    $this->actingAs(User::factory()->create(['affiliation' => Affiliation::Ops, 'cooperative_id' => null]));

    Livewire::test(ListPaymentReconciliations::class)
        ->assertCanSeeTableRecords([$reconciliation])
        ->assertTableColumnFormattedStateSet('status', 'Ada Selisih', $reconciliation);

    Livewire::test(ViewPaymentReconciliation::class, ['record' => $reconciliation->getRouteKey()])
        ->assertSee('96663999999999999')
        ->assertSee('Lunas di BTN, tidak ada tagihan');
});

it('menjalankan rekonsiliasi untuk tanggal yang dipilih dari panel', function (): void {
    $this->actingAs(User::factory()->create(['affiliation' => Affiliation::Ops, 'cooperative_id' => null]));
    $this->mock(BtnVaReconciliationService::class, function ($mock): void {
        $mock->shouldReceive('reconcile')
            ->once()
            ->withArgs(fn (CarbonInterface $date): bool => $date->toDateString() === '2026-10-03')
            ->andReturn(new PaymentGatewayReconciliation([
                'status' => PaymentGatewayReconciliation::STATUS_MATCHED,
                'bank_count' => 3,
                'local_count' => 3,
                'matched_count' => 3,
                'discrepancy_count' => 0,
            ]));
    });

    Livewire::test(ListPaymentReconciliations::class)
        ->callAction('runReconciliation', ['date' => '2026-10-03'])
        ->assertNotified('Rekonsiliasi 2026-10-03: Cocok');
});
