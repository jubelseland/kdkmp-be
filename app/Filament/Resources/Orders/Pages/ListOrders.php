<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Exports\OrderExport;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Widgets\OrderOverview;
use App\Models\Order;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;

class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export_excel')
                ->label('Export Excel')
                ->icon('heroicon-o-document-arrow-up')
                ->color('success')
                ->form([
                    Select::make('status')
                        ->label('Filter Status')
                        ->placeholder('Semua Status')
                        ->options([
                            'pending' => 'Pending',
                            'processed' => 'Diproses',
                            'on_delivery' => 'Dikirim',
                            'delivered' => 'Terkirim',
                            'completed' => 'Selesai',
                            'cancelled' => 'Dibatalkan',
                        ])
                        ->native(false),
                    Select::make('delivery_type')
                        ->label('Filter Pengiriman')
                        ->placeholder('Semua Tipe')
                        ->options([
                            'pickup' => 'Pickup',
                            'delivery' => 'Delivery',
                        ])
                        ->native(false),
                    DatePicker::make('order_date_start')
                        ->label('Tanggal Pesan Mulai')
                        ->maxDate(fn ($get) => $get('order_date_end') ?: now())
                        ->reactive(),
                    DatePicker::make('order_date_end')
                        ->label('Tanggal Pesan Akhir')
                        ->minDate(fn ($get) => $get('order_date_start'))
                        ->maxDate(now())
                        ->reactive(),
                ])
                ->modalHeading('Export Pesanan')
                ->modalDescription('Pilih filter untuk export laporan pesanan')
                ->action(function (array $data) {
                    $query = Order::query()->with(['cooperative', 'member', 'user', 'courier', 'paymentMethod']);

                    $user = Auth::user();
                    if ($user && $user->cooperative_id) {
                        $query->where('cooperative_id', $user->cooperative_id);
                    }

                    if (! empty($data['status'])) {
                        $query->where('status', $data['status']);
                    } else {
                        $activeTab = $this->activeTab ?? null;
                        if ($activeTab && $activeTab !== 'all') {
                            $query->where('status', $activeTab);
                        }
                    }

                    if (! empty($data['delivery_type'])) {
                        $query->where('delivery_type', $data['delivery_type']);
                    }

                    if (! empty($data['order_date_start'])) {
                        $query->where('order_date', '>=', Carbon::parse($data['order_date_start'])->startOfDay());
                    }

                    if (! empty($data['order_date_end'])) {
                        $query->where('order_date', '<=', Carbon::parse($data['order_date_end'])->endOfDay());
                    }

                    $query->orderByDesc('order_date')->orderByDesc('created_at');

                    $fileName = 'Laporan_Pesanan_'.now()->format('Y-m-d_His').'.xlsx';

                    return Excel::download(new OrderExport($query), $fileName);
                }),
            // CreateAction::make()
            //     ->label('Tambah Pesanan')
            //     ->icon('heroicon-o-plus-circle'),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            OrderOverview::class,
        ];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Semua')
                ->icon('heroicon-o-rectangle-stack')
                ->badge(Order::count())
                ->badgeColor('gray'),

            'pending' => Tab::make('Pending')
                ->icon('heroicon-o-clock')
                ->badge(Order::where('status', 'pending')->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'pending')),

            // 'confirmed' => Tab::make('Confirmed')
            //     ->icon('heroicon-o-check-badge')
            //     ->badge(Order::where('status', 'confirmed')->count())
            //     ->badgeColor('info')
            //     ->modifyQueryUsing(fn(Builder $query) => $query->where('status', 'confirmed')),

            'processed' => Tab::make('Diproses')
                ->icon('heroicon-o-cog-6-tooth')
                ->badge(Order::where('status', 'processed')->count())
                ->badgeColor('primary')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'processed')),

            'on_delivery' => Tab::make('Dikirim')
                ->icon('heroicon-o-truck')
                ->badge(Order::where('status', 'on_delivery')->count())
                ->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'on_delivery')),

            'delivered' => Tab::make('Terkirim')
                ->icon('heroicon-o-home-modern')
                ->badge(Order::where('status', 'delivered')->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'delivered')),

            'completed' => Tab::make('Selesai')
                ->icon('heroicon-o-check-circle')
                ->badge(Order::where('status', 'completed')->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'completed')),

            'cancelled' => Tab::make('Dibatalkan')
                ->icon('heroicon-o-x-circle')
                ->badge(Order::where('status', 'cancelled')->count())
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'cancelled')),
        ];
    }
}
