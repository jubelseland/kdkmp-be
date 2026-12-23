<?php

namespace App\Filament\Resources\SavingTransactions\Actions;

use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Services\SavingInterestService;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

/**
 * Pratinjau dan proses jasa (bunga) simpanan satu bulan.
 */
class ProcessSavingInterestAction
{
    public static function make(): Action
    {
        // Dihitung sekali per aksi: grup tombol membaca visibilitas berkali-kali dalam satu render.
        $isVisible = null;

        return Action::make('processInterest')
            ->label('Proses Jasa Bulanan')
            ->icon(Heroicon::OutlinedBanknotes)
            ->color('gray')
            // Koperasi yang tidak memberi jasa tidak perlu melihat tombolnya.
            ->visible(function () use (&$isVisible): bool {
                return $isVisible ??= (bool) Auth::user()?->can('viewAny', SavingAccount::class)
                    && SavingType::where('cooperative_id', self::cooperativeId())->where('interest_rate', '>', 0)->exists();
            })
            ->modalHeading('Proses Jasa Simpanan Bulanan')
            ->modalWidth('6xl')
            ->modalSubmitActionLabel('Proses Jasa')
            ->modalSubmitAction(fn (Action $action) => self::canProcess() ? $action : false)
            ->fillForm(['month' => now()->startOfMonth()->subMonth()->format('Y-m')])
            ->schema([
                Select::make('month')
                    ->label('Bulan')
                    ->options(fn (): array => self::completedMonthOptions())
                    ->selectablePlaceholder(false)
                    ->live(),
                View::make('filament.resources.saving-transactions.interest-preview')
                    ->viewData(fn (Get $get): array => self::previewData((string) $get('month'))),
            ])
            ->action(fn (array $data) => self::process((string) $data['month']));
    }

    private static function canProcess(): bool
    {
        return (bool) Auth::user()?->can('create', SavingTransaction::class);
    }

    private static function cooperativeId(): int
    {
        return (int) (Filament::getTenant()?->id ?? Auth::user()?->cooperative_id);
    }

    private static function process(string $month): void
    {
        abort_unless(self::canProcess(), 403);

        try {
            if (! array_key_exists($month, self::completedMonthOptions())) {
                throw new \Exception('Pilih bulan yang sudah berakhir.');
            }

            $run = app(SavingInterestService::class)->process(
                self::cooperativeId(),
                CarbonImmutable::parse($month.'-01'),
                Auth::id(),
            );

            Notification::make()
                ->title('Jasa simpanan diproses')
                ->body('Diterima anggota Rp '.number_format((float) $run->total_net, 0, ',', '.').'. Jurnal dibuat sebagai draft.')
                ->success()
                ->send();
        } catch (\Exception $exception) {
            report($exception);

            Notification::make()
                ->title('Jasa simpanan tidak diproses')
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }

    /**
     * @return array<string, string> dua belas bulan terakhir yang sudah berakhir
     */
    private static function completedMonthOptions(): array
    {
        return collect(range(1, 12))
            ->map(fn (int $back) => now()->startOfMonth()->subMonths($back))
            ->mapWithKeys(fn ($month): array => [$month->format('Y-m') => $month->translatedFormat('F Y')])
            ->all();
    }

    private static function previewData(string $month): array
    {
        if (! array_key_exists($month, self::completedMonthOptions())) {
            return ['error' => 'Pilih bulan yang sudah berakhir.'];
        }

        $service = app(SavingInterestService::class);
        $date = CarbonImmutable::parse($month.'-01');
        $run = $service->runFor(self::cooperativeId(), $date);

        // Bulan yang sudah diproses menampilkan angka yang tersimpan, bukan hitungan ulang.
        $preview = $run?->details ?? $service->preview(self::cooperativeId(), $date);

        return [
            'error' => null,
            'processedAt' => $run?->created_at,
            'members' => $preview['members'],
            'taxEnabled' => $preview['tax_enabled'] ?? true,
            'rows' => collect($preview['rows'])->groupBy('member_id'),
        ];
    }
}
