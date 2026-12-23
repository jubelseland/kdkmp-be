<?php

namespace App\Filament\Resources\ShuPeriods\Schemas;

use App\Models\ShuPeriod;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class ShuPeriodForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Periode SHU')
                    ->description('Tentukan tahun dan rentang tanggal periode SHU.')
                    ->icon(Heroicon::CalendarDays)
                    ->schema([
                        Grid::make(3)->schema([
                            TextInput::make('period_year')
                                ->label('Tahun Periode')
                                ->numeric()
                                ->default(fn () => now()->year)
                                ->rules([
                                    'required',
                                    'digits:4',
                                    // Custom unique rule for period_year per cooperative
                                    fn ($context, $record) => function ($attribute, $value, $fail) use ($context, $record) {
                                        $cooperativeId = Filament::getTenant()?->id ?? Auth::user()?->cooperative_id;

                                        // Get record ID saat edit
                                        $recordId = ($context === 'edit' && $record?->id) ? $record->id : null;

                                        $query = ShuPeriod::query()
                                            ->where('cooperative_id', $cooperativeId)
                                            ->where('period_year', $value);

                                        // Exclude current record saat edit
                                        if ($recordId) {
                                            $query->where('id', '!=', $recordId);
                                        }

                                        if ($query->exists()) {
                                            $fail('Tahun periode sudah ada.');
                                        }
                                    },
                                ])
                                ->helperText('Contoh: 2025')
                                ->required(),
                            DatePicker::make('period_start_date')
                                ->label('Tanggal Mulai')
                                ->default(fn ($get) => now()->setYear((int) ($get('period_year') ?? now()->year))->startOfYear())
                                ->required(),
                            DatePicker::make('period_end_date')
                                ->label('Tanggal Akhir')
                                ->default(fn ($get) => now()->setYear((int) ($get('period_year') ?? now()->year))->endOfYear())
                                ->required(),
                        ]),
                        Textarea::make('notes')
                            ->label('Catatan')
                            ->placeholder('Catatan tambahan untuk periode SHU ini (opsional)')
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),
                Section::make('Ringkasan Perhitungan')
                    ->description('Nilai akan terisi otomatis setelah SHU dihitung.')
                    ->icon(Heroicon::ChartPie)
                    ->schema([
                        Grid::make(2)->schema([
                            Placeholder::make('total_revenue')
                                ->label('Total Pendapatan')
                                ->content(fn ($record) => self::formatCurrency($record?->total_revenue)),
                            Placeholder::make('total_cogs')
                                ->label('Total HPP')
                                ->content(fn ($record) => self::formatCurrency($record?->total_cogs)),
                            Placeholder::make('total_expense')
                                ->label('Total Beban')
                                ->content(fn ($record) => self::formatCurrency($record?->total_expense)),
                            Placeholder::make('shu_before_tax')
                                ->label('SHU Sebelum Pajak')
                                ->content(fn ($record) => self::formatCurrency($record?->shu_before_tax)),
                            Placeholder::make('tax_amount')
                                ->label('Pajak Badan (0,5% dari Omset)')
                                ->content(fn ($record) => self::formatCurrency($record?->tax_amount)),
                            Placeholder::make('prior_loss_offset')
                                ->label('Dikurangi Rugi Tahun Sebelumnya')
                                ->content(fn ($record) => self::formatCurrency($record?->prior_loss_offset)),
                            Placeholder::make('shu_amount')
                                ->label('SHU Setelah Pajak dan Penutupan Rugi')
                                ->content(fn ($record) => self::formatCurrency($record?->shu_amount)),
                        ]),
                        Placeholder::make('status')
                            ->label('Status')
                            ->content(fn ($record) => $record ? Str::headline($record->status) : 'Draft'),
                    ]),
            ])
            ->columns(1);
    }

    protected static function formatCurrency(?float $value): string
    {
        if (is_null($value)) {
            return 'Rp 0';
        }

        return 'Rp '.number_format($value, 0, ',', '.');
    }
}
