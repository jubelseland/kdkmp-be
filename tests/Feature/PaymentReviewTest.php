<?php

use App\Enums\CooperativeType;
use App\Enums\PaymentMode;
use App\Filament\Resources\PaymentGatewayCallbackEvents\Pages\ListPaymentGatewayCallbackEvents;
use App\Filament\Resources\PaymentGatewayCallbackEvents\Pages\ViewPaymentGatewayCallbackEvent;
use App\Filament\Resources\PaymentGatewayCallbackEvents\PaymentGatewayCallbackEventResource;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\PaymentGatewayCallbackEvent;
use App\Models\PaymentGatewaySession;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\User;
use App\Services\PaymentGateway\BtnVaPaymentCallbackService;
use App\Services\PaymentGateway\PaymentReviewService;
use App\Support\MemberNumberGenerator;
use Database\Seeders\PaymentReviewPermissionSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

beforeEach(function (): void {
    Mail::fake();
    Notification::fake();
});

/**
 * Pembayaran telat untuk setoran simpanan yang sudah dibatalkan, siap ditinjau.
 *
 * @return array{event: PaymentGatewayCallbackEvent, session: PaymentGatewaySession, transaction: SavingTransaction, cooperative: Cooperative}
 */
function reviewQueueItem(?Cooperative $cooperative = null): array
{
    $cooperative ??= Cooperative::create([
        'village_id' => null,
        'name' => 'Koperasi Tinjau',
        'slug' => 'koperasi-tinjau-'.uniqid(),
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);
    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'member_number' => MemberNumberGenerator::generate($cooperative->id),
        'nik' => '3201'.random_int(100000000000, 999999999999),
        'full_name' => 'Anggota Tinjau',
        'gender' => 'male',
        'phone' => '0812'.random_int(10000000, 99999999),
        'membership_status' => 'active',
        'join_date' => now()->toDateString(),
    ]);
    $paymentMethod = PaymentMethod::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'VA BTN',
        'type' => 'virtual_account',
        'payment_mode' => PaymentMode::Automatic,
        'account_details' => ['provider' => 'btn', 'channel' => 'virtual_account', 'settlement_account_number' => '1234567890'],
        'is_active' => true,
        'requires_proof' => false,
    ]);
    $savingType = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Sukarela',
        'code' => 'SUK-'.uniqid(),
        'minimum_amount' => 0,
        'is_active' => true,
    ]);
    $account = SavingAccount::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'saving_type_id' => $savingType->id,
        'account_number' => 'SAV-'.uniqid(),
        'balance' => 0,
        'total_deposits' => 0,
        'total_withdrawals' => 0,
    ]);
    $transaction = SavingTransaction::create([
        'cooperative_id' => $cooperative->id,
        'saving_account_id' => $account->id,
        'reference_number' => 'REF-'.uniqid(),
        'transaction_type' => 'sukarela',
        'amount' => 50000,
        'balance_before' => 0,
        'balance_after' => 0,
        'payment_method_id' => $paymentMethod->id,
        'confirmation_status' => 'cancelled',
        'rejection_reason' => 'Virtual Account kedaluwarsa sebelum dibayar.',
        'gateway_cancelled_at' => now(),
        'transaction_date' => now()->toDateString(),
    ]);
    $session = PaymentGatewaySession::create([
        'cooperative_id' => $cooperative->id,
        'payment_method_id' => $paymentMethod->id,
        'member_id' => $member->id,
        'provider' => 'btn',
        'channel' => 'virtual_account',
        'va_strategy' => 'primary',
        'customer_no' => $member->member_number,
        'partner_service_id' => '96663',
        'payable_type' => $transaction->getMorphClass(),
        'payable_id' => $transaction->id,
        'external_order_id' => '96663'.$member->member_number,
        'external_trx_id' => 'TRX'.strtoupper(bin2hex(random_bytes(8))),
        'amount' => 50000,
        'currency' => 'IDR',
        'status' => PaymentGatewaySession::STATUS_EXPIRED,
        'provider_status' => 'paid_after_expiry',
    ]);
    $event = PaymentGatewayCallbackEvent::create([
        'cooperative_id' => $cooperative->id,
        'provider' => 'btn',
        'payment_request_id' => 'PREQ-'.uniqid(),
        'external_trx_id' => $session->external_trx_id,
        'payment_gateway_session_id' => $session->id,
        'payload' => [
            'trxId' => $session->external_trx_id,
            'virtualAccountNo' => $session->external_order_id,
            'paidAmount' => ['value' => '50000.00', 'currency' => 'IDR'],
        ],
        'review_status' => PaymentGatewayCallbackEvent::REVIEW_PENDING,
        'review_reason' => 'Pembayaran diterima setelah Virtual Account kedaluwarsa; transaksi berstatus cancelled.',
    ]);

    return compact('event', 'session', 'transaction', 'cooperative');
}

