<?php

declare(strict_types=1);

namespace App\Filament\Resources\Consignments\Actions;

use App\Enums\ConsignmentCategory;
use App\Enums\ConsignmentScheme;
use App\Filament\Support\ConsignmentScreen;
use App\Models\Member;
use App\Services\Consignment\ConsignmentReceivingService;
use Closure;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Builder;

/** Isian yang dipakai beberapa layar titipan: pilihan penitip, keterangan barang, dan harga. */
final class ConsignmentForms
{
    private const UNITS = ['bungkus', 'pcs', 'buah', 'botol', 'kotak', 'toples', 'ikat', 'pack', 'pasang', 'lembar', 'set'];

    /** @param  Closure(Builder): Builder|null  $scope  Batasi anggota yang tampil. */
    public static function consignorSelect(?Closure $scope = null): Select
    {
        $query = fn (): Builder => ($scope ?? fn (Builder $query): Builder => $query)(
            Member::query()->where('cooperative_id', ConsignmentScreen::cooperativeId()),
        );
        $label = fn (Member $member): string => "{$member->full_name} · {$member->member_number}";
        $options = fn (Builder $members): array => $members
            ->orderBy('full_name')
            ->limit(30)
            ->get()
            ->mapWithKeys(fn (Member $member): array => [$member->id => $label($member)])
            ->all();

        return Select::make('member_id')
            ->label('Penitip')
            ->required()
            ->live()
            ->searchable()
            ->options(fn (): array => $options($query()))
            ->getSearchResultsUsing(function (string $search) use ($query, $options): array {
                $like = '%'.addcslashes($search, '%_\\').'%';

                return $options($query()->where(fn (Builder $members) => $members->where('full_name', 'like', $like)->orWhere('member_number', 'like', $like)));
            })
            ->getOptionLabelUsing(fn ($value): ?string => ($member = $query()->find($value)) ? $label($member) : null);
    }

