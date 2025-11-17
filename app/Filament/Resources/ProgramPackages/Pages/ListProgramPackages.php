<?php

namespace App\Filament\Resources\ProgramPackages\Pages;

use App\Filament\Resources\ProgramPackages\ProgramPackageResource;
use App\Models\ProgramPackage;
use App\Models\ProgramType;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListProgramPackages extends ListRecords
{
    protected static string $resource = ProgramPackageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Buat Paket Tabungan Baru')
                ->icon('heroicon-o-plus-circle'),
        ];
    }

    public function getTabs(): array
    {
        $tabs = [
            'all' => Tab::make('Semua')
                ->badge(fn() => ProgramPackage::count())
                ->icon('heroicon-o-list-bullet'),
        ];

        // Ambil semua program type yang aktif
        $programTypes = ProgramType::where('is_active', true)->get();

        foreach ($programTypes as $programType) {
            $tabs[$programType->code] = Tab::make($programType->name)
                ->modifyQueryUsing(fn(Builder $query) => $query->where('program_type_id', $programType->id))
                ->badge(fn() => ProgramPackage::where('program_type_id', $programType->id)->count())
                ->icon('heroicon-o-rectangle-stack');
        }

        return $tabs;
    }
}
