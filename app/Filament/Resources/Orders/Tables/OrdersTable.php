<?php

namespace App\Filament\Resources\Orders\Tables;

use App\Filament\Resources\Orders\Actions\ApproveOrderAction;
use App\Filament\Resources\Orders\Actions\AssignCourierAction;
use App\Filament\Resources\Orders\Actions\ReassignCourierAction;
use App\Filament\Resources\Orders\Actions\RejectOrderAction;
use App\Filament\Resources\Orders\Actions\UpdateOrderStatusAction;
use App\Models\Order;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class OrdersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('checkoutOrders'))
            ->columns([
                TextColumn::make('order_number')
                    ->label('No. Pesanan')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->description(fn (Order $record): ?string => $record->checkout_orders_count > 1
                        ? 'Satu checkout: '.$record->checkout_orders_count.' pesanan'
                        : null),

                TextColumn::make('tracking_number')
                    ->label('No. Resi')
                    ->searchable()
                    ->sortable()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: false)
                    ->copyable()
                    ->copyMessage('Nomor resi disalin!')
                    ->icon('heroicon-o-truck'),

                TextColumn::make('customer_name')
                    ->label('Pemesan')
                    ->description(fn ($record): ?string => $record->member_id ? null : 'Pelanggan umum')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(
                        fn (Builder $match): Builder => $match
                            ->whereHas('member', fn (Builder $member) => $member->where('full_name', 'like', "%{$search}%"))
                            ->orWhereHas('user', fn (Builder $user) => $user->where('name', 'like', "%{$search}%")),
                    )),

                TextColumn::make('delivery_type')
                    ->label('Pengiriman')
                    ->badge()
                    ->icon(fn ($state) => match ($state) {
                        'pickup' => 'heroicon-o-shopping-bag',
                        'delivery' => 'heroicon-o-truck',
                        default => null,
                    })
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'pickup' => 'Pickup',
                        'delivery' => 'Delivery',
                        default => $state,
                    })
                    ->color(fn ($state) => match ($state) {
                        'delivery' => 'info',
                        'pickup' => 'warning',
                        default => 'gray',
                    }),

                TextColumn::make('total_amount')
                    ->label('Total')
                    ->formatStateUsing(fn ($state) => 'Rp '.number_format((float) $state, 0, ',', '.'))
                    ->sortable()
                    ->alignEnd()
                    ->weight('bold'),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'pending' => 'Pending',
                        'processed' => 'Diproses',
                        'on_delivery' => 'Dikirim',
                        'delivered' => 'Terkirim',
                        'completed' => 'Selesai',
                        'cancelled' => 'Dibatalkan',
                        default => $state,
                    })
                    ->icon(fn ($state) => match ($state) {
                        'pending' => 'heroicon-o-clock',
                        'processed' => 'heroicon-o-cog-6-tooth',
                        'on_delivery' => 'heroicon-o-truck',
                        'delivered' => 'heroicon-o-home-modern',
                        'completed' => 'heroicon-o-check-badge',
                        'cancelled' => 'heroicon-o-x-circle',
                        default => null,
                    })
                    ->color(fn ($state) => match ($state) {
                        'pending' => 'warning',
                        'processed' => 'primary',
                        'on_delivery' => 'info',
                        'delivered' => 'success',
                        'completed' => 'success',
                        'cancelled' => 'danger',
                        default => 'gray',
                    }),

                TextColumn::make('courier.name')
                    ->label('Driver')
                    ->searchable()
                    ->sortable()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: false)
                    ->formatStateUsing(
                        fn ($record) => $record->courier
                            ? $record->courier->name.' ('.$record->courier->code.')'
                            : '-'
                    )
                    ->icon('heroicon-o-user'),

                TextColumn::make('paymentMethod.name')
                    ->label('Metode Pembayaran')
                    ->toggleable(isToggledHiddenByDefault: false),

                TextColumn::make('order_date')
                    ->label('Tanggal Pesan')
                    ->date('d M Y')
                    ->sortable(),

                TextColumn::make('courier_assigned_at')
                    ->label('Tgl Assign Driver')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->placeholder('-'),

                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'pending' => 'Pending',
                        'confirmed' => 'Dikonfirmasi',
                        'processed' => 'Diproses',
                        'on_delivery' => 'Dikirim',
                        'delivered' => 'Terkirim',
                        'completed' => 'Selesai',
                        'cancelled' => 'Dibatalkan',
                    ]),

                SelectFilter::make('delivery_type')
                    ->label('Tipe Pengiriman')
                    ->options([
                        'pickup' => 'Pickup',
                        'delivery' => 'Delivery',
                    ]),

                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make(),
                UpdateOrderStatusAction::make(),
                ApproveOrderAction::make(),
                RejectOrderAction::make(),
                AssignCourierAction::make(),
                ReassignCourierAction::make(),
                // EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
