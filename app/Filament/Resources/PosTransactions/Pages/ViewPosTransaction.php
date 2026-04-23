<?php

namespace App\Filament\Resources\PosTransactions\Pages;

use App\Filament\Resources\PosTransactions\PosTransactionResource;
use App\Filament\Resources\PosTransactions\Schemas\PosTransactionInfolist;
use App\Services\DirectPrintService;
use App\Services\PosReceiptPayloadBuilder;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;

class ViewPosTransaction extends ViewRecord
{
    protected static string $resource = PosTransactionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                Action::make('reprint_usb')
                    ->label('Printer kabel (Windows)')
                    ->icon('heroicon-o-computer-desktop')
                    ->action(function (): void {
                        app(DirectPrintService::class)->print($this->record->id);
                    }),
                Action::make('reprint_bluetooth')
                    ->label('Printer Bluetooth')
                    ->icon('heroicon-o-signal')
                    ->modalHeading('Cetak ulang struk (Bluetooth)')
                    ->modalWidth('md')
                    ->modalContent(fn(): View => view('filament.pos.reprint-bluetooth-modal', [
                        'payload' => PosReceiptPayloadBuilder::forBluetooth(
                            $this->record->loadMissing(['paymentMethod', 'details.product', 'store', 'cashier']),
                            Auth::user()?->name
                        ),
                    ]))
                    ->modalSubmitAction(false),
            ])
                ->label('Cetak ulang struk')
                ->icon('heroicon-o-printer')
                ->button()
                ->color('gray')
                ->visible(fn(): bool => $this->record !== null && $this->record->details()->exists()),
            Action::make('mark_as_refunded')
                ->label('Proses Return')
                ->icon('heroicon-o-arrow-uturn-left')
                ->color('warning')
                ->visible(fn() => $this->record?->status === 'completed')
                ->form([
                    Textarea::make('refund_reason')
                        ->label('Alasan Return')
                        ->placeholder('Contoh: Barang rusak / salah input / transaksi dibatalkan pelanggan')
                        ->rows(4)
                        ->required()
                        ->maxLength(1000),
                ])
                ->modalHeading('Proses Return Transaksi POS')
                ->modalDescription('Status transaksi akan diubah menjadi Dikembalikan, stok akan dikembalikan, dan jurnal pembalik akan dibuat otomatis.')
                ->action(function (array $data): void {
                    if ($this->record->status !== 'completed') {
                        Notification::make()
                            ->title('Aksi tidak valid')
                            ->body('Hanya transaksi dengan status selesai yang bisa diproses return.')
                            ->warning()
                            ->send();

                        return;
                    }

                    $reason = trim((string) ($data['refund_reason'] ?? ''));
                    $actor = Auth::user()?->name ?? 'System';
                    $timestamp = now()->format('d/m/Y H:i:s');
                    $refundNote = "[RETURN {$timestamp} oleh {$actor}] {$reason}";

                    $currentNotes = trim((string) ($this->record->notes ?? ''));
                    $newNotes = $currentNotes !== '' ? $currentNotes . PHP_EOL . $refundNote : $refundNote;

                    $this->record->update([
                        'status' => 'refunded',
                        'notes' => $newNotes,
                    ]);

                    $this->record->refresh();

                    Notification::make()
                        ->title('Return berhasil diproses')
                        ->body('Transaksi ditandai Dikembalikan. Stok dan jurnal pembalik diproses otomatis.')
                        ->success()
                        ->send();
                }),
        ];
    }

    public function getTitle(): string
    {
        return 'Detail Pesanan';
    }

    public function infolist(Schema $schema): Schema
    {
        return PosTransactionInfolist::configure($schema);
    }
}
