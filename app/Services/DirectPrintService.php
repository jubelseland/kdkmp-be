<?php

namespace App\Services;

use App\Models\PosShift;
use App\Models\PosTransaction;
use App\Models\PrinterSetting;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Storage;
use Mike42\Escpos\EscposImage;
use Mike42\Escpos\PrintConnectors\WindowsPrintConnector;
use Mike42\Escpos\Printer;

class DirectPrintService
{
    /**
     * Mencetak struk percobaan; nama printer kosong berarti memakai setelan koperasi aktif.
     */
    public function printTest(?string $printerName = null): bool
    {
        try {
            $printerName ??= PrinterSetting::forCooperative(Filament::getTenant()?->getKey())->cablePrinterName();

            $printer = new Printer(new WindowsPrintConnector($printerName));
            $printer->setJustification(Printer::JUSTIFY_CENTER);
            $printer->setEmphasis(true);
            $printer->text("TEST CETAK\n");
            $printer->setEmphasis(false);
            $printer->text("Printer: {$printerName}\n");
            $printer->text(now()->format('d-m-Y H:i:s')."\n");
            $printer->text("================================\n");
            $printer->text("Printer siap digunakan\n");
            $printer->feed(3);
            $printer->cut();
            $printer->close();

            Notification::make()->title('Struk percobaan dicetak')->success()->send();

            return true;
        } catch (\Throwable $e) {
            Notification::make()
                ->title('Struk percobaan gagal dicetak')
                ->body('Periksa printer menyala dan dibagikan di Windows dengan nama yang sama.')
                ->icon('heroicon-o-printer')
                ->danger()
                ->send();

            return false;
        }
    }

    /**
     * Mencetak rekap tutup kasir ke printer kabel koperasi.
     */
    public function printShiftReport(PosShift $shift): bool
    {
        try {
            $report = app(PosShiftReportBuilder::class)->build($shift);
            $printerName = PrinterSetting::forCooperative($shift->cooperative_id)->cablePrinterName();

            $printer = new Printer(new WindowsPrintConnector($printerName));
            $printer->setJustification(Printer::JUSTIFY_CENTER);
            $printer->setEmphasis(true);
            $printer->text($report['title']."\n");
            $printer->setEmphasis(false);
            $printer->text($report['store']."\n");
            $printer->text(str_repeat('=', PosShiftReportBuilder::LINE_WIDTH)."\n");
            $printer->setJustification(Printer::JUSTIFY_LEFT);

            foreach ($report['lines'] as $line) {
                $printer->text($line."\n");
            }

            $printer->feed(3);
            $printer->cut();
            $printer->close();

            Notification::make()->title('Rekap tutup kasir dicetak')->success()->send();

            return true;
        } catch (\Throwable $e) {
            Notification::make()
                ->title('Rekap gagal dicetak')
                ->body('Periksa printer menyala dan terdaftar dengan nama yang benar, lalu cetak ulang.')
                ->icon('heroicon-o-printer')
                ->danger()
                ->send();

            return false;
        }
    }

