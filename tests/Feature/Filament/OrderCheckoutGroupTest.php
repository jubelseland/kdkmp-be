<?php

declare(strict_types=1);

use App\Enums\CooperativeType;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\Order;
use App\Models\PaymentGatewaySession;
use App\Models\PaymentMethod;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Mail::fake();
    Notification::fake();

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Gabungan',
        'slug' => 'koperasi-gabungan',
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'full_name' => 'Anggota Gabungan',
        'member_number' => 'M-GB-1',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $paymentMethod = PaymentMethod::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Transfer Manual',
        'type' => 'bank_transfer',
        'is_active' => true,
        'requires_proof' => false,
    ]);

    [$this->first, $this->second] = collect([['ORD-GB-1', 145000], ['ORD-GB-2', 20000]])
        ->map(fn (array $data): Order => Order::create([
            'cooperative_id' => $cooperative->id,
            'member_id' => $member->id,
            'order_number' => $data[0],
            'checkout_group' => '01JZZZZZZZZZZZZZZZZZZZZZZZ',
            'subtotal' => $data[1],
            'total_amount' => $data[1],
            'delivery_type' => 'pickup',
            'status' => 'pending',
            'payment_method_id' => $paymentMethod->id,
            'order_date' => now(),
        ]))
        ->all();

    Gate::before(fn () => true);
    $this->actingAs(User::factory()->ops()->create());
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($cooperative, isQuiet: true);
    OrderResource::registerTenancyModelGlobalScope(Filament::getPanel('admin'));
});

it('menandai pesanan satu checkout dan mengonfirmasi keduanya sekaligus', function (): void {
    $component = Livewire::test(ListOrders::class)
        ->assertSee('Satu checkout: 2 pesanan')
        ->mountAction(TestAction::make('approveOrder')->table($this->second));

    expect((string) $component->instance()->getMountedAction()->getModalDescription())
        ->toContain('ORD-GB-1, ORD-GB-2')
        ->toContain('Rp 165.000');

    $component->callMountedAction()->assertNotified();

    expect(Order::query()->pluck('status')->all())->toBe(['processed', 'processed']);
});

it('menampilkan total gabungan pada detail pesanan', function (): void {
    Livewire::test(ViewOrder::class, ['record' => $this->first->getRouteKey()])
        ->assertSee('Pembayaran Gabungan')
        ->assertSee('ORD-GB-2')
        ->assertSee('165.000');
});

it('menolak pesanan dari halaman detail dengan alasan wajib', function (): void {
    $component = Livewire::test(ViewOrder::class, ['record' => $this->first->getRouteKey()])
        ->mountAction('rejectOrder');

    expect((string) $component->instance()->getMountedAction()->getModalDescription())
        ->toContain('ORD-GB-1, ORD-GB-2');

    $component->callMountedAction()->assertHasFormErrors(['reason' => 'required']);

    Livewire::test(ViewOrder::class, ['record' => $this->first->getRouteKey()])
        ->callAction('rejectOrder', ['reason' => 'Bukti transfer palsu'])
        ->assertHasNoFormErrors()
        ->assertNotified();

    expect(Order::query()->pluck('status')->all())->toBe(['cancelled', 'cancelled']);
});

it('menyediakan tombol tolak pada daftar pesanan', function (): void {
    Livewire::test(ListOrders::class)
        ->assertActionVisible(TestAction::make('rejectOrder')->table($this->second));
});

it('menyembunyikan konfirmasi dan tolak selama VA belum dibayar', function (): void {
    PaymentGatewaySession::create([
        'cooperative_id' => $this->first->cooperative_id,
        'member_id' => $this->first->member_id,
        'payment_method_id' => $this->first->payment_method_id,
        'payable_type' => $this->first->getMorphClass(),
        'payable_id' => $this->first->id,
        'provider' => 'btn',
        'channel' => 'virtual_account',
        'amount' => 165000,
        'status' => PaymentGatewaySession::STATUS_PENDING,
    ]);

    Livewire::test(ListOrders::class)
        ->assertActionHidden(TestAction::make('approveOrder')->table($this->second))
        ->assertActionHidden(TestAction::make('rejectOrder')->table($this->second));
});
