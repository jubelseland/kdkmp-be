<?php

use App\Enums\CooperativeType;
use App\Exports\CashFlowExport;
use App\Filament\Resources\CashFlowReports\CashFlowReportResource;
use App\Models\Cooperative;
use App\Models\User;
use App\Services\FinancialReportService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function cooperativeWithoutCashAccount(): Cooperative
{
    return Cooperative::create([
        'name' => 'Koperasi Tanpa Akun Kas',
        'slug' => 'tanpa-akun-kas',
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);
}

it('membuka halaman arus kas koperasi yang belum punya akun kas', function () {
    $cooperative = cooperativeWithoutCashAccount();
    $this->actingAs(User::factory()->ops()->create());
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($cooperative, isQuiet: true);

    $this->withoutVite()
        ->get(CashFlowReportResource::getUrl('index', panel: 'admin', tenant: $cooperative))
        ->assertOk();
});

it('menghasilkan rincian dan ekspor kosong tanpa akun kas', function () {
    $cooperative = cooperativeWithoutCashAccount();

    $lines = app(FinancialReportService::class)
        ->queryCashFlowJournalDetailLines($cooperative->id, '2026-01-01', '2026-12-31')
        ->select(['journal_entries.journal_date', 'other_detail_coa.cash_flow_category'])
        ->orderBy('journal_entries.journal_date')
        ->get();

    expect($lines)->toBeEmpty()
        ->and((new CashFlowExport($cooperative->id, '2026-01-01', '2026-12-31'))->collection())->not->toBeNull();
});
