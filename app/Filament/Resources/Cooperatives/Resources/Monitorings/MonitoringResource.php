<?php

namespace App\Filament\Resources\Cooperatives\Resources\Monitorings;

use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Filament\Resources\Cooperatives\Resources\Monitorings\Pages\CreateMonitoring;
use App\Filament\Resources\Cooperatives\Resources\Monitorings\Pages\EditMonitoring;
use App\Filament\Resources\Cooperatives\Resources\Monitorings\Schemas\MonitoringForm;
use App\Models\CooperativeMonitoring;
use Filament\Resources\ParentResourceRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

class MonitoringResource extends Resource
{
    protected static ?string $model = CooperativeMonitoring::class;

    protected static ?string $parentResource = CooperativeResource::class;

    protected static bool $isScopedToTenant = false;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $recordTitleAttribute = 'id';

    protected static ?string $modelLabel = 'monitoring';

    protected static ?string $pluralModelLabel = 'monitoring';

    public static function getParentResourceRegistration(): ?ParentResourceRegistration
    {
        return CooperativeResource::asParent(childResource: static::class)
            ->relationship('monitorings')
            ->inverseRelationship('cooperative');
    }

    public static function form(Schema $schema): Schema
    {
        return MonitoringForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return $table;
    }

    public static function getPages(): array
    {
        return [
            'create' => CreateMonitoring::route('/create'),
            'edit' => EditMonitoring::route('/{record}/edit'),
        ];
    }
}