    /** @return array<int, mixed> */
    public static function details(bool $editing = false): array
    {
        return [
            Grid::make(2)->schema([
                TextInput::make('name')->label('Nama barang')->placeholder('Contoh: Keripik Singkong Bu Siti')->required()->maxLength(200),
                Select::make('category')
                    ->label('Jenis barang')
                    ->options(ConsignmentCategory::options())
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn (Set $set, ?string $state) => $set('expiry_alert_days', ConsignmentCategory::tryFrom((string) $state)?->defaultAlertDays()))
                    ->helperText(fn (Get $get): ?string => ($category = self::category($get)) ? "Dihitung {$category->scheduleLabel()}." : null),
                Toggle::make('is_weighed')
                    ->label('Dijual per berat (timbangan)')
                    ->helperText('Harga diisi per kg, kasir mengetik beratnya.')
                    ->live()
                    ->visible(! $editing),
                Select::make('unit')
                    ->label('Satuan')
                    ->options(array_combine(self::UNITS, array_map(ucfirst(...), self::UNITS)))
                    ->default('bungkus')
                    ->required()
                    ->visible(fn (Get $get): bool => ! $editing && ! $get('is_weighed')),
                TextInput::make('barcode')
                    ->label('Barcode')
                    ->maxLength(100)
                    ->helperText('Kosongkan bila barangnya tidak punya barcode; aplikasi membuat kodenya.'),
                TextInput::make('expiry_alert_days')
                    ->label('Peringatan sebelum kedaluwarsa')
                    ->suffix('hari')
                    ->integer()
                    ->minValue(0)
                    ->maxValue(365)
                    ->default(7)
                    ->required()
                    ->helperText('Isi 0 untuk memperingatkan pada hari yang sama.'),
                TextInput::make('food_permit_number')
                    ->label('Nomor SPP-IRT')
                    ->maxLength(60)
                    ->helperText('Wajib untuk makanan yang tahan lebih dari '.ConsignmentReceivingService::PERMIT_FREE_SHELF_DAYS.' hari.')
                    ->visible(fn (Get $get): bool => (bool) self::category($get)?->isProcessedFood()),
                TextInput::make('halal_number')->label('Nomor halal')->maxLength(60)->helperText('Boleh dikosongkan.'),
            ]),
        ];
    }

    /**
     * Isian harga dan bagi hasil.
     *
     * @param  Closure(Get): bool  $isWeighed
     * @return array<int, mixed>
     */
    public static function prices(Closure $isWeighed): array
    {
        $isPercent = fn (Get $get): bool => $get('scheme') === ConsignmentScheme::Percent->value;
        $perUnit = fn (Get $get): string => $isWeighed($get) ? 'per kg' : 'per satuan';

        return [
            ToggleButtons::make('scheme')
                ->label('Bagi hasil')
                ->options(ConsignmentScheme::options())
                ->default(ConsignmentScheme::Margin->value)
                ->inline()
                ->required()
                ->live()
                ->helperText('Selisih harga: penitip menentukan harga dasarnya. Komisi: koperasi memotong dari harga jual.'),
            Grid::make(2)->schema([
                // Rupiah memakai pemisah ribuan, persen tidak; hanya salah satunya yang tampil dan terkirim.
                self::moneyInput('value', 'Harga dasar penitip')
                    ->key('value_rupiah')
                    ->label(fn (Get $get): string => (ConsignmentScheme::tryFrom((string) $get('scheme')) ?? ConsignmentScheme::Margin)->valueLabel())
                    ->suffix($perUnit)
                    ->minValue(0)
                    ->required()
                    ->hidden($isPercent),
                TextInput::make('value')
                    ->key('value_percent')
                    ->label(ConsignmentScheme::Percent->valueLabel())
                    ->suffix('%')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(99.99)
                    ->required()
                    ->visible($isPercent),
                self::moneyInput('selling_price', 'Harga jual')->suffix($perUnit)->required(),
                self::moneyInput('member_selling_price', 'Harga untuk anggota')->helperText('Kosongkan bila sama dengan harga jual.'),
            ]),
            Section::make('Harga bertingkat dan satuan lain')
                ->description('Boleh dikosongkan. Potongannya ditanggung koperasi, jadi harganya tidak boleh di bawah hak penitip.')
                ->collapsed()
                ->compact()
                ->hidden($isWeighed)
                ->schema([
                    self::tiers(),
                    Repeater::make('extra_units')
                        ->label('Satuan lain')
                        ->addActionLabel('Tambah satuan, mis. dus')
                        ->defaultItems(0)
                        ->columns(2)
                        ->schema([
                            TextInput::make('id')->hidden()->dehydratedWhenHidden(),
                            TextInput::make('label')->label('Nama satuan')->placeholder('Dus isi 12')->required()->maxLength(100),
                            TextInput::make('conversion_factor')->label('Isi')->integer()->minValue(2)->required(),
                            self::moneyInput('selling_price', 'Harga jual')->required(),
                            self::moneyInput('member_selling_price', 'Harga untuk anggota'),
                            self::tiers()->columnSpanFull(),
                        ]),
                ]),
        ];
    }

    private static function tiers(): Repeater
    {
        return Repeater::make('tiers')
            ->label('Harga bertingkat')
            ->addActionLabel('Tambah harga bertingkat')
            ->defaultItems(0)
            ->columns(3)
            ->schema([
                TextInput::make('min_quantity')->label('Beli minimal')->integer()->minValue(2)->required(),
                self::moneyInput('price', 'Harga')->required(),
                self::moneyInput('member_price', 'Harga anggota'),
            ]);
    }

    private static function moneyInput(string $name, string $label): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->prefix('Rp')
            ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
            ->numeric()
            ->minValue(1);
    }

    private static function category(Get $get): ?ConsignmentCategory
    {
        $category = $get('category');

        return $category instanceof ConsignmentCategory ? $category : ConsignmentCategory::tryFrom((string) $category);
    }
}