it('settle ulang mengaktifkan transaksi yang dibatalkan dan mengonfirmasinya', function (): void {
    ['event' => $event, 'session' => $session, 'transaction' => $transaction] = reviewQueueItem();
    $admin = User::factory()->create();

    app(PaymentReviewService::class)->settle($event, $admin, 'Anggota konfirmasi bayar sebelum jatuh tempo');

    expect($transaction->fresh()->confirmation_status)->toBe('confirmed')
        ->and($transaction->fresh()->isGatewayCancelled())->toBeFalse()
        ->and($transaction->fresh()->savingAccount->balance)->toEqual(50000)
        ->and($session->fresh()->status)->toBe(PaymentGatewaySession::STATUS_PAID)
        ->and($event->fresh()->review_status)->toBe(PaymentGatewayCallbackEvent::REVIEW_SETTLED)
        ->and($event->fresh()->reviewed_by)->toBe($admin->id)
        ->and($event->fresh()->review_notes)->toBe('Anggota konfirmasi bayar sebelum jatuh tempo');
});

it('menolak settle ulang bila kewajiban sudah dibayar lewat transaksi lain', function (): void {
    ['event' => $event, 'transaction' => $transaction] = reviewQueueItem();
    Schema::disableForeignKeyConstraints();
    $transaction->update(['saving_obligation_id' => 991]);
    SavingTransaction::withoutEvents(fn () => SavingTransaction::query()->create([
        ...$transaction->only(['cooperative_id', 'saving_account_id', 'transaction_type', 'amount', 'balance_before', 'balance_after', 'payment_method_id', 'transaction_date']),
        'saving_obligation_id' => 991,
        'reference_number' => 'REF-LAIN-'.uniqid(),
        'confirmation_status' => 'confirmed',
    ]));

    expect(fn () => app(PaymentReviewService::class)->settle($event, User::factory()->create()))
        ->toThrow(RuntimeException::class, 'sudah dibayar lewat transaksi lain');

    expect($transaction->fresh()->confirmation_status)->toBe('cancelled')
        ->and($event->fresh()->needsReview())->toBeTrue();

    Schema::enableForeignKeyConstraints();
});

it('menandai sudah direfund atau ditutup dan tidak bisa ditindaklanjuti dua kali', function (string $method, string $expectedStatus): void {
    ['event' => $event, 'transaction' => $transaction] = reviewQueueItem();
    $service = app(PaymentReviewService::class);

    $service->{$method}($event, User::factory()->create(), 'Ditransfer balik 05/10');

    expect($event->fresh()->review_status)->toBe($expectedStatus)
        ->and($transaction->fresh()->confirmation_status)->toBe('cancelled')
        ->and(fn () => $service->dismiss($event->fresh(), User::factory()->create(), 'lagi'))
        ->toThrow(RuntimeException::class, 'sudah ditindaklanjuti');
})->with([
    'refund' => ['markRefunded', PaymentGatewayCallbackEvent::REVIEW_REFUNDED],
    'tutup' => ['dismiss', PaymentGatewayCallbackEvent::REVIEW_DISMISSED],
]);

