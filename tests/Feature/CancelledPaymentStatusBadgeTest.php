<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\LoanPayments\Pages\ListLoanPayments;
use App\Filament\Resources\ProgramTransactions\Pages\ListProgramTransactions;
use App\Models\Cooperative;
use App\Models\LoanPayment;
use App\Models\ProgramTransaction;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

beforeEach(function (): void {
    Gate::before(fn (): bool => true);
    Schema::disableForeignKeyConstraints();

    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'name' => 'Koperasi Badge Batal',
        'slug' => 'koperasi-badge-batal-'.uniqid(),
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($this->cooperative, isQuiet: true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $this->cooperative->id]));
});

afterEach(function (): void {
    Schema::enableForeignKeyConstraints();
});

it('menampilkan label Dibatalkan untuk pembayaran pinjaman yang dibatalkan', function (): void {
    $payment = LoanPayment::withoutEvents(fn () => LoanPayment::query()->create([
        'cooperative_id' => $this->cooperative->id,
        'reference_number' => 'PAY-BATAL-'.uniqid(),
        'loan_id' => 1,
        'loan_schedule_id' => 1,
        'payment_method_id' => 1,
        'amount' => 124000,
        'principal_payment' => 0,
        'interest_payment' => 0,
        'late_fee_payment' => 0,
        'payment_date' => now()->toDateString(),
        'status' => 'cancelled',
        'notes' => 'Virtual Account kedaluwarsa sebelum dibayar.',
    ]));

    Livewire::test(ListLoanPayments::class)
        ->assertCanSeeTableRecords([$payment])
        ->assertTableColumnFormattedStateSet('status', 'Dibatalkan', $payment)
        ->filterTable('status', 'cancelled')
        ->assertCanSeeTableRecords([$payment]);
});

it('menampilkan label Dibatalkan untuk transaksi program yang dibatalkan', function (): void {
    $transaction = ProgramTransaction::withoutEvents(fn () => ProgramTransaction::query()->create([
        'cooperative_id' => $this->cooperative->id,
        'program_account_id' => 1,
        'program_obligation_id' => 1,
        'reference_number' => 'PRG-BATAL-'.uniqid(),
        'transaction_type' => 'deposit',
        'amount' => 500000,
        'balance_before' => 0,
        'balance_after' => 0,
        'payment_method_id' => 1,
        'confirmation_status' => 'cancelled',
        'transaction_date' => now()->toDateString(),
    ]));

    Livewire::test(ListProgramTransactions::class)
        ->assertCanSeeTableRecords([$transaction])
        ->assertTableColumnFormattedStateSet('confirmation_status', 'Dibatalkan', $transaction)
        ->filterTable('confirmation_status', 'cancelled')
        ->assertCanSeeTableRecords([$transaction]);
});
