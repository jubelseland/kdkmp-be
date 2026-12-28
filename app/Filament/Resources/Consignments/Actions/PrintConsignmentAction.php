<?php

declare(strict_types=1);

namespace App\Filament\Resources\Consignments\Actions;

use Closure;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;

/** Jendela cetak dokumen titipan ke printer Bluetooth. */
final class PrintConsignmentAction
{
    /** @param  Closure  $documents  Mengembalikan ['reports' => [label => dokumen], 'labels' => [...]]. */
    public static function make(string $name, string $label, Closure $documents): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon(Heroicon::OutlinedPrinter)
            ->color('gray')
            ->modalHeading($label)
            ->modalWidth('md')
            ->modalContent(fn (Action $action): View => view('filament.consignment.print', $action->evaluate($documents)))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Tutup');
    }
}
