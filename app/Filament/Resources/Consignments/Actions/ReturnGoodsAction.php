<?php

declare(strict_types=1);

namespace App\Filament\Resources\Consignments\Actions;

use App\Filament\Support\ConsignmentScreen;
use App\Models\ConsignmentReturn;
use App\Models\Product;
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
use RuntimeException;

/** Retur Konsinyasi tanpa menunggu akhir periode. Dipakai di Titipan Anggota dan di layar kasir. */
final class ReturnGoodsAction
{
    /** @param  Closure(): bool|null  $enabled  Diisi kasir, yang tidak selalu dibuka di dalam panel koperasi. */
    public static function make(?Closure $enabled = null): Action
    {
        return Action::make('returnConsignment')
            ->label('Retur titipan')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->visible(fn (): bool => $enabled
                ? $enabled() && SafePermission::userCanAny(ConsignmentScreen::user(), [ConsignmentAccess::PERMISSION_RETURN])
                : ConsignmentScreen::allows(ConsignmentAccess::PERMISSION_RETURN))
            ->modalHeading('Kembalikan barang ke penitip')
            ->modalWidth('lg')
            ->modalSubmitActionLabel('Catat retur')
            ->modalCancelActionLabel('Batal')
            ->schema([
                Select::make('product_id')
                    ->label('Barang')
                    ->required()
                    ->live()
                    ->searchable()
                    ->options(fn (): array => self::products()
                        ->with('consignor:id,full_name')
                        ->where('stock_quantity', '>', 0)
                        ->orderBy('name')
                        ->get()
                        ->mapWithKeys(fn (Product $product): array => [
                            $product->id => "{$product->name} · {$product->consignor?->full_name} · ".ConsignmentQuantity::format($product, $product->stock_quantity),
                        ])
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
                    ->suffix(fn (Get $get): ?string => ($product = self::products()->find($get('product_id'))) ? ConsignmentQuantity::unitLabel($product) : null),
                Toggle::make('picked_up')->label('Penitip langsung membawa pulang barangnya'),
                Textarea::make('notes')->label('Catatan')->rows(2)->maxLength(500),
            ])
            ->action(function (array $data): void {
                $return = ConsignmentScreen::attempt('Retur belum dicatat', fn () => app(ConsignmentReturnService::class)->record(
                    self::products()->find($data['product_id']) ?? throw new RuntimeException('Barang tidak ditemukan.'),
                    $data['quantity'],
                    (string) $data['reason'],
                    ConsignmentScreen::user(),
                    $data['notes'] ?? null,
                    (bool) ($data['picked_up'] ?? false),
                ));

                ConsignmentScreen::success('Retur dicatat', $return->isWaiting() ? "{$return->return_number}. Pisahkan barangnya dan beri tahu penitip." : $return->return_number);
            });
    }

    private static function products()
    {
        return Product::query()->consigned()->where('cooperative_id', ConsignmentScreen::cooperativeId());
    }
}
