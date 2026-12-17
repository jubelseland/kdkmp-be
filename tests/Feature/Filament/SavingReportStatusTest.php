<?php

use App\Enums\CooperativeType;
use App\Exports\SavingReportExport;
use App\Filament\Pages\SavingReport;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\SavingAccount;
use App\Models\SavingType;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-rekap-'.uniqid(),
        'name' => 'Koperasi Rekap',
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
    ]);

    $type = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Pokok',
        'code' => 'POKOK',
        'minimum_amount' => 10000,
        'is_active' => true,
    ]);

    $make = function (string $status, float $balance) use ($cooperative, $type): Member {
        static $number = 0;
        $number++;
        $member = Member::create([
            'cooperative_id' => $cooperative->id,
            'full_name' => "Anggota {$status} {$number}",
            'member_number' => 'M-REKAP-'.$number,
            'membership_status' => $status,
            'phone' => '0812345670'.str_pad((string) $number, 2, '0', STR_PAD_LEFT),
        ]);
        SavingAccount::updateOrCreate(
            ['member_id' => $member->id, 'saving_type_id' => $type->id],
            ['cooperative_id' => $cooperative->id, 'account_number' => 'ACC-REKAP-'.$number, 'balance' => $balance, 'total_deposits' => $balance, 'total_withdrawals' => 0],
        );

        return $member;
    };

    $this->active = $make('active', 0);
    $this->resignedWithBalance = $make('resigned', 50000);
    $this->resignedEmpty = $make('resigned', 0);
    $this->pending = $make('pending', 0);

    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($cooperative, isQuiet: true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $cooperative->id]));
    Gate::before(fn (): bool => true);
});

it('secara bawaan menampilkan anggota aktif dan siapa pun yang masih bersaldo', function (): void {
    Livewire::test(SavingReport::class)
        ->assertCanSeeTableRecords([$this->active, $this->resignedWithBalance])
        ->assertCanNotSeeTableRecords([$this->resignedEmpty, $this->pending])
        ->assertTableColumnFormattedStateSet('membership_status', 'Keluar', $this->resignedWithBalance->getKey());
});

it('bisa menyaring satu status atau menampilkan semuanya', function (): void {
    Livewire::test(SavingReport::class)
        ->filterTable('member_status', 'resigned')
        ->assertCanSeeTableRecords([$this->resignedWithBalance, $this->resignedEmpty])
        ->assertCanNotSeeTableRecords([$this->active])
        ->removeTableFilter('member_status')
        ->assertCanSeeTableRecords([$this->active, $this->resignedWithBalance, $this->resignedEmpty, $this->pending]);
});

it('mengekspor sesuai saringan beserta statusnya', function (): void {
    Excel::fake();
    $this->travelTo(now());

    Livewire::test(SavingReport::class)->callAction('export');

    Excel::assertDownloaded('Laporan_Simpanan_Anggota_'.now()->format('Y-m-d_His').'.xlsx', function (SavingReportExport $export): bool {
        $rows = $export->collection()->map(fn ($row): array => $export->map($row));

        return $rows->pluck(1)->sort()->values()->all() === [$this->active->full_name, $this->resignedWithBalance->full_name]
            && $rows->pluck(4)->sort()->values()->all() === ['Aktif', 'Keluar'];
    });
});
