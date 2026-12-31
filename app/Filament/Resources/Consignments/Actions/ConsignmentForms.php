<?php

declare(strict_types=1);

namespace App\Filament\Resources\Consignments\Actions;

use App\Enums\ConsignmentCategory;
use App\Enums\SupplierType;
use App\Filament\Support\ConsignmentScreen;
use App\Models\Member;
use App\Models\Supplier;
use App\Services\Consignment\ConsignmentAccess;
use App\Services\Consignment\ConsignmentProductService;
use App\Services\Consignment\ConsignmentReceivingService;
use App\Services\Consignment\SupplierService;
use App\Support\CurrencyInputHelper;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Builder;

/** Isian yang dipakai beberapa layar titipan: pilihan penitip, keterangan barang, dan harga. */
final class ConsignmentForms
{
    /** Satuan yang boleh dipilih untuk barang titipan, dengan penjelasannya. */
    private const UNITS = [
        'pcs' => ['Pcs', 'barang satuan'],
        'pack' => ['Pack', 'barang dalam kemasan'],
        'pasang' => ['Pasang', 'barang berpasangan'],
        'set' => ['Set', 'kumpulan barang sebagai satu kesatuan'],
        'lembar' => ['Lembar', 'barang berbentuk lembaran'],
        ConsignmentProductService::WEIGHED_UNIT => ['Kg', 'berat kilogram'],
        'gram' => ['Gram', 'berat gram'],
        'liter' => ['Liter', 'volume cairan'],
        'meter' => ['Meter', 'panjang barang'],
        'roll' => ['Roll', 'barang berbentuk gulungan'],
    ];

    /** Bagian koperasi bawaan, persen dari bagian penitip. */
    private const MARKUP_PERCENT = 20;

