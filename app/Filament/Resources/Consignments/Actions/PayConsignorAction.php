<?php

declare(strict_types=1);

namespace App\Filament\Resources\Consignments\Actions;

use App\Filament\Support\ConsignmentScreen;
use App\Models\ConsignmentEntry;
use App\Models\ConsignmentSettlement;
use App\Services\Consignment\ConsignmentAccess;
use App\Services\Consignment\ConsignmentSettlementService;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View as ViewComponent;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;

/** Bayar penitip. Jumlahnya selalu seluruh hak yang sudah dihitung, jadi tidak diketik. */
final class PayConsignorAction
{
    public static function make(): Action
    {
        return Action::make('payConsignor')
            ->label('Bayar penitip')
            ->icon(Heroicon::OutlinedBanknotes)
            ->visible(fn (): bool => ConsignmentScreen::allows(ConsignmentAccess::PERMISSION_SETTLE))
            ->modalHeading('Bayar penitip')
            ->modalWidth('2xl')
            ->modalSubmitActionLabel('Bayar')
            ->modalCancelActionLabel('Batal')
            ->fillForm(fn (): array => ['idempotency_key' => (string) Str::uuid(), 'method' => ConsignmentSettlement::METHOD_CASH])
            ->schema([
                Hidden::make('idempotency_key'),
                Hidden::make('expected_amount'),
                ConsignmentForms::supplierSelect(fn ($query) => $query->whereIn('id', ConsignmentEntry::query()->unpaid()->select('supplier_id')))
                    ->afterStateUpdated(function (Get $get, Set $set, $state): void {
                        $set('expected_amount', filled($state) ? self::preview($state)['amount'] : null);

                        if (! array_key_exists((string) $get('method'), self::methods($state))) {
                            $set('method', ConsignmentSettlement::METHOD_CASH);
                        }
                    }),
                ViewComponent::make('filament.consignment.settlement-summary')
                    ->viewData(fn (Get $get): array => ['due' => self::preview($get('supplier_id'))])
                    ->visible(fn (Get $get): bool => filled($get('supplier_id'))),
                ToggleButtons::make('method')
                    ->label('Cara bayar')
                    ->options(fn (Get $get): array => self::methods($get('supplier_id')))
                    ->inline()
                    ->required()
                    ->live()
                    ->helperText('Uang tunai dari kas bendahara, bukan dari laci kasir.'),
                TextInput::make('reference')
                    ->label('Nomor bukti transfer')
                    ->maxLength(100)
                    ->required()
                    ->visible(fn (Get $get): bool => $get('method') === ConsignmentSettlement::METHOD_BANK_TRANSFER),
                TextInput::make('representative_name')->label('Diambil oleh')->maxLength(150)->helperText('Isi bila yang datang bukan penitip sendiri.'),
                Textarea::make('notes')->label('Catatan')->rows(2)->maxLength(500),
            ])
            ->action(function (array $data, $livewire): void {
                try {
                    $settlement = ConsignmentScreen::attempt('Pembayaran belum dicatat', fn () => app(ConsignmentSettlementService::class)->pay(
                        ConsignmentScreen::supplier($data['supplier_id']),
                        (string) $data['method'],
                        (float) $data['expected_amount'],
                        ConsignmentScreen::user(),
                        $data,
                        $data['idempotency_key'] ?? null,
                    ));
                } catch (Halt $halt) {
                    // Rincian di layar ikut diperbarui, jadi bendahara bisa memeriksa jumlah barunya lalu menekan Bayar lagi.
                    $livewire->mountedActions[array_key_last($livewire->mountedActions)]['data']['expected_amount'] = self::preview($data['supplier_id'])['amount'];

                    throw $halt;
                }

                ConsignmentScreen::success('Penitip dibayar', "{$settlement->settlement_number} · ".ConsignmentScreen::money($settlement->amount));
                $livewire->replaceMountedAction('printSettlement', ['settlement' => $settlement->id]);
                $livewire->forceRender(); // supaya tabel di belakang jendela cetak ikut diperbarui
            });
    }

    /**
     * Simpanan Sukarela hanya untuk supplier yang juga anggota.
     *
     * @return array<string, string>
     */
    private static function methods(mixed $supplierId): array
    {
        $isMember = blank($supplierId) || ConsignmentScreen::supplier($supplierId)->isMember();

        return $isMember
            ? ConsignmentSettlement::methodLabels()
            : array_diff_key(ConsignmentSettlement::methodLabels(), [ConsignmentSettlement::METHOD_SAVING_DEPOSIT => true]);
    }

    /** @return array<string, mixed> */
    private static function preview(mixed $supplierId): array
    {
        return app(ConsignmentSettlementService::class)->preview(ConsignmentScreen::supplier($supplierId));
    }
}
