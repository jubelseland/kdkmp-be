<?php

namespace App\Filament\Resources\ProgramPackages\Pages;

use App\Exports\ProgramTabungan\ProgramPackageExport;
use App\Filament\Resources\ProgramPackages\ProgramPackageResource;
use App\Models\ProgramPackage;
use App\Models\ProgramType;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Facades\Excel;

class ListProgramPackages extends ListRecords
{
    protected static string $resource = ProgramPackageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Export Excel')
                ->icon('heroicon-o-document-arrow-up')
                ->color('success')
                ->action(function () {
                    $cooperativeId = Filament::getTenant()?->id;
                    $filename = 'daftar-paket-tabungan-'.now()->format('Y-m-d-His').'.xlsx';

                    return Excel::download(
                        new ProgramPackageExport($cooperativeId),
                        $filename
                    );
                }),

            CreateAction::make()
                ->label('Buat Paket Tabungan Baru')
                ->icon('heroicon-o-plus-circle'),
        ];
    }

    public function getTabs(): array
    {
        $tabs = [
            'all' => Tab::make('Semua')
                ->badge(fn () => ProgramPackage::count())
                ->icon('heroicon-o-list-bullet'),
        ];

        // Ambil semua program type yang aktif
        $programTypes = ProgramType::where('is_active', true)->get();

        foreach ($programTypes as $programType) {
            $tabs[$programType->code] = Tab::make($programType->name)
                ->modifyQueryUsing(fn (Builder $query) => $query->where('program_type_id', $programType->id))
                ->badge(fn () => ProgramPackage::where('program_type_id', $programType->id)->count())
                ->icon('heroicon-o-rectangle-stack');
        }

        return $tabs;
    }
}
