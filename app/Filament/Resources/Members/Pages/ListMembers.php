<?php

namespace App\Filament\Resources\Members\Pages;

use App\Exports\MemberExport;
use App\Filament\Resources\Members\MemberResource;
use App\Filament\Resources\Members\Widgets\StatsMember;
use App\Models\Member;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;

class ListMembers extends ListRecords
{
    protected static string $resource = MemberResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export_excel')
                ->label('Export Excel')
                ->icon('heroicon-o-document-arrow-up')
                ->form([
                    Select::make('membership_status')
                        ->label('Filter Status Keanggotaan')
                        ->placeholder('Semua Status')
                        ->options([
                            'pending' => 'Menunggu Persetujuan',
                            'active' => 'Aktif',
                            'inactive' => 'Tidak Aktif',
                            'suspended' => 'Ditangguhkan',
                            'resigned' => 'Keluar',
                        ])
                        ->native(false)
                        ->helperText('Kosongkan untuk export semua status'),

                    Select::make('join_date_period')
                        ->label('Filter Tanggal Bergabung')
                        ->placeholder('Semua Tanggal')
                        ->options([
                            'all' => 'Semua Data',
                            'this_month' => 'Bulan Ini',
                            'this_year' => 'Tahun Ini',
                            'last_month' => 'Bulan Lalu',
                            'last_year' => 'Tahun Lalu',
                            'custom' => 'Kustom (Pilih Tanggal)',
                        ])
                        ->default('all')
                        ->native(false)
                        ->reactive()
                        ->afterStateUpdated(function ($set, $state) {
                            if ($state !== 'custom') {
                                $set('join_date_start', null);
                                $set('join_date_end', null);
                            }
                        })
                        ->helperText('Pilih periode tanggal bergabung anggota'),

                    DatePicker::make('join_date_start')
                        ->label('Tanggal Bergabung Mulai')
                        ->maxDate(fn(Get $get) => $get('join_date_end') ?: now())
                        ->visible(fn(Get $get) => $get('join_date_period') === 'custom')
                        ->reactive(),

                    DatePicker::make('join_date_end')
                        ->label('Tanggal Bergabung Akhir')
                        ->minDate(fn(Get $get) => $get('join_date_start'))
                        ->maxDate(now())
                        ->visible(fn(Get $get) => $get('join_date_period') === 'custom')
                        ->reactive(),
                ])
                ->modalHeading('Export Data Anggota')
                ->modalDescription('Pilih filter untuk export data anggota')
                ->action(function (array $data) {
                    // Build query dengan filter yang sama seperti di MembersTable
                    $query = Member::with('user');

                    // Apply cooperative filter (multi-tenant)
                    $user = Auth::user();
                    if ($user && $user->cooperative_id) {
                        $query->where('cooperative_id', $user->cooperative_id);
                    }

                    // Apply membership_status filter (prioritas dari form, bukan dari tab)
                    if (!empty($data['membership_status'])) {
                        $query->where('membership_status', $data['membership_status']);
                    } else {
                        // Jika tidak ada filter dari form, gunakan active tab filter
                        $activeTab = $this->activeTab ?? null;
                        if ($activeTab && $activeTab !== 'all') {
                            $query->where('membership_status', $activeTab);
                        }
                    }

                    // Apply join_date filter
                    $joinDatePeriod = $data['join_date_period'] ?? 'all';
                    if ($joinDatePeriod === 'custom') {
                        $startDate = $data['join_date_start'] ?? null;
                        $endDate = $data['join_date_end'] ?? null;

                        if ($startDate) {
                            $query->where('join_date', '>=', Carbon::parse($startDate)->startOfDay());
                        }
                        if ($endDate) {
                            $query->where('join_date', '<=', Carbon::parse($endDate)->endOfDay());
                        }
                    } elseif ($joinDatePeriod !== 'all') {
                        $dateRange = $this->getDateRangeFromPeriod($joinDatePeriod);
                        $query->where('join_date', '>=', Carbon::parse($dateRange['start'])->startOfDay())
                            ->where('join_date', '<=', Carbon::parse($dateRange['end'])->endOfDay());
                    }

                    $query->orderBy('full_name');

                    $fileName = 'Data_Anggota_' . now()->format('Y-m-d_His') . '.xlsx';

                    return Excel::download(
                        new MemberExport($query),
                        $fileName
                    );
                }),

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

    /**
     * Get date range from period option
     */
    protected function getDateRangeFromPeriod(string $period): array
    {
        return match ($period) {
            'this_month' => [
                'start' => Carbon::now()->startOfMonth()->format('Y-m-d'),
                'end' => Carbon::now()->endOfMonth()->format('Y-m-d'),
            ],
            'this_year' => [
                'start' => Carbon::now()->startOfYear()->format('Y-m-d'),
                'end' => Carbon::now()->endOfYear()->format('Y-m-d'),
            ],
            'last_month' => [
                'start' => Carbon::now()->subMonth()->startOfMonth()->format('Y-m-d'),
                'end' => Carbon::now()->subMonth()->endOfMonth()->format('Y-m-d'),
            ],
            'last_year' => [
                'start' => Carbon::now()->subYear()->startOfYear()->format('Y-m-d'),
                'end' => Carbon::now()->subYear()->endOfYear()->format('Y-m-d'),
            ],
            default => [
                'start' => Carbon::now()->startOfMonth()->format('Y-m-d'),
                'end' => Carbon::now()->endOfMonth()->format('Y-m-d'),
            ],
        };
    }
}
