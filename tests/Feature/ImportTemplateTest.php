<?php

use App\Exports\CooperativeTemplateExport;
use App\Exports\MemberTemplateExport;
use App\Exports\SavingTransactionTemplateExport;
use App\Imports\CooperativeImport;
use App\Imports\SavingTransactionImport;
use App\Models\Cooperative;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;

uses(RefreshDatabase::class);

it('mengosongkan lembar isian dan menaruh contoh di lembar Petunjuk', function (Closure $export, string $title, string $sample): void {
    $path = tempnam(sys_get_temp_dir(), 'templat');
    file_put_contents($path, Excel::raw($export(), ExcelWriter::XLSX));
    $book = IOFactory::load($path);
    unlink($path);

    $guide = collect($book->getSheetByName('Petunjuk')->toArray())->flatten();

    expect($book->getSheetNames())->toBe([$title, 'Petunjuk'])
        ->and(collect($book->getSheet(0)->toArray())->skip(1)->flatten()->filter()->all())->toBe([])
        ->and($guide)->toContain($sample);
})->with([
    'anggota' => [fn () => new MemberTemplateExport, 'Data Anggota', 'Siti Aminah'],
    'koperasi' => [fn () => new CooperativeTemplateExport, 'Data Koperasi', 'Koperasi Maju Bersama'],
    'transaksi simpanan' => [fn () => new SavingTransactionTemplateExport, 'Transaksi Simpanan', '2025003002'],
]);

it('tidak membaca lembar Petunjuk saat templat diunggah kembali', function (): void {
    $cooperative = Cooperative::create(['village_id' => null, 'slug' => 'kop-templat', 'name' => 'Kop Templat', 'type' => 'kdkmp', 'status' => 'active']);
    $this->actingAs(User::factory()->create(['cooperative_id' => $cooperative->id]));

    foreach ([[new CooperativeTemplateExport, new CooperativeImport], [new SavingTransactionTemplateExport, new SavingTransactionImport]] as [$export, $import]) {
        $path = tempnam(sys_get_temp_dir(), 'templat').'.xlsx';
        file_put_contents($path, Excel::raw($export, ExcelWriter::XLSX));
        Excel::import($import, $path);
        unlink($path);

        expect($import->getSuccessCount())->toBe(0)
            ->and($import->getFailureCount())->toBe(0);
    }
});
