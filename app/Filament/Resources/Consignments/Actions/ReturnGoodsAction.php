<?php

declare(strict_types=1);

namespace App\Filament\Resources\Consignments\Actions;

use App\Filament\Support\ConsignmentScreen;
use App\Models\ConsignmentReturn;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\Consignment\ConsignmentAccess;
use App\Services\Consignment\ConsignmentReturnService;
use App\Support\ConsignmentQuantity;
use App\Support\SafePermission;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use RuntimeException;

/** Retur Konsinyasi tanpa menunggu akhir periode. Dipakai di halaman penitip dan di layar kasir. */
final class ReturnGoodsAction
{
    /**
     * @param  Closure(): bool|null  $enabled  Diisi kasir, yang tidak selalu dibuka di dalam panel koperasi.
     * @param  Closure(): Supplier|null  $supplier  Hanya barang penitip ini.
     */
    public static function make(?Closure $enabled = null, ?Closure $supplier = null): Action
    {
        $products = fn (): Builder => Product::query()
            ->consigned()
            ->where('cooperative_id', ConsignmentScreen::cooperativeId())
            ->when($supplier !== null, fn (Builder $query): Builder => $query->where('supplier_id', $supplier()->id));

        return Action::make('returnConsignment')
            ->label('Retur titipan')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->visible(fn (): bool => $enabled
                ? $enabled() && SafePermission::userCanAny(ConsignmentScreen::user(), [ConsignmentAccess::PERMISSION_RETURN])
                : ConsignmentScreen::allows(ConsignmentAccess::PERMISSION_RETURN))
            ->modalHeading('Kembalikan barang kepada penitip')
            ->modalWidth('lg')
            ->modalSubmitActionLabel('Catat retur')
            ->modalCancelActionLabel('Batal')
            ->schema([
                Select::make('product_id')
                    ->label('Barang')
                    ->required()
                    ->live()
                    ->searchable()
                    ->options(fn (): array => $products()
                        ->with('supplier:id,name')
                        ->where('stock_quantity', '>', 0)
                        ->orderBy('name')
                        ->get()
                        ->mapWithKeys(fn (Product $product): array => [$product->id => implode(' · ', array_filter([
                            $product->name,
                            $supplier ? null : $product->supplier?->name,
                            ConsignmentQuantity::format($product, $product->stock_quantity),
                        ]))])
                        ->all()),
                ToggleButtons::make('reason')
                    ->label('Alasan')
                    ->options(array_diff_key(ConsignmentReturn::reasonLabels(), [ConsignmentReturn::REASON_UNSOLD => true]))
                    ->default(ConsignmentReturn::REASON_NEAR_EXPIRY)
                    ->required(),
                TextInput::make('quantity')
                    ->label('Jumlah')
                    ->required()
                    ->extraInputAttributes(['inputmode' => 'decimal'])
                    ->suffix(fn (Get $get): ?string => ($product = $products()->find($get('product_id'))) ? ConsignmentQuantity::unitLabel($product) : null),
                Toggle::make('picked_up')->label('Barang langsung diambil oleh penitip'),
                Textarea::make('notes')->label('Catatan')->rows(2)->maxLength(500),
            ])
            ->action(function (array $data) use ($products): void {
                $return = ConsignmentScreen::attempt('Retur belum dicatat', fn () => app(ConsignmentReturnService::class)->record(
                    $products()->find($data['product_id']) ?? throw new RuntimeException('Barang tidak ditemukan.'),
                    $data['quantity'],
                    (string) $data['reason'],
                    ConsignmentScreen::user(),
                    $data['notes'] ?? null,
                    (bool) ($data['picked_up'] ?? false),
                ));

                ConsignmentScreen::success('Retur dicatat', $return->isWaiting() ? "{$return->return_number}. Pisahkan barang tersebut dan beri tahu penitip." : $return->return_number);
            });
    }
}
