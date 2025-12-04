<?php

namespace App\Filament\Resources\Members\Pages;

use App\Filament\Resources\Members\MemberResource;
use App\Filament\Resources\Members\Widgets\StatsMember;
use App\Models\Member;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Filament\Support\Icons\Heroicon;

class ListMembers extends ListRecords
{
    protected static string $resource = MemberResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Tambah Anggota')
                ->icon(Heroicon::OutlinedPlus)
                ->modalHeading('Tambah Anggota'),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            StatsMember::class,
        ];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Semua anggota')
                ->icon('heroicon-m-user-group')
                ->badge(Member::query()->count())
                ->badgeColor('info'),
            'pending' => Tab::make('Anggota menunggu persetujuan')
                ->icon('heroicon-m-clock')
                ->badge(Member::query()->where('membership_status', 'pending')->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn(Builder $query) => $query->where('membership_status', 'pending')),
            'active' => Tab::make('Anggota aktif')
                ->icon('heroicon-m-user-group')
                ->badge(Member::query()->where('membership_status', 'active')->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn(Builder $query) => $query->where('membership_status', 'active')),
            'inactive' => Tab::make('Anggota tidak aktif')
                ->icon('heroicon-m-user-group')
                ->badge(Member::query()->where('membership_status', 'inactive')->count())
                ->badgeColor('gray')
                ->modifyQueryUsing(fn(Builder $query) => $query->where('membership_status', 'inactive')),
            'suspended' => Tab::make('Anggota ditangguhkan')
                ->icon('heroicon-m-user-group')
                ->badge(Member::query()->where('membership_status', 'suspended')->count())
                ->badgeColor('danger')
                ->modifyQueryUsing(fn(Builder $query) => $query->where('membership_status', 'suspended')),
            'resigned' => Tab::make('Anggota keluar')
                ->icon('heroicon-m-user-group')
                ->badge(Member::query()->where('membership_status', 'resigned')->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn(Builder $query) => $query->where('membership_status', 'resigned')),
        ];
    }
}
