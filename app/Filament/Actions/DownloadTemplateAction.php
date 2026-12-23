<?php

namespace App\Filament\Actions;

use Closure;
use Filament\Actions\Action;

/** Tautan unduh templat di modal impor, dipasang sebagai hint pada kolom unggah agar seragam. */
class DownloadTemplateAction
{
    public static function make(Closure $download, string $name = 'downloadTemplate'): Action
    {
        return Action::make($name)
            ->label('Unduh templat')
            ->icon('heroicon-o-arrow-down-tray')
            ->action($download);
    }
}