    public function print($orderToPrint)
    {
        try {
            $order = PosTransaction::with(['paymentMethod', 'details.product', 'store'])->findOrFail($orderToPrint);
            $order_items = $order->details;

            $printerName = PrinterSetting::forCooperative($order->cooperative_id)->cablePrinterName();
            $connector = new WindowsPrintConnector($printerName);
            $printer = new Printer($connector);

            // Lebar kertas (58mm: 32 karakter, 80mm: 48 karakter)
            $lineWidth = 32;

            // Muat gambar logo jika tersedia pada store
            $store = $order->store;
            if ($store && $store->logo) {
                try {
                    $tmp = tempnam(sys_get_temp_dir(), 'store_logo');
                    if ($tmp !== false) {
                        $contents = Storage::disk('s3')->get($store->logo);
                        file_put_contents($tmp, $contents);
                        $logo = EscposImage::load($tmp, true);
                        @unlink($tmp);
                        $printer->setJustification(Printer::JUSTIFY_CENTER);
                        $printer->bitImage($logo);
                    }
                } catch (\Throwable $t) {
                    // Abaikan jika logo gagal dimuat
                }
            } else {
                $printer->setJustification(Printer::JUSTIFY_CENTER);
            }

            // Header Struk
            $printer->setTextSize(1, 2);
            $printer->setEmphasis(true);
            $printer->text(($store->name ?? 'Toko')."\n");
            $printer->setTextSize(1, 1);
            $printer->setEmphasis(false);
            if (! empty($store?->address)) {
                $printer->text($store->address."\n");
            }
            if (! empty($store?->phone)) {
                $printer->text($store->phone."\n");
            }
            $printer->text("================================\n");

            // Helper format row
            $formatRow = function ($name, $qty, $price) use ($lineWidth) {
                $nameWidth = 16;
                $qtyWidth = 8;
                $priceWidth = 8;

                $nameLines = str_split($name, $nameWidth);
                $output = '';
                for ($i = 0; $i < count($nameLines) - 1; $i++) {
                    $output .= str_pad($nameLines[$i], $lineWidth)."\n";
                }
                $lastLine = str_pad($nameLines[count($nameLines) - 1], $nameWidth);
                $qty = str_pad($qty, $qtyWidth, ' ', STR_PAD_BOTH);
                $price = str_pad($price, $priceWidth, ' ', STR_PAD_LEFT);
                $output .= $lastLine.$qty.$price;

                return $output;
            };

            // Detail Transaksi
            $printer->setJustification(Printer::JUSTIFY_LEFT);
            $printer->text('No.Transaksi: '.$order->transaction_number."\n");
            $printer->text('Pembayaran: '.($order->paymentMethod->name ?? '-')."\n");
            $printer->text('Tanggal: '.$order->created_at->format('d-m-Y H:i:s')."\n");
            $printer->text("================================\n");
            $printer->text($formatRow('Nama Barang', 'Qty', 'Harga')."\n");
            $printer->text("--------------------------------\n");

            foreach ($order_items as $item) {
                $name = $item->product_name ?? ($item->product->name ?? 'Produk');
                $disc = (float) ($item->discount_per_item ?? 0);
                $netUnit = max(0, (float) $item->unit_price - $disc);
                $printer->text($formatRow($name, $item->quantity, number_format($netUnit))."\n");
            }

            $printer->text("--------------------------------\n");

            $subtotal = (float) ($order->subtotal ?? 0);
            $discount = (float) ($order->discount_amount ?? 0);
            $printer->text($formatRow('Subtotal', '', number_format($subtotal))."\n");
            if ($discount > 0) {
                $printer->text($formatRow('Diskon', '', '-'.number_format($discount))."\n");
            }
            $total = (float) ($order->total_amount ?? 0);
            $printer->setEmphasis(true);
            $printer->text($formatRow('Total', '', number_format($total))."\n");
            $printer->text($formatRow('Nominal Bayar', '', number_format($order->cash_received))."\n");
            $printer->text($formatRow('Kembalian', '', number_format($order->change_amount ?? 0))."\n");
            $printer->setEmphasis(false);

            // Footer Struk
            $printer->setJustification(Printer::JUSTIFY_CENTER);
            $printer->text("================================\n");
            $printer->text("Terima Kasih!\n");
            $printer->text("================================\n");

            $printer->cut();
            $printer->close();
            Notification::make()
                ->title('Struk berhasil dicetak')
                ->success()
                ->send();
        } catch (\Exception $e) {
            Notification::make()
                ->title('Struk gagal dicetak')
                ->body('Periksa printer menyala dan terdaftar dengan nama yang benar, lalu cetak ulang.')
                ->icon('heroicon-o-printer')
                ->danger()
                ->send();
        }
    }
}
