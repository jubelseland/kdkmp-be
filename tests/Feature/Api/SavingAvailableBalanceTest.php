<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\SavingAccount;
use App\Models\SavingType;
use App\Models\SavingWithdrawal;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-tersedia-'.uniqid(),
        'name' => 'Koperasi Tersedia',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);
    $this->user = User::factory()->create(['cooperative_id' => $cooperative->id]);
    $this->member = Member::create([
        'cooperative_id' => $cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Anggota Tersedia',
        'member_number' => 'M-TERSEDIA',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $make = function (string $name, bool $withdrawable, int $balance) use ($cooperative): SavingAccount {
        $type = SavingType::create([
            'cooperative_id' => $cooperative->id,
            'name' => $name,
            'code' => $name,
            'minimum_amount' => 1000,
            'is_withdrawable' => $withdrawable,
            'is_active' => true,
        ]);

        return SavingAccount::updateOrCreate(
            ['member_id' => $this->member->id, 'saving_type_id' => $type->id],
            ['cooperative_id' => $cooperative->id, 'account_number' => 'ACC-'.$type->id, 'balance' => $balance, 'total_deposits' => $balance, 'total_withdrawals' => 0],
        );
    };

    $this->sukarela = $make('Simpanan Sukarela', true, 1_000_000);
    $this->pokok = $make('Simpanan Pokok', false, 100_000);

    $this->withdrawal = fn (string $status, int $amount): SavingWithdrawal => SavingWithdrawal::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $this->member->id,
        'saving_account_id' => $this->sukarela->id,
        'amount' => $amount,
        'status' => $status,
        'request_date' => now()->toDateString(),
    ]);
});

it('menampilkan saldo yang bisa ditarik setelah dikurangi penarikan yang belum dicairkan', function (): void {
    ($this->withdrawal)('requested', 300_000);
    ($this->withdrawal)('approved', 200_000);
    ($this->withdrawal)('disbursed', 50_000);
    ($this->withdrawal)('rejected', 70_000);

    $response = $this->actingAs($this->user)->getJson('/api/savings/accounts')->assertSuccessful();

    $accounts = collect($response->json('data.accounts'))->keyBy('id');

    expect($accounts[$this->sukarela->id]['balance'])->toBe(1000000)
        ->and($accounts[$this->sukarela->id]['available_balance'])->toBe(500000)
        // Simpanan yang tidak bisa ditarik tidak menawarkan saldo tersedia.
        ->and($accounts[$this->pokok->id]['available_balance'])->toBe(0)
        ->and($response->json('data.total_balance'))->toBe(1100000)
        ->and($response->json('data.total_available_balance'))->toBe(500000);
});

it('menampilkan saldo tersedia pada detail rekening dan ringkasan saldo', function (): void {
    ($this->withdrawal)('requested', 500_000);

    $this->actingAs($this->user)->getJson('/api/savings/accounts/'.$this->sukarela->id)
        ->assertSuccessful()
        ->assertJsonPath('data.balance', 1000000)
        ->assertJsonPath('data.available_balance', 500000);

    $summary = $this->actingAs($this->user)->getJson('/api/savings/total-balance')->assertSuccessful();
    $byType = collect($summary->json('data.balance_by_type'))->keyBy('saving_type_name');

    expect($summary->json('data.total_available_balance'))->toBe(500000)
        ->and($byType['Simpanan Sukarela']['total_balance'])->toBe(1000000)
        ->and($byType['Simpanan Sukarela']['available_balance'])->toBe(500000)
        ->and($byType['Simpanan Pokok']['available_balance'])->toBe(0);
});

it('tidak melakukan query penarikan per rekening', function (): void {
    ($this->withdrawal)('requested', 100_000);
    DB::enableQueryLog();

    $this->actingAs($this->user)->getJson('/api/savings/accounts')->assertSuccessful();

    $withdrawalQueries = collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'saving_withdrawals') && ! str_contains($query['query'], 'as `reserved_amount`'));

    expect($withdrawalQueries)->toHaveCount(0);
});
