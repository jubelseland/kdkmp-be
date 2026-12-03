<?php

namespace App\Filament\Resources\PrinterSettings;

use App\Filament\Concerns\InSettingsCluster;
use App\Filament\Resources\PrinterSettings\Pages\ManagePrinterSetting;
use App\Filament\Resources\PrinterSettings\Schemas\PrinterSettingForm;
use App\Models\PrinterSetting;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class PrinterSettingResource extends Resource
{
    use InSettingsCluster;

    protected static ?string $model = PrinterSetting::class;

    protected static bool $isScopedToTenant = true;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPrinter;

    protected static ?string $recordTitleAttribute = 'cooperative.name';

    protected static ?string $modelLabel = 'Pengaturan Printer';

    protected static ?string $navigationLabel = 'Printer';

    protected static ?string $pluralModelLabel = 'Pengaturan Printer';

    protected static string|UnitEnum|null $navigationGroup = 'Master Data';

    protected static ?int $navigationSort = 6;

    public static function form(Schema $schema): Schema
    {
        return PrinterSettingForm::configure($schema);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePrinterSetting::route('/'),
        ];
    }
}
