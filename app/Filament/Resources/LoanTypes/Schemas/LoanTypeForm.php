<?php

namespace App\Filament\Resources\LoanTypes\Schemas;

use App\Models\LoanType;
use App\Services\LoanTypeService;
use App\Support\CurrencyInputHelper;
use App\Support\LoanScheduleCalculator;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\Rules\Unique;

class LoanTypeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Hidden::make('admin_fee_type')->default('nominal'),
                Hidden::make('provision_fee_type')->default('nominal'),
                Hidden::make('other_fee_type')->default('nominal'),

                // Card 1: Nama & Kode
                Section::make('Informasi Dasar')
                    ->icon('heroicon-o-identification')
                    ->description('Informasi dasar jenis pinjaman')
                    ->schema([
                        TextInput::make('name')
                            ->label('Nama Jenis Pinjaman')
                            ->placeholder('Contoh: Pinjaman Usaha')
                            ->required()
                            ->maxLength(255)
                            ->unique(
                                table: 'loan_types',
                                column: 'name',
                                ignoreRecord: true,
                                modifyRuleUsing: fn (Unique $rule) => $rule
                                    ->where('cooperative_id', Filament::getTenant()?->id ?? Auth::user()?->cooperative_id)
                                    ->whereNull('deleted_at'),
                            )
                            ->validationMessages(['unique' => 'Nama jenis pinjaman sudah digunakan di koperasi ini.']),
                        TextInput::make('code')
                            ->label('Kode Jenis Pinjaman')
                            ->placeholder('Contoh: PJ')
                            ->extraInputAttributes(['class' => 'uppercase'])
                            ->dehydrateStateUsing(fn (?string $state): ?string => $state === null ? null : mb_strtoupper(trim($state)))
                            ->live(onBlur: true)
                            ->helperText(function (Get $get, $context, $record): ?string {
                                if ($context === 'edit') {
                                    return null;
                                }

                                $cooperativeId = Filament::getTenant()?->id ?? Auth::user()?->cooperative_id;
                                $code = $get('code') ? mb_strtoupper(trim((string) $get('code'))) : null;

                                if (! $cooperativeId || ! $code) {
                                    return null;
                                }

                                $trashed = app(LoanTypeService::class)->findTrashedByCode((int) $cooperativeId, $code);

                                if ($trashed) {
                                    return "Kode \"{$code}\" pernah dipakai (\"{$trashed->name}\"). Menyimpan akan memulihkan data tersebut.";
                                }

                                return null;
                            })
                            ->rules([
                                'required',
                                // Custom unique rule for code per cooperative
                                fn ($context, $record) => function ($attribute, $value, $fail) use ($context, $record) {
                                    $cooperativeId = Filament::getTenant()?->id ?? Auth::user()?->cooperative_id;

                                    // Get record ID saat edit
                                    $recordId = ($context === 'edit' && $record?->id) ? $record->id : null;

                                    $query = LoanType::query()
                                        ->where('cooperative_id', $cooperativeId)
                                        ->where('code', mb_strtoupper(trim((string) $value)));

                                    // Exclude current record saat edit
                                    if ($recordId) {
                                        $query->where('id', '!=', $recordId);
                                    }

                                    if ($query->exists()) {
                                        $fail('Kode Jenis Pinjaman sudah digunakan di koperasi ini.');
                                    }
                                },
                            ])
                            ->required()
                            ->maxLength(255),
                    ])->columns(2)->columnSpanFull(),

                // Card 2: Jumlah & Tarif
                Section::make('Jumlah & Tarif')
                    ->icon('heroicon-o-currency-dollar')
                    ->description('Jumlah pinjaman dan tarif yang berlaku')
                    ->schema([
                        TextInput::make('min_amount')
                            ->live(onBlur: true)
                            ->label('Jumlah Minimum')
                            ->placeholder('Contoh: 100.000')
                            ->prefix('Rp')
                            ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                            ->minValue(0)
                            ->required()
                            ->numeric(),
                        TextInput::make('max_amount')
                            ->live(onBlur: true)
                            ->label('Jumlah Maksimum')
                            ->placeholder('Contoh: 5.000.000')
                            ->prefix('Rp')
                            ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                            ->minValue(0)
                            ->gte('min_amount')
                            ->validationMessages(['gte' => 'Jumlah maksimum tidak boleh lebih kecil dari jumlah minimum.'])
                            ->required()
                            ->numeric(),
                        TextInput::make('min_term_months')
                            ->live(onBlur: true)
                            ->label('Tenor Minimum (Bulan)')
                            ->placeholder('Kosongkan bila tanpa batas')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(60),
                        TextInput::make('max_term_months')
                            ->live(onBlur: true)
                            ->label('Tenor Maksimum (Bulan)')
                            ->placeholder('Kosongkan bila tanpa batas')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(60)
                            ->gte('min_term_months'),
                        TextInput::make('max_savings_multiplier')
                            ->label('Plafon Maksimum (Kelipatan Simpanan)')
                            ->placeholder('Contoh: 3 (kosongkan untuk menonaktifkan)')
                            ->suffix('x total simpanan')
                            ->numeric()
                            ->minValue(0.01)
                            ->helperText('Total pinjaman berjalan anggota tidak boleh melebihi kelipatan ini dari total simpanannya.'),
                        TextInput::make('interest_rate')
                            ->live(onBlur: true)
                            ->label('Bunga Per Bulan')
                            ->placeholder('Contoh: 1,5')
                            ->suffix('%')
                            ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 2)
                            ->required()
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(2)
                            ->validationMessages(['max' => 'Bunga per bulan maksimal 2%.'])
                            ->helperText('Maksimal 2% per bulan (batas yang ditetapkan). Gunakan koma untuk desimal, contoh: 1,6'),
                        ...self::feeInputs('admin', 'Biaya Administrasi', 'Contoh: 10.000', 'Contoh: 1', valueField: 'admin_fee'),
                        TextInput::make('penalty_rate')
                            ->label('Denda Keterlambatan (% per bulan)')
                            ->placeholder('Contoh: 5 atau 2,5')
                            ->suffix('%')
                            ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 2)
                            ->required()
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(100)
                            ->helperText('Dikenakan per bulan keterlambatan, dihitung dari nilai angsuran (bulan berjalan dihitung penuh). Gunakan koma untuk desimal.'),

                        ...self::feeInputs('provision', 'Biaya Provisi', 'Contoh: 10.000', 'Contoh: 2,5'),
                        ...self::feeInputs('other', 'Biaya Lain-Lain', 'Contoh: 5.000', 'Contoh: 1,6'),
                    ])->columns(2)->columnSpanFull(),

                // Card 2b: Simulasi
                Section::make('Simulasi Pinjaman')
                    ->icon('heroicon-o-calculator')
                    ->description('Gambaran angsuran dan jumlah diterima anggota dengan tarif di atas. Hanya contoh, tidak disimpan.')
                    ->schema([
                        Placeholder::make('simulation')
                            ->hiddenLabel()
                            ->content(fn (Get $get): HtmlString|string => self::simulation(fn (string $field): mixed => $get($field))),
                    ])->columnSpanFull(),
                // Card 3: Dokumen & Keterangan
                Section::make('Dokumen & Keterangan')
                    ->icon('heroicon-o-document-text')
                    ->description('Dokumen yang diperlukan dan keterangan tambahan')
                    ->schema([
                        KeyValue::make('required_documents')
                            ->label('Dokumen yang Diperlukan')
                            ->keyLabel('Nama Dokumen')
                            ->valueLabel('Deskripsi')
                            ->addActionLabel('Tambah Dokumen')
                            ->helperText('Ditampilkan sebagai daftar persyaratan di aplikasi anggota. Dokumen jaminan diunggah pada pengajuan pinjaman.'),
                        Textarea::make('description')
                            ->label('Keterangan')
                            ->placeholder('Contoh: Pinjaman untuk pembelian barang, pencairan pinjaman, dll.')
                            ->maxLength(500)
                            ->rows(3),
                    ])->columnSpanFull(),
            ]);
    }

    /**
     * Contoh perhitungan: pokok Rp 5.000.000 (dibatasi rentang jenis ini) dan tenor 12 bulan (dibatasi rentang tenor).
     */
    public static function simulation(callable $get): HtmlString|string
    {
        $rate = CurrencyInputHelper::parseRupiah($get('interest_rate'));
        $min = CurrencyInputHelper::parseRupiah($get('min_amount'));
        $max = CurrencyInputHelper::parseRupiah($get('max_amount'));

        if ($rate <= 0 || $max <= 0) {
            return 'Isi jumlah maksimum dan bunga untuk melihat simulasi.';
        }

        $amount = min(max(5000000.0, $min), $max);
        $term = min(max(12, (int) ($get('min_term_months') ?: 1)), (int) ($get('max_term_months') ?: 60));

        $totals = LoanScheduleCalculator::totals($amount, $term, $rate);
        $provision = LoanScheduleCalculator::feeAmount($amount, CurrencyInputHelper::parseRupiah($get('provision_fee_value')), (string) ($get('provision_fee_type') ?? 'nominal'));
        $other = LoanScheduleCalculator::feeAmount($amount, CurrencyInputHelper::parseRupiah($get('other_fee_value')), (string) ($get('other_fee_type') ?? 'nominal'));
        $admin = LoanScheduleCalculator::feeAmount($amount, CurrencyInputHelper::parseRupiah($get('admin_fee')), (string) ($get('admin_fee_type') ?? 'nominal'));
        $received = $amount - $admin - $provision - $other;

        $rp = fn (float $value): string => 'Rp '.number_format($value, 0, ',', '.');

        return new HtmlString(
            '<p>Pinjaman <b>'.$rp($amount).'</b> selama <b>'.$term.' bulan</b>:</p><ul class="list-disc ps-5">'
            .'<li>Angsuran per bulan: <b>'.$rp($totals['monthly_payment']).'</b> (pokok '.$rp($totals['principal_per_month']).' + bunga '.$rp($totals['interest_per_month']).')</li>'
            .'<li>Total dibayar anggota: <b>'.$rp($totals['total_payment']).'</b></li>'
            .'<li>Biaya dipotong: '.$rp($admin + $provision + $other).' (admin '.$rp($admin).', provisi '.$rp($provision).', lain-lain '.$rp($other).')</li>'
            .'<li>Diterima anggota: <b>'.$rp($received).'</b></li></ul>'
        );
    }

    /**
     * Satu isian biaya yang bisa berupa nominal (Rp) atau persen (%); tombol di kanan menukar jenisnya.
     *
     * @return list<TextInput>
     */
    private static function feeInputs(string $name, string $label, string $nominalPlaceholder, string $percentPlaceholder, ?string $valueField = null): array
    {
        $typeField = "{$name}_fee_type";
        $valueField ??= "{$name}_fee_value";

        $toggle = fn (): Action => Action::make("toggle_{$name}_fee_type")
            ->icon('heroicon-m-arrows-right-left')
            ->tooltip('Ganti jenis biaya: nominal (Rp) ⇄ persentase (%)')
            ->action(function (Get $get, Set $set) use ($typeField, $valueField): void {
                $set($typeField, ($get($typeField) ?? 'nominal') === 'nominal' ? 'percentage' : 'nominal');
                $set($valueField, null);
            });

        return [
            TextInput::make($valueField)
                ->live(onBlur: true)
                ->label("{$label} (Rp)")
                ->placeholder($nominalPlaceholder)
                ->prefix('Rp')
                ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                ->minValue(0)
                ->required(fn (Get $get): bool => ($get($typeField) ?? 'nominal') === 'nominal')
                ->numeric()
                ->visible(fn (Get $get): bool => ($get($typeField) ?? 'nominal') === 'nominal')
                ->suffixAction($toggle())
                ->helperText('Nominal tetap dalam Rupiah. Klik ikon panah di kanan untuk memakai persentase.'),
            TextInput::make($valueField)
                ->live(onBlur: true)
                ->label("{$label} (% dari pokok)")
                ->placeholder($percentPlaceholder)
                ->suffix('%')
                ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 2)
                ->minValue(0)
                ->maxValue(100)
                ->required(fn (Get $get): bool => $get($typeField) === 'percentage')
                ->numeric()
                ->visible(fn (Get $get): bool => $get($typeField) === 'percentage')
                ->suffixAction($toggle())
                ->helperText('Persentase dari pokok pinjaman. Klik ikon panah di kanan untuk memakai nominal Rupiah.'),
        ];
    }
}
