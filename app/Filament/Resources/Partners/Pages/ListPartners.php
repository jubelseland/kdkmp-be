<?php

namespace App\Filament\Resources\Partners\Pages;

use App\Exports\ProgramTabungan\PartnerExport;
use App\Filament\Resources\Partners\PartnerResource;
use App\Models\Partner;
use App\Models\ProgramType;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Facades\Excel;

class ListPartners extends ListRecords
{
    protected static string $resource = PartnerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Export Excel')
                ->icon('heroicon-o-document-arrow-up')
                ->color('success')
                ->action(function () {
                    $cooperativeId = Filament::getTenant()?->id;
                    $filename = 'daftar-mitra-'.now()->format('Y-m-d-His').'.xlsx';

                    return Excel::download(
                        new PartnerExport($cooperativeId),
                        $filename
                    );
                }),

            CreateAction::make()
                ->label('Registrasi Mitra Baru')
                ->icon('heroicon-o-user-plus'),
        ];
    }

    public function getTabs(): array
    {
        $tabs = [
            'all' => Tab::make('Semua')
                ->badge(fn () => Partner::count())
                ->icon('heroicon-o-list-bullet'),
        ];

        // Ambil semua program type yang aktif
        $programTypes = ProgramType::where('is_active', true)->get();

        foreach ($programTypes as $programType) {
            $tabs[$programType->code] = Tab::make($programType->name)
                ->modifyQueryUsing(fn (Builder $query) => $query->where('program_type_id', $programType->id))
                ->badge(fn () => Partner::where('program_type_id', $programType->id)->count());
        }

        return $tabs;
    }
}
