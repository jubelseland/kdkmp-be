<?php

declare(strict_types=1);

namespace App\Filament\Resources\Consignments\Actions;

use App\Filament\Support\ConsignmentScreen;
use App\Models\Product;
use App\Services\Consignment\ConsignmentAccess;
use App\Services\Consignment\ConsignmentProductService;
use App\Services\Consignment\ConsignmentReceivingService;
use App\Support\ConsignmentQuantity;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;

/** Titip masuk. Barang yang belum terdaftar bisa didaftarkan di sini oleh pengurus yang berhak mengatur harga. */
final class ReceiveGoodsAction
{
    private const EMPTY_LINE = ['product_id' => null, 'quantity' => null, 'expires_on' => null];

    public static function make(): Action
    {
        return Action::make('receiveGoods')
            ->label('Terima titipan')
            ->icon(Heroicon::OutlinedInboxArrowDown)
            ->visible(fn (): bool => ConsignmentScreen::allows(ConsignmentAccess::PERMISSION_RECEIVE))
            ->modalHeading('Terima barang titipan')
            ->modalWidth('4xl')
            ->modalSubmitActionLabel('Simpan titipan')
            ->modalCancelActionLabel('Batal')
            ->fillForm(fn (): array => ['idempotency_key' => (string) Str::uuid(), 'items' => [self::EMPTY_LINE]])
            ->schema([
                Hidden::make('idempotency_key'),
                ConsignmentForms::consignorSelect(fn ($query) => $query->where('membership_status', 'active'))
                    ->helperText('Hanya anggota aktif. UMKM mitra didaftarkan sebagai anggota dulu.')
                    ->afterStateUpdated(fn (Set $set) => $set('items', [(string) Str::uuid() => self::EMPTY_LINE])),
                Repeater::make('items')
                    ->label('Barang yang dititipkan')
                    ->visible(fn (Get $get): bool => filled($get('member_id')))
                    ->addActionLabel('Tambah barang')
                    ->minItems(1)
                    ->reorderable(false)
                    ->columns(3)
                    ->schema([
                        self::productSelect(),
                        TextInput::make('quantity')
                            ->label('Jumlah')
                            ->required()
                            ->extraInputAttributes(['inputmode' => 'decimal'])
                            ->suffix(fn (Get $get): ?string => ($product = self::product($get)) ? ConsignmentQuantity::unitLabel($product) : null),
                        DatePicker::make('expires_on')
                            ->label('Tanggal kedaluwarsa')
                            ->minDate(today())
                            ->maxDate(today()->addYears(5))
                            ->required(fn (Get $get): bool => (bool) self::product($get)?->consignment_category->requiresExpiryDate())
                            ->helperText(fn (Get $get): ?string => self::product($get)?->consignment_category->requiresExpiryDate() === false ? 'Boleh dikosongkan.' : null),
                    ]),
                Textarea::make('notes')->label('Catatan')->rows(2)->maxLength(500),
            ])
            ->action(function (array $data, $livewire): void {
                $receipt = ConsignmentScreen::attempt('Titipan belum disimpan', fn () => app(ConsignmentReceivingService::class)->receive(
                    ConsignmentScreen::member($data['member_id']),
                    array_values($data['items']),
                    ConsignmentScreen::user(),
                    $data['notes'] ?? null,
                    $data['idempotency_key'] ?? null,
                ));

                ConsignmentScreen::success('Titipan disimpan', "{$receipt->receipt_number}. Cetak nota dan labelnya sekarang.");
                $livewire->replaceMountedAction('printReceipt', ['receipt' => $receipt->id]);
                $livewire->forceRender(); // supaya tabel di belakang jendela cetak ikut diperbarui
            });
    }

    private static function productSelect(): Select
    {
        return Select::make('product_id')
            ->label('Barang')
            ->required()
            ->live()
            ->searchable()
            ->disableOptionsWhenSelectedInSiblingRepeaterItems()
            ->options(fn (Get $get): array => Product::query()
                ->consigned()
                ->where('cooperative_id', ConsignmentScreen::cooperativeId())
                ->where('consignor_member_id', $get('../../member_id'))
                ->where('is_active', true)
                ->orderBy('name')
                ->pluck('name', 'id')
                ->all())
            ->helperText(function (Get $get): ?string {
                $product = self::product($get);

                return $product
                    ? 'Dijual '.ConsignmentScreen::money($product->selling_price).' · '.$product->consignmentTerm?->describe()
                    : null;
            })
            ->createOptionForm(fn (): ?array => ConsignmentScreen::allows(ConsignmentAccess::PERMISSION_MANAGE_TERMS)
                ? [
                    Section::make('Barang')->compact()->schema(ConsignmentForms::details()),
                    Section::make('Harga')->compact()->schema(ConsignmentForms::prices(fn (Get $get): bool => (bool) $get('is_weighed'))),
                ]
                : null)
            ->createOptionModalHeading('Daftarkan barang baru')
            ->createOptionAction(fn (Action $action): Action => $action->modalWidth('3xl')->modalSubmitActionLabel('Simpan barang'))
            ->createOptionUsing(fn (array $data, Get $get): int => ConsignmentScreen::attempt(
                'Barang belum disimpan',
                fn (): int => app(ConsignmentProductService::class)->register(
                    ConsignmentScreen::member($get('../../member_id')),
                    $data,
                    $data,
                    ConsignmentScreen::user(),
                )->id,
            ));
    }

    private static function product(Get $get): ?Product
    {
        return filled($get('product_id'))
            ? Product::query()->consigned()->with('consignmentTerm')->where('cooperative_id', ConsignmentScreen::cooperativeId())->find($get('product_id'))
            : null;
    }
}
