<?php

namespace App\Filament\Resources\Products;

use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ImportProducts;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\Pages\StockCard;
use App\Filament\Resources\Products\Schemas\ProductForm;
use App\Filament\Resources\Products\Tables\ConsignedProductsTable;
use App\Filament\Resources\Products\Tables\ProductsTable;
use App\Filament\Support\ConsignmentScreen;
use App\Models\Product;
use App\Services\Consignment\ConsignmentAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $pluralModelLabel = 'data produk';

    protected static ?string $navigationLabel = 'Data Produk';

    protected static string|UnitEnum|null $navigationGroup = 'Manajemen Produk';

    protected static ?int $navigationSort = 2;

    /** Barang toko, dibeli koperasi lalu dijual (jual putus). */
    public const KIND_OWN = 'toko';

    /** Barang titipan supplier (konsinyasi). */
    public const KIND_CONSIGNED = 'titipan';

    /**
     * Barang titipan memakai izin konsinyasi, jadi menunya juga terbuka untuk pengurus yang hanya punya izin itu.
     * Diatur di jawaban izinnya, bukan di canX(): halaman dan tombol Filament sama-sama membaca dari sini.
     */
    public static function getViewAnyAuthorizationResponse(): Response
    {
        return self::canViewConsignedGoods() ? Response::allow() : parent::getViewAnyAuthorizationResponse();
    }

    public static function canViewOwnGoods(): bool
    {
        return parent::getViewAnyAuthorizationResponse()->allowed();
    }

    public static function canViewConsignedGoods(): bool
    {
        return ConsignmentScreen::allows(
            ConsignmentAccess::PERMISSION_RECEIVE,
            ConsignmentAccess::PERMISSION_MANAGE_TERMS,
            ConsignmentAccess::PERMISSION_VIEW_REPORT,
        );
    }

    public static function getCreateAuthorizationResponse(): Response
    {
        return ConsignmentScreen::allows(ConsignmentAccess::PERMISSION_MANAGE_TERMS)
            ? Response::allow()
            : parent::getCreateAuthorizationResponse();
    }

    /**
     * Jenis barang yang boleh ditambahkan pengguna ini.
     *
     * @return array<string, string>
     */
    public static function kindOptions(): array
    {
        return array_filter([
            self::KIND_OWN => parent::getCreateAuthorizationResponse()->allowed() ? 'Barang toko (jual putus)' : null,
            self::KIND_CONSIGNED => ConsignmentScreen::allows(ConsignmentAccess::PERMISSION_MANAGE_TERMS) ? 'Barang titipan (konsinyasi)' : null,
        ]);
    }

    /** Jenis yang dipakai formulir: yang diminta bila pengguna berhak, selain itu yang pertama boleh ditambahkan. */
    public static function allowedKind(?string $requested): ?string
    {
        $options = self::kindOptions();

        return isset($options[$requested ?? '']) ? $requested : array_key_first($options);
    }

    public static function getEditAuthorizationResponse(Model $record): Response
    {
        if (! $record->is_consignment) {
            return parent::getEditAuthorizationResponse($record);
        }

        return ConsignmentScreen::allows(ConsignmentAccess::PERMISSION_MANAGE_TERMS) ? Response::allow() : Response::deny();
    }

    /** Barang titipan punya nota dan hak penitip, jadi hanya bisa dinonaktifkan. */
    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        return $record->is_consignment ? Response::deny() : parent::getDeleteAuthorizationResponse($record);
    }

    public static function getForceDeleteAuthorizationResponse(Model $record): Response
    {
        return $record->is_consignment ? Response::deny() : parent::getForceDeleteAuthorizationResponse($record);
    }

    public static function form(Schema $schema): Schema
    {
        return ProductForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        $page = $table->getLivewire();

        return $page instanceof ListProducts && $page->showsConsignedGoods()
            ? ConsignedProductsTable::configure($table)
            : ProductsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProducts::route('/'),
            'create' => CreateProduct::route('/create'),
            'import' => ImportProducts::route('/import'),
            'edit' => EditProduct::route('/{record}/edit'),
            'stock-card' => StockCard::route('/{record}/stock-card'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }
}
