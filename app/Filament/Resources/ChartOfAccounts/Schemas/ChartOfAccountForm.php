<?php

namespace App\Filament\Resources\ChartOfAccounts\Schemas;

use App\Models\ChartOfAccount;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

class ChartOfAccountForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Akun')
                    ->description('Data dasar akun dalam kode akun')
                    ->schema([
                        Select::make('cooperative_id')
                            ->label('Lingkup koperasi')
                            ->relationship('cooperative', 'name', fn ($q) => $q->orderBy('name'))
                            ->searchable()
                            ->preload()
                            ->nullable()
                            ->placeholder('Global — dipakai semua koperasi')
                            ->helperText('Kosongkan untuk COA global. Pilih koperasi untuk akun khusus koperasi umum.')
                            ->visible(fn (): bool => Filament::getTenant() === null)
                            ->live(),

                        TextInput::make('code')
                            ->label('Kode Akun')
                            ->placeholder('Contoh: 1.1.1.1 atau 1000, 1100')
                            ->required()
                            ->maxLength(50)
                            ->scopedUnique(
                                modifyQueryUsing: function ($query, Get $get) {
                                    if (Filament::getTenant()) {
                                        return $query->where('cooperative_id', Filament::getTenant()->id);
                                    }
                                    $coopId = $get('cooperative_id');

                                    return $coopId
                                        ? $query->where('cooperative_id', $coopId)
                                        : $query->whereNull('cooperative_id');
                                },
                            )
                            ->helperText('Kode unik per lingkup (global atau per koperasi).'),

                        TextInput::make('name')
                            ->label('Nama Akun')
                            ->placeholder('Contoh: Kas, Piutang Anggota, Simpanan Wajib')
                            ->required()
                            ->maxLength(255),

                        ToggleButtons::make('account_type')
                            ->label('Tipe Akun')
                            ->options([
                                'asset' => 'Aset',
                                'liability' => 'Liabilitas',
                                'equity' => 'Ekuitas',
                                'revenue' => 'Pendapatan',
                                'expense' => 'Beban',
                            ])
                            ->colors([
                                'asset' => 'success',
                                'liability' => 'warning',
                                'equity' => 'info',
                                'revenue' => 'primary',
                                'expense' => 'danger',
                            ])
                            ->icons([
                                'asset' => 'heroicon-o-banknotes',
                                'liability' => 'heroicon-o-arrow-down-circle',
                                'equity' => 'heroicon-o-shield-check',
                                'revenue' => 'heroicon-o-arrow-trending-up',
                                'expense' => 'heroicon-o-arrow-trending-down',
                            ])
                            ->inline()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (callable $set, $state) {
                                // Auto-set normal balance berdasarkan account type
                                $normalBalance = match ($state) {
                                    'asset', 'expense' => 'debit',
                                    'liability', 'equity', 'revenue' => 'credit',
                                    default => 'debit',
                                };
                                $set('normal_balance', $normalBalance);
                            }),

                        ToggleButtons::make('normal_balance')
                            ->label('Saldo Normal')
                            ->options([
                                'debit' => 'Debit',
                                'credit' => 'Kredit',
                            ])
                            ->colors([
                                'debit' => 'success',
                                'credit' => 'warning',
                            ])
                            ->icons([
                                'debit' => 'heroicon-o-arrow-left',
                                'credit' => 'heroicon-o-arrow-right',
                            ])
                            ->inline()
                            ->required()
                            ->disabled(fn($get) => !$get('account_type'))
                            ->helperText('Saldo normal akan otomatis diset berdasarkan tipe akun'),

                        Select::make('category')
                            ->label('Kategori Laporan')
                            ->options([
                                'Aset Lancar' => 'Aset Lancar',
                                'Aset Tetap' => 'Aset Tetap',
                                'Aset Tak Berwujud' => 'Aset Tak Berwujud',
                                'Kewajiban Jk Pendek' => 'Kewajiban Jk Pendek',
                                'Kewajiban Jk Panjang' => 'Kewajiban Jk Panjang',
                                'Ekuitas' => 'Ekuitas',
                                'Pendapatan Operasional' => 'Pendapatan Operasional',
                                'Pendapatan Non Operasional' => 'Pendapatan Non Operasional',
                                'Harga Pokok Penjualan' => 'Harga Pokok Penjualan',
                                'Beban Operasional' => 'Beban Operasional',
                                'Beban Perkoperasian' => 'Beban Perkoperasian',
                                'Beban Lain-lain' => 'Beban Lain-lain',
                            ])
                            ->searchable()
                            ->helperText('Kategori untuk pengelompokan di laporan keuangan'),

                        Select::make('cash_flow_category')
                            ->label('Kategori Arus Kas')
                            ->options([
                                'cash_equivalent' => 'Kas / Setara Kas (untuk akun Kas dan Bank)',
                                'operating' => 'Operasi (transaksi operasional)',
                                'investing' => 'Investasi (transaksi investasi)',
                                'financing' => 'Pendanaan (transaksi pendanaan)',
                            ])
                            ->searchable()
                            ->helperText('⚠️ WAJIB diisi jika akun ini terlibat dalam transaksi KAS/BANK. Pilih "Kas / Setara Kas" hanya untuk akun Kas (1101) dan Bank (1102). Pilih Operasi/Investasi/Pendanaan untuk akun lain yang transaksinya berpasangan dengan Kas/Bank.'),
                    ])
                    ->columns(1),

                Section::make('Hierarki Akun')
                    ->description('Tentukan parent akun jika ini adalah sub-akun')
                    ->schema([
                        Select::make('parent_id')
                            ->label('Akun Induk')
                            ->relationship(
                                'parent',
                                'name',
                                modifyQueryUsing: function ($query, ?string $search, Get $get, Select $component) {
                                    if (Filament::getTenant()) {
                                        $query->forCooperative(Filament::getTenant()->getKey());
                                    } elseif ($cid = $get('cooperative_id')) {
                                        $query->forCooperative((int) $cid);
                                    }

                                    $record = $component->getRecord();
                                    if ($record instanceof ChartOfAccount) {
                                        $excludeIds = self::getExcludedIds($record);
                                        $query->whereNotIn('id', $excludeIds);
                                    }

                                    $query->where('is_active', true)
                                        ->orderBy('account_type')
                                        ->orderBy('code');
                                }
                            )
                            ->searchable()
                            ->preload()
                            ->getOptionLabelFromRecordUsing(fn($record) => "{$record->code} - {$record->name}")
                            ->helperText('Pilih akun induk jika ini adalah sub-akun. Kosongkan jika ini adalah akun utama.')
                            ->live()
                            ->afterStateUpdated(function (callable $set, $state) {
                                if ($state) {
                                    $parent = ChartOfAccount::find($state);
                                    if ($parent) {
                                        // Set level berdasarkan parent
                                        $set('level', $parent->level + 1);
                                        // Set account_type sama dengan parent
                                        $set('account_type', $parent->account_type);
                                        // Set normal_balance sama dengan parent
                                        $set('normal_balance', $parent->normal_balance);
                                    }
                                } else {
                                    $set('level', 1);
                                }
                            }),

                        TextInput::make('level')
                            ->label('Level Hierarki')
                            ->numeric()
                            ->default(1)
                            ->disabled()
                            ->helperText('Level otomatis dihitung berdasarkan parent'),

                        TextInput::make('order')
                            ->label('Urutan Tampil')
                            ->numeric()
                            ->default(0)
                            ->helperText('Urutan untuk sorting (angka lebih kecil muncul lebih dulu)'),
                    ])
                    ->columns(3),

                Section::make('Pengaturan')
                    ->schema([
                        Toggle::make('is_active')
                            ->label('Status Aktif')
                            ->default(true)
                            ->helperText('Nonaktifkan jika akun tidak digunakan lagi'),

                        Textarea::make('description')
                            ->label('Keterangan')
                            ->placeholder('Tambahkan keterangan atau catatan untuk akun ini')
                            ->maxLength(500)
                            ->rows(3),
                    ])
                    ->columns(1),
            ])
            ->columns(1);
    }

    /**
     * Get IDs yang harus di-exclude untuk mencegah circular reference
     */
    private static function getExcludedIds(ChartOfAccount $record): array
    {
        $excludeIds = [$record->id];

        // Tambahkan semua child IDs (recursive)
        $children = $record->children;
        foreach ($children as $child) {
            $excludeIds = array_merge($excludeIds, self::getExcludedIds($child));
        }

        return $excludeIds;
    }
}
