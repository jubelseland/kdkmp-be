<?php

namespace App\Filament\Resources\LoanPayments\Pages;

use App\Exports\LoanPaymentExport;
use App\Filament\Resources\LoanPayments\LoanPaymentResource;
use App\Filament\Resources\LoanPayments\Widgets\LoanPaymentWidget;
use App\Models\LoanPayment;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;

class ListLoanPayments extends ListRecords
{
    protected static string $resource = LoanPaymentResource::class;

    /** @var Collection<string, int>|null */
    private ?Collection $statusCounts = null;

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
                            'confirmed' => 'Dikonfirmasi',
                            'rejected' => 'Ditolak',
                            'cancelled' => 'Dibatalkan',
                        ])
                        ->native(false),
                    Select::make('payment_method_id')
                        ->label('Filter Metode Pembayaran')
                        ->relationship('paymentMethod', 'name')
                        ->searchable()
                        ->preload()
                        ->native(false),
                    DatePicker::make('payment_date_start')
                        ->label('Tanggal Pembayaran Mulai')
                        ->maxDate(fn ($get) => $get('payment_date_end') ?: now())
                        ->reactive(),
                    DatePicker::make('payment_date_end')
                        ->label('Tanggal Pembayaran Akhir')
                        ->minDate(fn ($get) => $get('payment_date_start'))
                        ->maxDate(now())
                        ->reactive(),
                ])
                ->modalHeading('Export Pembayaran Pinjaman')
                ->modalDescription('Pilih filter untuk export pembayaran pinjaman')
                ->action(function (array $data) {
                    $query = LoanPayment::query()->with([
                        'cooperative',
                        'loan.member',
                        'loanSchedule',
                        'paymentMethod',
                        'processedBy',
                    ]);

                    $user = Auth::user();
                    if ($user && $user->cooperative_id) {
                        $query->where('cooperative_id', $user->cooperative_id);
                    }

                    if (! empty($data['status'])) {
                        $query->where('status', $data['status']);
                    }

                    if (! empty($data['payment_method_id'])) {
                        $query->where('payment_method_id', $data['payment_method_id']);
                    }

                    if (! empty($data['payment_date_start'])) {
                        $query->whereDateFrom('payment_date', Carbon::parse($data['payment_date_start'])->startOfDay());
                    }

                    if (! empty($data['payment_date_end'])) {
                        $query->whereDateUntil('payment_date', Carbon::parse($data['payment_date_end'])->endOfDay());
                    }

                    $query->orderByDesc('payment_date')->orderByDesc('created_at');

                    $fileName = 'Pembayaran_Pinjaman_'.now()->format('Y-m-d_His').'.xlsx';

                    return Excel::download(new LoanPaymentExport($query), $fileName);
                }),
        ];
    }

    /** Buka di tab "Menunggu" bila ada pembayaran yang perlu diproses. */
    public function getDefaultActiveTab(): string|int|null
    {
        return (int) ($this->statusCounts()['pending'] ?? 0) > 0 ? 'pending' : 'all';
    }

    /**
     * @return Collection<string, int>
     */
    private function statusCounts(): Collection
    {
        return $this->statusCounts ??= LoanPayment::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');
    }

    public function getTabs(): array
    {
        $counts = $this->statusCounts();

        $statusTab = fn (string $label, string $status, string $icon, string $color): Tab => Tab::make($label)
            ->icon($icon)
            ->badge((int) ($counts[$status] ?? 0))
            ->badgeColor($color)
            ->modifyQueryUsing(fn (Builder $query) => $query->where('status', $status));

        return [
            'all' => Tab::make('Semua')
                ->icon('heroicon-o-list-bullet')
                ->badge((int) $counts->sum()),
            'pending' => $statusTab('Menunggu', 'pending', 'heroicon-o-clock', 'warning'),
            'confirmed' => $statusTab('Dikonfirmasi', 'confirmed', 'heroicon-o-check-circle', 'success'),
            'rejected' => $statusTab('Ditolak', 'rejected', 'heroicon-o-x-circle', 'danger'),
            'cancelled' => $statusTab('Dibatalkan', 'cancelled', 'heroicon-o-arrow-uturn-left', 'gray'),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            LoanPaymentWidget::class,
        ];
    }
}
