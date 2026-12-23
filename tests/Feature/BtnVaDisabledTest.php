<?php

use App\Enums\CooperativeType;
use App\Enums\PaymentMode;
use App\Filament\Ops\Resources\PaymentReconciliations\PaymentReconciliationResource;
use App\Filament\Ops\Resources\PaymentReviews\PaymentReviewResource;
use App\Filament\Resources\PaymentGatewayCallbackEvents\PaymentGatewayCallbackEventResource;
use App\Filament\Resources\PaymentMethods\Pages\ListPaymentMethods;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\SavingTransaction;
use App\Models\User;
use App\Repositories\PaymentMethodRepository;
use App\Services\PaymentGateway\PaymentGatewayService;
use App\Support\PaymentGatewayApiHelper;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

beforeEach(function () {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-va-mati-'.uniqid(),
        'name' => 'Koperasi VA Mati',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->manual = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Transfer Manual',
        'type' => 'bank_transfer',
        'is_active' => true,
    ]);

    $this->automatic = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'VA BTN',
        'type' => 'virtual_account',
        'payment_mode' => PaymentMode::Automatic,
        'is_active' => true,
    ]);

    config(['services.btn.va_enabled' => false]);
});

it('menyembunyikan metode otomatis dari daftar metode pembayaran', function (?bool $perCooperative) {
    $methods = app(PaymentMethodRepository::class)
        ->listActive($perCooperative ? $this->cooperative->id : null);

    expect($methods->pluck('id')->all())->toBe([$this->manual->id])
        ->and(app(PaymentMethodRepository::class)->findActiveById($this->automatic->id))->toBeNull();
})->with(['per koperasi' => true, 'tanpa koperasi' => false]);

it('tetap menampilkan metode otomatis saat saklar menyala', function () {
    config(['services.btn.va_enabled' => true]);

    $methods = app(PaymentMethodRepository::class)->listActive($this->cooperative->id);

    expect($methods->pluck('id')->all())->toContain($this->automatic->id);
});

it('menolak metode otomatis untuk transaksi anggota', function () {
    PaymentGatewayApiHelper::resolvePaymentMethod($this->automatic->id, $this->cooperative->id);
})->throws(RuntimeException::class, 'Metode pembayaran tidak ditemukan atau tidak aktif.');

it('menolak pembuatan VA baru', function () {
    app(PaymentGatewayService::class)->initiate(
        $this->automatic,
        new SavingTransaction,
        new Member,
        10000,
    );
})->throws(RuntimeException::class, 'Pembayaran Virtual Account sedang tidak tersedia.');

it('menutup endpoint callback BTN', function () {
    $this->postJson('/api/snap/v1/transfer-va/payment', [])->assertNotFound();
});

it('tidak menjalankan jadwal yang memanggil BTN', function (string $command) {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->command, $command));

    expect($event->filtersPass(app()))->toBeFalse();
})->with(['payments:inquire-pending-gateway-sessions', 'payments:reconcile-btn-va']);

it('menyembunyikan menu pembayaran VA di panel', function () {
    Gate::before(fn () => true);
    $this->actingAs(User::factory()->ops()->create(['cooperative_id' => null]));

    $resources = [PaymentGatewayCallbackEventResource::class, PaymentReviewResource::class, PaymentReconciliationResource::class];

    foreach ($resources as $resource) {
        expect($resource::canAccess())->toBeFalse();
    }

    config(['services.btn.va_enabled' => true]);

    foreach ($resources as $resource) {
        expect($resource::canAccess())->toBeTrue();
    }
});

it('menyembunyikan metode otomatis dan pilihan mode di halaman metode pembayaran', function () {
    Gate::before(fn () => true);
    $this->actingAs(User::factory()->ops()->create(['cooperative_id' => $this->cooperative->id]));
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($this->cooperative, isQuiet: true);
    // Tanpa request panel, koperasi tenant tidak terisi otomatis saat simpan.
    PaymentMethod::creating(fn (PaymentMethod $method) => $method->cooperative_id ??= $this->cooperative->id);

    Livewire::test(ListPaymentMethods::class)
        ->assertCanSeeTableRecords([$this->manual])
        ->assertCanNotSeeTableRecords([$this->automatic])
        ->assertTableColumnHidden('payment_mode')
        ->mountAction(CreateAction::class)
        ->assertFormFieldHidden('payment_mode')
        ->fillForm(['type' => 'cash', 'name' => 'Tunai'])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect(PaymentMethod::query()->where('name', 'Tunai')->sole()->payment_mode)->toBe(PaymentMode::Manual);
});
