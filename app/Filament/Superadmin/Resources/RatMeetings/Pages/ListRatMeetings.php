<?php

namespace App\Filament\Superadmin\Resources\RatMeetings\Pages;

use App\Enums\RatMeetingStatus;
use App\Filament\Superadmin\Resources\RatMeetings\RatMeetingResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListRatMeetings extends ListRecords
{
    protected static string $resource = RatMeetingResource::class;

    public function getSubheading(): ?string
    {
        return 'Rapat anggota koperasi yang sudah diumumkan atau disahkan. Hanya untuk dilihat; berita acara dapat diunduh setelah rapat disahkan.';
    }

    public function getTabs(): array
    {
        return [
            'disahkan' => Tab::make('Disahkan')
                ->icon('heroicon-m-check-badge')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', RatMeetingStatus::Ratified->value)),
            'berjalan' => Tab::make('Akan atau sedang berlangsung')
                ->icon('heroicon-m-clock')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereIn('status', [RatMeetingStatus::Announced->value, RatMeetingStatus::InProgress->value])),
            'semua' => Tab::make('Semua'),
        ];
    }
}
