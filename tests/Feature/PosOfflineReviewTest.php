<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\PosTransactions\Pages\ListPosTransactions;
use App\Models\Cooperative;
use App\Models\PaymentMethod;
use App\Models\PosTransaction;
use App\Models\Store;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function reviewTransaction(Cooperative $cooperative, Store $store, PaymentMethod $method, array $extra = []): PosTransaction
{
    $transaction = PosTransaction::create([
        'transaction_number' => 'POS-'.Str::random(8),
        'store_id' => $store->id,
        'cooperative_id' => $cooperative->id,
        'payment_method_id' => $method->id,
        'subtotal' => 10000,
        'total_amount' => 10000,
        'cash_received' => 10000,
        'change_amount' => 0,
        'status' => 'completed',
        'transaction_date' => now(),
    ]);

    $transaction->forceFill($extra)->save();

    return $transaction;
}

beforeEach(function () {
    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Tinjau',
        'slug' => 'koperasi-tinjau',
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);
    $this->store = Store::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Toko Tinjau',
        'slug' => 'toko-tinjau',
        'is_active' => true,
        'is_official' => true,
    ]);
    $this->cash = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
    ]);

    Gate::before(fn () => true);
    $this->actingAs(User::factory()->ops()->create());
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($this->cooperative, isQuiet: true);
});

it('menyaring transaksi yang dibuat offline dan yang perlu ditinjau', function () {
    $normal = reviewTransaction($this->cooperative, $this->store, $this->cash);
    $offline = reviewTransaction($this->cooperative, $this->store, $this->cash, ['offline_uuid' => (string) Str::uuid(), 'offline_number' => 'OFF-1']);
    $flagged = reviewTransaction($this->cooperative, $this->store, $this->cash, [
        'offline_uuid' => (string) Str::uuid(),
        'review_note' => 'Stok «Gula» kurang 3 unit',
    ]);

    Livewire::test(ListPosTransactions::class)
        ->filterTable('offline')
        ->assertCanSeeTableRecords([$offline, $flagged])
        ->assertCanNotSeeTableRecords([$normal])
        ->removeTableFilter('offline')
        ->filterTable('needs_review')
        ->assertCanSeeTableRecords([$flagged])
        ->assertCanNotSeeTableRecords([$normal, $offline]);
});

it('menampilkan penanda offline dan catatan tinjauan di daftar transaksi', function () {
    reviewTransaction($this->cooperative, $this->store, $this->cash, [
        'offline_uuid' => (string) Str::uuid(),
        'review_note' => 'Stok «Gula» kurang 3 unit',
    ]);

    Livewire::test(ListPosTransactions::class)
        ->assertSee('Offline')
        ->assertSee('Perlu ditinjau');
});

it('memasang skrip pembersih data offline saat logout hanya untuk pengguna yang masuk', function () {
    expect(view('filament.pos.offline-logout-script')->render())->toContain('pos-offline-logout.js');

    auth()->logout();

    expect(trim(view('filament.pos.offline-logout-script')->render()))->toBe('');
});
