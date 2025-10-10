<?php

namespace App\Filament\Exports;

use App\Models\SavingTransaction;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Support\Number;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\Common\Manager\Style\StyleMerger;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

class SavingTransactionExporter extends Exporter
{
    protected static ?string $model = SavingTransaction::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('cooperative.name')
                ->label('Nama Koperasi'),
            ExportColumn::make('reference_number')
                ->label('Nomor Referensi'),
            ExportColumn::make('rekening_display')
                ->label('Nama Anggota - Jenis Simpanan - No. Rekening')
                ->getStateUsing(function (SavingTransaction $record): string {
                    $memberName = $record->savingAccount->member->full_name ?? '-';
                    $savingType = $record->savingAccount->savingType->name ?? '-';
                    $accountNo = $record->savingAccount->account_number ?? '-';
                    return $memberName . ' - ' . $savingType . ' - ' . $accountNo;
                }),
            ExportColumn::make('savingObligation.id')
                ->label('ID Obligasi Simpanan'),
            ExportColumn::make('transaction_type')
                ->label('Jenis Transaksi'),
            ExportColumn::make('amount')
                ->label('Jumlah'),
            ExportColumn::make('balance_before')
                ->label('Saldo Sebelum'),
            ExportColumn::make('balance_after')
                ->label('Saldo Sesudah'),
            ExportColumn::make('paymentMethod.name')
                ->label('Metode Pembayaran'),
            ExportColumn::make('confirmation_status')
                ->label('Status Konfirmasi'),
            ExportColumn::make('rejection_reason')
                ->label('Alasan Penolakan'),
            ExportColumn::make('description')
                ->label('Deskripsi'),
            ExportColumn::make('processedBy.name')
                ->label('Dibuat Oleh'),
            ExportColumn::make('transaction_date')
                ->label('Tanggal Transaksi'),
        ];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = 'Your saving transaction export has completed and ' . Number::format($export->successful_rows) . ' ' . str('row')->plural($export->successful_rows) . ' exported.';

        if ($failedRowsCount = $export->getFailedRowsCount()) {
            $body .= ' ' . Number::format($failedRowsCount) . ' ' . str('row')->plural($failedRowsCount) . ' failed to export.';
        }

        return $body;
    }

    public function getXlsxCellStyle(): ?Style
    {
        return (new Style())
            ->setFontSize(11)
            ->setFontName('Consolas');
    }

    public function getXlsxHeaderCellStyle(): ?Style
    {
        return (new Style())
            ->setFontBold()
            ->setFontSize(13)
            ->setFontName('Consolas')
            ->setFontColor(Color::rgb(255, 255, 255))
            ->setBackgroundColor(Color::rgb(31, 41, 55))
            ->setCellAlignment(CellAlignment::CENTER)
            ->setCellVerticalAlignment(CellVerticalAlignment::CENTER);
    }

    /**
     * @param array<mixed> $values
     */
    public function makeXlsxRow(array $values, ?Style $style = null): Row
    {
        $styleMerger = new StyleMerger();

        $cells = [];

        foreach (array_keys($this->columnMap) as $columnIndex => $column) {
            $cells[] = match ($column) {
                'rekening_display' => Cell::fromValue(
                    $values[$columnIndex],
                    $styleMerger->merge((new Style())->setFontUnderline(), $style),
                ),
                'amount', 'balance_before', 'balance_after' => Cell::fromValue(
                    $values[$columnIndex],
                    (new Style())->setFontSize(12),
                ),
                default => Cell::fromValue($values[$columnIndex], $style),
            };
        }

        return new Row($cells, $style);
    }

    public function getXlsxWriterOptions(): ?Options
    {
        $options = new Options();
        // Set width for first column (e.g., Nama Koperasi)
        $options->setColumnWidth(18, 1);
        // Set width range for important textual columns
        $options->setColumnWidthForRange(28, 2, 3);
        $options->setColumnWidthForRange(36, 4, 6);

        return $options;
    }

    public function configureXlsxWriterBeforeClose(Writer $writer): Writer
    {
        $sheetView = new SheetView();
        // Freeze header row and the first column
        $sheetView->setFreezeRow(2);
        $sheetView->setFreezeColumn('B');

        $sheet = $writer->getCurrentSheet();
        $sheet->setSheetView($sheetView);
        $sheet->setName('saving-transactions');

        return $writer;
    }
}
