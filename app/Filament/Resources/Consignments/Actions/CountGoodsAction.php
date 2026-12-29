<?php

declare(strict_types=1);

namespace App\Filament\Resources\Consignments\Actions;

use App\Filament\Support\ConsignmentScreen;
use App\Models\ConsignmentCount;
use App\Models\ConsignmentEntry;
use App\Models\Product;
use App\Services\Consignment\ConsignmentAccess;
use App\Services\Consignment\ConsignmentCountService;
use App\Services\Consignment\ConsignmentReportService;
use App\Services\Consignment\ConsignmentSettlementService;
use App\Support\ConsignmentQuantity;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;

/** Hitung sisa: ketik jumlah di rak, lalu isi sebab untuk yang kurang. */
final class CountGoodsAction
{
    public static function make(): Action
    {
        return Action::make('countGoods')
            ->label('Hitung sisa')
            ->icon(Heroicon::OutlinedClipboardDocumentCheck)
            ->visible(fn (): bool => ConsignmentScreen::allows(ConsignmentAccess::PERMISSION_RECEIVE))
            ->modalHeading('Hitung sisa barang')
            ->modalDescription('Pastikan penjualan kasir offline sudah terkirim dan semua titip masuk sudah dicatat.')
            ->modalWidth('5xl')
            ->modalSubmitActionLabel('Simpan hitungan')
            ->modalCancelActionLabel('Batal')
            ->fillForm(fn (): array => ['idempotency_key' => (string) Str::uuid(), 'reason' => ConsignmentCount::REASON_PERIOD_END])
            ->schema([
                Hidden::make('idempotency_key'),
                ConsignmentForms::supplierSelect(fn ($query) => $query->where(fn ($suppliers) => $suppliers
                    ->whereIn('id', Product::query()->consigned()->where('stock_quantity', '>', 0)->select('supplier_id'))
                    ->orWhereIn('id', ConsignmentEntry::query()->uncounted()->select('supplier_id'))))
                    ->afterStateUpdated(fn (Set $set, $state) => $set('items', self::rows($state))),
                ToggleButtons::make('reason')
                    ->label('Alasan menghitung')
                    ->options(ConsignmentCount::reasonLabels())
                    ->inline()
                    ->required()
                    ->live()
                    ->helperText(fn (Get $get): string => $get('reason') === ConsignmentCount::REASON_PAYOUT
                        ? 'Sisanya tetap dijual sampai akhir periode, kecuali yang diminta kembali.'
                        : 'Semua yang tidak laku dicatat sebagai Retur Konsinyasi.'),
                Repeater::make('items')
                    ->label('Barang')
                    ->visible(fn (Get $get): bool => filled($get('supplier_id')))
                    ->addable(false)
                    ->reorderable(false)
                    ->minItems(1)
                    ->columns(4)
                    ->itemLabel(fn (array $state): string => ($state['name'] ?? '').' · catatan: '.($state['expected_label'] ?? '').($state['due_label'] ?? ''))
                    ->schema([
                        Hidden::make('product_id'),
                        Hidden::make('expected'),
                        Hidden::make('name'),
                        Hidden::make('expected_label'),
                        Hidden::make('due_label'),
                        Hidden::make('unit'),
                        Hidden::make('scale'),
                        self::quantity('shelf', 'Layak jual di rak')->required()->live(onBlur: true),
                        ...array_map(
                            fn (string $key, string $label): TextInput => self::quantity($key, ucfirst($label))->visible(fn (Get $get): bool => self::missing($get) > 0),
                            array_keys(ConsignmentCountService::CAUSES),
                            ConsignmentCountService::CAUSES,
                        ),
                        self::quantity('returned', 'Diminta kembali')
                            ->live(onBlur: true)
                            ->visible(fn (Get $get): bool => $get('../../reason') === ConsignmentCount::REASON_PAYOUT),
                    ]),
                Toggle::make('returns_picked_up')
                    ->label('Penitip langsung membawa pulang barang yang dikembalikan')
                    ->helperText('Matikan bila barangnya masih disimpan di toko; returnya tercatat Menunggu diambil.')
                    ->visible(fn (Get $get): bool => self::hasReturns($get)),
                Textarea::make('notes')->label('Catatan')->rows(2)->maxLength(500),
            ])
            ->action(function (array $data): void {
                $supplier = ConsignmentScreen::supplier($data['supplier_id']);
                $count = ConsignmentScreen::attempt('Hitungan belum disimpan', fn () => app(ConsignmentCountService::class)->record(
                    $supplier,
                    (string) $data['reason'],
                    array_values($data['items'] ?? []),
                    ConsignmentScreen::user(),
                    $data['notes'] ?? null,
                    (bool) ($data['returns_picked_up'] ?? false),
                    $data['idempotency_key'] ?? null,
                ));
                $due = app(ConsignmentSettlementService::class)->preview($supplier)['amount'];

                ConsignmentScreen::success(
                    'Hitungan disimpan',
                    "{$count->count_number}. ".($due > 0 ? 'Hak penitip yang bisa dibayar '.ConsignmentScreen::money($due).'.' : 'Belum ada hak yang perlu dibayar.'),
                );
            });
    }

    /** @return array<string, array<string, mixed>> */
    private static function rows(mixed $supplierId): array
    {
        if (blank($supplierId)) {
            return [];
        }

        $service = app(ConsignmentCountService::class);
        $products = $service->countableProducts((int) $supplierId)->where('cooperative_id', ConsignmentScreen::cooperativeId());
        $dueDates = app(ConsignmentReportService::class)->countDueDates($products);

        return $products->mapWithKeys(function (Product $product) use ($service, $dueDates): array {
            $expected = $service->systemQuantity($product);
            $due = $dueDates[$product->id] ?? null;

            return [(string) Str::uuid() => [
                'product_id' => $product->id,
                'expected' => $expected,
                'name' => $product->name,
                'expected_label' => ConsignmentQuantity::format($product, $expected),
                'due_label' => $due ? ' · akhir periode '.$due->format('d/m/Y') : '',
                'unit' => ConsignmentQuantity::unitLabel($product),
                'scale' => ConsignmentQuantity::basePerPriceUnit($product),
            ]];
        })->all();
    }

    private static function quantity(string $name, string $label): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->suffix(fn (Get $get): ?string => $get('unit'))
            ->extraInputAttributes(['inputmode' => 'decimal']);
    }

    /** Ada barang yang kembali ke penitip: semua sisa di rak pada akhir periode, atau yang diminta saat ambil uang. */
    private static function hasReturns(Get $get): bool
    {
        $key = $get('reason') === ConsignmentCount::REASON_PERIOD_END ? 'shelf' : 'returned';

        return collect($get('items'))->contains(
            fn (array $item): bool => ConsignmentQuantity::parse((int) ($item['scale'] ?? 1) > 1, (string) ($item[$key] ?? '')) > 0,
        );
    }

    /** Kekurangan dibanding catatan, untuk menampilkan isian sebab. Angka pastinya diperiksa lagi saat disimpan. */
    private static function missing(Get $get): int
    {
        $shelf = ConsignmentQuantity::parse((int) $get('scale') > 1, (string) $get('shelf'));

        return $shelf === null ? 0 : (int) $get('expected') - $shelf;
    }
}
