<?php

namespace App\Filament\Resources\JournalEntries\Schemas;

use App\Models\ChartOfAccount;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\RawJs;

class JournalEntryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Jurnal')
                    ->description('Data dasar jurnal umum')
                    ->schema([
                        TextInput::make('journal_number')
                            ->label('Nomor Jurnal')
                            ->disabled()
                            ->dehydrated()
                            ->helperText('Nomor jurnal akan otomatis dibuat saat menyimpan'),

                        DatePicker::make('journal_date')
                            ->label('Tanggal Jurnal')
                            ->required()
                            ->default(now())
                            ->displayFormat('d/m/Y')
                            ->native(false),

                        ToggleButtons::make('journal_type')
                            ->label('Tipe Jurnal')
                            ->options([
                                'general' => 'Jurnal Umum',
                                'adjusting' => 'Jurnal Penyesuaian',
                                'closing' => 'Jurnal Penutup',
                                'opening_balance' => 'Saldo Awal',
                            ])
                            ->colors([
                                'general' => 'primary',
                                'adjusting' => 'warning',
                                'closing' => 'danger',
                                'opening_balance' => 'success',
                            ])
                            ->icons([
                                'general' => 'heroicon-o-document-text',
                                'adjusting' => 'heroicon-o-adjustments-horizontal',
                                'closing' => 'heroicon-o-lock-closed',
                                'opening_balance' => 'heroicon-o-arrow-down-on-square',
                            ])
                            ->default('general')
                            ->required()
                            ->inline(),

                        Textarea::make('description')
                            ->label('Keterangan')
                            ->required()
                            ->maxLength(500)
                            ->rows(2)
                            ->placeholder('Masukkan keterangan jurnal...'),

                        Textarea::make('notes')
                            ->label('Catatan')
                            ->maxLength(1000)
                            ->rows(3)
                            ->placeholder('Catatan tambahan (opsional)...'),
                    ])
                    ->columns(2),

                Section::make('Detail Jurnal')
                    ->description('Masukkan detail debit dan kredit. Total debit harus sama dengan total kredit.')
                    ->schema([
                        Repeater::make('details')
                            ->label('Detail Jurnal')
                            ->defaultItems(2)
                            ->minItems(2)
                            ->reorderable()
                            ->addActionLabel('Tambah Baris')
                            ->dehydrated(true)
                            ->columns(12)
                            ->schema([
                                Select::make('chart_of_account_id')
                                    ->label('Akun')
                                    ->options(function () {
                                        return ChartOfAccount::query()
                                            ->where('is_active', true)
                                            ->orderBy('account_type')
                                            ->orderBy('code')
                                            ->get()
                                            ->mapWithKeys(function ($account) {
                                                return [$account->id => "{$account->code} - {$account->name}"];
                                            });
                                    })
                                    ->searchable()
                                    ->preload()
                                    ->required()
                                    ->columnSpan(4),

                                TextInput::make('debit_amount')
                                    ->label('Debit')
                                    ->prefix('Rp')
                                    ->mask(RawJs::make('$money($input)'))
                                    ->stripCharacters(',')
                                    ->numeric()
                                    ->default(0)
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function (callable $set, callable $get, $state) {
                                        // Jika debit diisi, set credit ke 0
                                        if ($state > 0) {
                                            $set('credit_amount', 0);
                                        }
                                    })
                                    ->columnSpan(2),

                                TextInput::make('credit_amount')
                                    ->label('Kredit')
                                    ->prefix('Rp')
                                    ->mask(RawJs::make('$money($input)'))
                                    ->stripCharacters(',')
                                    ->numeric()
                                    ->default(0)
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function (callable $set, callable $get, $state) {
                                        // Jika credit diisi, set debit ke 0
                                        if ($state > 0) {
                                            $set('debit_amount', 0);
                                        }
                                    })
                                    ->columnSpan(2),

                                TextInput::make('description')
                                    ->label('Keterangan')
                                    ->maxLength(255)
                                    ->columnSpan(4),
                            ]),
                    ]),
            ])
            ->columns(1);
    }
}