describe('panel koperasi', function (): void {
    beforeEach(function (): void {
        Gate::before(fn (): bool => true);
    });

    function actAsCooperativeAdmin(Cooperative $cooperative): void
    {
        Filament::setCurrentPanel(Filament::getPanel('koperasi'));
        Filament::setTenant($cooperative, isQuiet: true);
        // Di production scope tenant dipasang oleh Panel::boot() lewat middleware panel.
        PaymentGatewayCallbackEventResource::registerTenancyModelGlobalScope(Filament::getPanel('koperasi'));
        test()->actingAs(User::factory()->create(['cooperative_id' => $cooperative->id]));
    }

    it('hanya menampilkan antrean milik koperasi sendiri', function (): void {
        ['event' => $ownEvent, 'cooperative' => $cooperative] = reviewQueueItem();
        ['event' => $otherEvent] = reviewQueueItem();
        actAsCooperativeAdmin($cooperative);

        Livewire::test(ListPaymentGatewayCallbackEvents::class)
            ->assertCanSeeTableRecords([$ownEvent])
            ->assertCanNotSeeTableRecords([$otherEvent])
            ->assertTableColumnFormattedStateSet('review_status', 'Perlu Ditinjau', $ownEvent);
    });

    it('menampilkan uang yang masuk setelah setorannya ditolak hanya di koperasinya', function (): void {
        ['event' => $event, 'session' => $session, 'transaction' => $transaction, 'cooperative' => $cooperative] = reviewQueueItem();
        ['cooperative' => $otherCooperative] = reviewQueueItem();
        $event->delete();
        $session->update(['status' => PaymentGatewaySession::STATUS_PENDING]);
        $transaction->update(['confirmation_status' => 'rejected']);

        app(BtnVaPaymentCallbackService::class)->handle([
            ...$event->payload,
            'partnerServiceId' => $session->partner_service_id,
            'customerNo' => $session->customer_no,
            'paymentRequestId' => 'PREQ-DITOLAK',
        ]);
        $received = PaymentGatewayCallbackEvent::query()->where('payment_request_id', 'PREQ-DITOLAK')->firstOrFail();

        actAsCooperativeAdmin($cooperative);
        Livewire::test(ListPaymentGatewayCallbackEvents::class)->assertCanSeeTableRecords([$received]);

        actAsCooperativeAdmin($otherCooperative);
        Livewire::test(ListPaymentGatewayCallbackEvents::class)->assertCanNotSeeTableRecords([$received]);
    });

    it('settle ulang dari tabel', function (): void {
        ['event' => $event, 'transaction' => $transaction, 'cooperative' => $cooperative] = reviewQueueItem();
        actAsCooperativeAdmin($cooperative);

        Livewire::test(ListPaymentGatewayCallbackEvents::class)
            ->callAction(TestAction::make('settlePaymentReview')->table($event), ['notes' => 'ok'])
            ->assertNotified('Pembayaran berhasil di-settle');

        expect($transaction->fresh()->confirmation_status)->toBe('confirmed')
            ->and($event->fresh()->review_status)->toBe(PaymentGatewayCallbackEvent::REVIEW_SETTLED);
    });

    it('wajib mengisi catatan saat menandai refund dari halaman detail', function (): void {
        ['event' => $event, 'cooperative' => $cooperative] = reviewQueueItem();
        actAsCooperativeAdmin($cooperative);

        Livewire::test(ViewPaymentGatewayCallbackEvent::class, ['record' => $event->getRouteKey()])
            ->callAction('refundPaymentReview', ['notes' => ''])
            ->assertHasFormErrors(['notes' => 'required']);

        expect($event->fresh()->needsReview())->toBeTrue();
    });
});

it('memberi permission antrean tinjau ke role pengelola transaksi simpanan', function (): void {
    $financeRole = Role::findOrCreate('bendahara-uji', 'web');
    $otherRole = Role::findOrCreate('kurir-uji', 'web');
    Permission::firstOrCreate(['name' => 'Update:SavingTransaction', 'guard_name' => 'web']);
    $financeRole->givePermissionTo('Update:SavingTransaction');

    $this->seed(PaymentReviewPermissionSeeder::class);

    expect($financeRole->fresh()->hasPermissionTo('Update:PaymentGatewayCallbackEvent'))->toBeTrue()
        ->and($otherRole->fresh()->hasPermissionTo('ViewAny:PaymentGatewayCallbackEvent'))->toBeFalse();
});