    /**
     * Pilihan penitip, dengan tanda anggota atau bukan di tiap namanya.
     *
     * @param  Closure(Builder): Builder|null  $scope  Batasi supplier yang tampil.
     */
    private static function supplierSelect(?Closure $scope = null): Select
    {
        $query = fn (): Builder => ($scope ?? fn (Builder $query): Builder => $query)(
            Supplier::query()->with('member')->where('cooperative_id', ConsignmentScreen::cooperativeId()),
        );
        $label = fn (Supplier $supplier): string => "{$supplier->name} · {$supplier->membershipLabel()}";
        $options = fn (Builder $suppliers): array => $suppliers
            ->orderBy('name')
            ->limit(30)
            ->get()
            ->mapWithKeys(fn (Supplier $supplier): array => [$supplier->id => $label($supplier)])
            ->all();

        return Select::make('supplier_id')
            ->label('Penitip (Supplier)')
            ->required()
            ->live()
            ->searchable()
            ->options(fn (): array => $options($query()))
            ->getSearchResultsUsing(function (string $search) use ($query, $options): array {
                $like = '%'.addcslashes($search, '%_\\').'%';

                return $options($query()->where(fn (Builder $suppliers) => $suppliers
                    ->where('name', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('identity_number', 'like', $like)));
            })
            ->getOptionLabelUsing(fn ($value): ?string => ($supplier = $query()->find($value)) ? $label($supplier) : null);
    }

    /** Pilihan supplier aktif untuk barang baru; supplier yang belum terdaftar bisa ditambahkan langsung. */
    public static function activeSupplierSelect(): Select
    {
        return self::supplierSelect(fn (Builder $query): Builder => $query->active())
            ->createOptionForm(fn (): ?array => ConsignmentScreen::allows(ConsignmentAccess::PERMISSION_MANAGE_TERMS) ? self::supplier() : null)
            ->createOptionModalHeading('Tambah supplier')
            ->createOptionAction(fn (Action $action): Action => $action->modalWidth('2xl')->modalSubmitActionLabel('Simpan supplier'))
            ->createOptionUsing(fn (array $data): int => ConsignmentScreen::attempt(
                'Supplier belum disimpan',
                fn (): int => app(SupplierService::class)->save(ConsignmentScreen::cooperativeId(), $data, ConsignmentScreen::user())->id,
            ));
    }

    /** @return array<int, mixed> */
    public static function supplier(): array
    {
        $type = fn (Get $get): SupplierType => $get('type') instanceof SupplierType
            ? $get('type')
            : SupplierType::tryFrom((string) $get('type')) ?? SupplierType::Individual;

        return [
            Radio::make('type')
                ->label('Jenis supplier')
                ->options(SupplierType::options())
                ->default(SupplierType::Individual->value)
                ->inline()
                ->required()
                ->live(),
            Grid::make(2)->schema([
                TextInput::make('identity_number')
                    ->label(fn (Get $get): string => $type($get)->identityLabel())
                    ->helperText(fn (Get $get): string => $type($get)->identityLength().' angka.')
                    ->required()
                    ->maxLength(30)
                    ->extraInputAttributes(['inputmode' => 'numeric']),
                TextInput::make('name')
                    ->label(fn (Get $get): string => $type($get)->nameLabel())
                    ->required()
                    ->maxLength(200),
                TextInput::make('phone')
                    ->label(fn (Get $get): string => $type($get) === SupplierType::Business ? 'Nomor HP PIC' : 'Nomor HP')
                    ->tel()
                    ->telRegex('/^\+?[\d\s\-]{8,20}$/')
                    ->required()
                    ->maxLength(20),
                TextInput::make('email')
                    ->label(fn (Get $get): string => $type($get) === SupplierType::Business ? 'Email PIC' : 'Email')
                    ->helperText(fn (Get $get): ?string => $type($get) === SupplierType::Individual ? 'Boleh dikosongkan.' : null)
                    ->email()
                    ->required(fn (Get $get): bool => $type($get) === SupplierType::Business)
                    ->maxLength(255),
            ]),
            Checkbox::make('is_member')
                ->label('Supplier ini anggota koperasi')
                ->helperText('No. KTP yang sama dengan anggota aktif otomatis ditandai Anggota.')
                ->live()
                ->visible(fn (Get $get): bool => $type($get) === SupplierType::Individual),
            Select::make('member_id')
                ->label('Pilih anggota')
                ->placeholder('Cari nama atau nomor anggota')
                ->selectablePlaceholder(false)
                ->helperText('Data di atas yang masih kosong ikut terisi. Anggota bisa dibayar ke Simpanan Sukarela.')
                ->required()
                ->visible(fn (Get $get): bool => $type($get) === SupplierType::Individual && $get('is_member'))
                ->searchable()
                ->live()
                ->getSearchResultsUsing(function (string $search): array {
                    $like = '%'.addcslashes($search, '%_\\').'%';

                    return self::members()
                        ->where('membership_status', 'active')
                        ->where(fn (Builder $members) => $members->where('full_name', 'like', $like)->orWhere('member_number', 'like', $like))
                        ->orderBy('full_name')
                        ->limit(30)
                        ->get()
                        ->mapWithKeys(fn (Member $member): array => [$member->id => self::memberLabel($member)])
                        ->all();
                })
                ->getOptionLabelUsing(fn ($value): ?string => ($member = self::members()->withTrashed()->find($value)) ? self::memberLabel($member) : null)
                ->afterStateUpdated(function (Get $get, Set $set, $state, $old): void {
                    $member = filled($state) ? self::members()->find($state) : null;

                    if (! $member) {
                        return;
                    }

                    $previous = filled($old) ? self::members()->withTrashed()->find($old) : null;

                    // Ketikan pengurus tidak ditimpa; isian dari anggota yang dipilih sebelumnya ikut diganti.
                    foreach (['name' => 'full_name', 'identity_number' => 'nik', 'phone' => 'phone'] as $field => $column) {
                        if (blank($get($field)) || ($previous && (string) $get($field) === (string) $previous->{$column})) {
                            $set($field, $member->{$column});
                        }
                    }
                }),
        ];
    }

    /** @return array<int, mixed> */
    public static function details(bool $editing = false): array
    {
        return [
            Grid::make(2)->schema([
                TextInput::make('name')->label('Nama barang')->placeholder('Contoh: Keripik Singkong Bu Siti')->required()->maxLength(200),
                Select::make('category')
                    ->label('Kategori barang')
                    ->options(ConsignmentCategory::options())
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn (Set $set, ?string $state) => $set('expiry_alert_days', ConsignmentCategory::tryFrom((string) $state)?->defaultAlertDays()))
                    ->helperText(fn (Get $get): ?string => ($category = self::category($get)) ? "Dihitung {$category->scheduleLabel()}." : null),
                Select::make('unit')
                    ->label('Satuan')
                    ->options(self::unitOptions())
                    ->native(false)
                    ->allowHtml()
                    ->selectablePlaceholder(false)
                    ->default('pcs')
                    ->required()
                    ->live()
                    ->helperText(fn (Get $get): ?string => self::isWeighed($get) ? 'Harga diisi per kg. Kasir memasukkan beratnya.' : null)
                    ->visible(! $editing),
                TextInput::make('barcode')
                    ->label('Barcode')
                    ->maxLength(100)
                    ->helperText('Kosongkan jika tidak ada. Kode dibuat otomatis.'),
                TextInput::make('expiry_alert_days')
                    ->label('Peringatan sebelum kedaluwarsa')
                    ->suffix('hari')
                    ->integer()
                    ->minValue(0)
                    ->maxValue(365)
                    ->default(7)
                    ->required()
                    ->helperText('Isi 0 untuk memperingatkan pada hari yang sama.')
                    ->visible(fn (Get $get): bool => self::category($get)?->requiresExpiryDate() ?? true),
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
     * Isian harga. Cukup isi bagian penitip: bagian koperasi dan harga jual terhitung, dan tetap boleh diubah.
     * Yang disimpan hanya harga jual dan bagian penitip.
     *
     * @return array<int, mixed>
     */
    public static function prices(): array
    {
        $perUnit = fn (Get $get): string => self::isWeighed($get) ? 'per kg' : 'per satuan';

        return [
            Grid::make(['default' => 1, 'md' => 2])->schema([
                self::moneyInput('selling_price', 'Harga jual')
                    ->suffix($perUnit)
                    ->required()
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::completeShares($get, $set, 'selling_price')),
                self::moneyInput('value', 'Bagian penitip')
                    ->suffix($perUnit)
                    ->required()
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::completeShares($get, $set, 'value'))
                    ->helperText('Cukup isi bagian ini. Harga lainnya dihitung otomatis.'),
                self::moneyInput('cooperative_share', 'Bagian koperasi')
                    ->minValue(0)
                    ->suffix($perUnit)
                    ->live(onBlur: true)
                    ->dehydrated(false)
                    ->afterStateHydrated(fn (Get $get, Set $set) => self::completeShares($get, $set, 'value'))
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::completeShares($get, $set, 'cooperative_share'))
                    ->helperText(fn (Get $get): string => self::shareNote($get)),
                self::moneyInput('member_selling_price', 'Harga anggota')->helperText('Kosongkan bila sama dengan harga jual.'),
            ]),
            Section::make('Harga bertingkat dan satuan lain')
                ->description('Boleh dikosongkan. Potongan harga ditanggung koperasi, sehingga harga tidak boleh di bawah bagian penitip.')
                ->collapsed()
                ->compact()
                ->hidden(fn (Get $get): bool => self::isWeighed($get))
                ->schema([
                    self::tiers(),
                    Repeater::make('extra_units')
                        ->label('Satuan lain')
                        ->addActionLabel('Tambah satuan, misalnya dus')
                        ->defaultItems(0)
                        ->columns(2)
                        ->schema([
                            TextInput::make('id')->hidden()->dehydratedWhenHidden(),
                            TextInput::make('label')->label('Nama satuan')->placeholder('Dus isi 12')->required()->maxLength(100),
                            TextInput::make('conversion_factor')->label('Isi')->integer()->minValue(2)->required(),
                            self::moneyInput('selling_price', 'Harga jual')->required(),
                            self::moneyInput('member_selling_price', 'Harga anggota'),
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

    /**
     * Lengkapi angka lain setelah salah satunya diubah. Bagian penitip adalah patokannya: mengubah harga jual atau
     * bagian koperasi tidak mengurangi bagian penitip yang sudah terisi.
     */
    private static function completeShares(Get $get, Set $set, string $changed): void
    {
        $price = self::amount($get('selling_price'));
        $payable = self::amount($get('value'));
        $share = self::amount($get('cooperative_share'));

        if ($changed === 'value') {
            if ($payable === null) {
                return;
            }

            // Harga jual yang ditentukan sendiri dipertahankan; yang masih hasil hitungan 20% ikut dihitung ulang.
            $followsMarkup = $price === null || ($share !== null && $share === self::markup($price - $share));

            if ($price === null && $share !== null) {
                $set('selling_price', $payable + $share);
            } elseif ($followsMarkup) {
                $set('cooperative_share', self::markup($payable));
                $set('selling_price', $payable + self::markup($payable));
            } else {
                $set('cooperative_share', self::difference($price, $payable));
            }

            return;
        }

        if ($changed === 'selling_price' && $price !== null) {
            if ($payable !== null) {
                $set('cooperative_share', self::difference($price, $payable));
            } elseif ($share !== null) {
                $set('value', self::difference($price, $share));
            }
        }

        if ($changed === 'cooperative_share' && $share !== null) {
            if ($payable !== null) {
                $set('selling_price', $payable + $share);
            } elseif ($price !== null) {
                $set('value', self::difference($price, $share));
            }
        }
    }

    /** Bagian koperasi bawaan, dihitung dari bagian penitip. */
    private static function markup(int $payable): int
    {
        return (int) round($payable * self::MARKUP_PERCENT / 100);
    }

    /** Kosong berarti belum diisi; nol tetap dihitung sebagai angka. */
    private static function amount(mixed $state): ?int
    {
        return blank($state) ? null : (int) round(CurrencyInputHelper::parseRupiah($state));
    }

    /** Dikosongkan bila hasilnya minus: isian rupiah tidak menampilkan angka negatif. */
    private static function difference(int $price, int $part): ?int
    {
        return $price >= $part ? $price - $part : null;
    }

    /** Contoh: "20% dari bagian penitip." */
    private static function shareNote(Get $get): string
    {
        $price = self::amount($get('selling_price'));
        $payable = self::amount($get('value'));
        $share = self::amount($get('cooperative_share'));

        if ($price !== null && max($payable ?? 0, $share ?? 0) > $price) {
            return 'Bagian penitip atau bagian koperasi lebih besar dari harga jual. Mohon periksa kembali.';
        }

        if ($payable === null || $payable <= 0 || $share === null) {
            return 'Terisi otomatis '.self::MARKUP_PERCENT.'%, dapat diubah.';
        }

        $percent = rtrim(rtrim(number_format($share / $payable * 100, 1, ',', '.'), '0'), ',');

        return "{$percent}% dari bagian penitip.";
    }

    /**
     * Nama satuan dengan penjelasan yang lebih kecil dan pudar di belakangnya.
     *
     * @return array<string, string>
     */
    private static function unitOptions(): array
    {
        return array_map(
            fn (array $unit): string => "{$unit[0]} <span class=\"text-xs text-gray-400 dark:text-gray-500\">({$unit[1]})</span>",
            self::UNITS,
        );
    }

    /** Barang baru dilihat dari satuannya; barang yang sudah terdaftar dari penandanya. */
    private static function isWeighed(Get $get): bool
    {
        return $get('unit') === ConsignmentProductService::WEIGHED_UNIT || (bool) $get('is_weighed');
    }

    private static function members(): Builder
    {
        return Member::query()->where('cooperative_id', ConsignmentScreen::cooperativeId());
    }

    private static function memberLabel(Member $member): string
    {
        return "{$member->full_name} · {$member->member_number}";
    }

    private static function category(Get $get): ?ConsignmentCategory
    {
        $category = $get('category');

        return $category instanceof ConsignmentCategory ? $category : ConsignmentCategory::tryFrom((string) $category);
    }
}
