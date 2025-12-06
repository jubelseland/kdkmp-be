<?php

namespace App\Filament\Resources\Cooperatives\Pages;

use App\Exports\CooperativeExport;
use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Models\Cooperative;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;

class ListCooperatives extends ListRecords
{
    protected static string $resource = CooperativeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export_excel')
                ->label('Export Excel')
                ->icon('heroicon-o-document-arrow-up')
                ->action(function () {
                    // Build query dengan filter yang sama seperti di CooperativesTable
                    $query = Cooperative::with('village');

                    /** @var \App\Models\User|null $user */
                    $user = Auth::user();

                    if ($user) {
                        // Superadmin (cooperative_id = null) atau user dengan role super_admin bisa melihat semua koperasi
                        $isSuperAdmin = (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin())
                            || (method_exists($user, 'hasRole') && $user->hasRole('super_admin'));

                        // Admin koperasi hanya bisa melihat koperasinya sendiri
                        if (!$isSuperAdmin && $user->cooperative_id) {
                            $query->where('id', $user->cooperative_id);
                        }
                    }

                    // Apply table filters jika ada
                    $tableFilters = $this->tableFilters ?? [];

                    // Apply trashed filter jika ada
                    if (isset($tableFilters['trashed']) && $tableFilters['trashed']) {
                        if ($tableFilters['trashed'] === 'with') {
                            $query->withTrashed();
                        } elseif ($tableFilters['trashed'] === 'only') {
                            $query->onlyTrashed();
                        }
                    }

                    $query->orderBy('name');

                    $fileName = 'Data_Koperasi_' . now()->format('Y-m-d_His') . '.xlsx';

                    return Excel::download(
                        new CooperativeExport($query),
                        $fileName
                    );
                }),

            CreateAction::make()
                ->label('Tambah Koperasi')
                ->icon(Heroicon::OutlinedPlus)
                ->modalHeading('Tambah Koperasi'),
        ];
    }
}
