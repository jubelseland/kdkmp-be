<?php

namespace App\Filament\Resources\JournalFailures\Pages;

use App\Filament\Concerns\HasHubResourceBreadcrumb;
use App\Filament\Resources\JournalFailures\JournalFailureResource;
use Filament\Resources\Pages\ListRecords;

class ListJournalFailures extends ListRecords
{
    use HasHubResourceBreadcrumb;

    protected static string $resource = JournalFailureResource::class;

    public function getSubheading(): ?string
    {
        return 'Transaksi di bawah ini terlihat normal, tetapi belum masuk laporan keuangan karena jurnalnya gagal dibuat. Sistem mencoba ulang tiap 15 menit.';
    }
}
