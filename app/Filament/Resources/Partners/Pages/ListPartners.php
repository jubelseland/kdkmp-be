<?php

namespace App\Filament\Resources\Partners\Pages;

use App\Filament\Resources\Partners\PartnerResource;
use App\Models\Partner;
use App\Models\ProgramType;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListPartners extends ListRecords
{
    protected static string $resource = PartnerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Registrasi Mitra Baru')
                ->icon('heroicon-o-user-plus'),
        ];
    }

    public function getTabs(): array
    {
        $tabs = [
            'all' => Tab::make('Semua')
                ->badge(fn() => Partner::count())
                ->icon('heroicon-o-list-bullet')
        ];

        // Ambil semua program type yang aktif
        $programTypes = ProgramType::where('is_active', true)->get();

        foreach ($programTypes as $programType) {
            $tabs[$programType->code] = Tab::make($programType->name)
                ->modifyQueryUsing(fn(Builder $query) => $query->where('program_type_id', $programType->id))
                ->badge(fn() => Partner::where('program_type_id', $programType->id)->count());
        }

        return $tabs;
    }
}
