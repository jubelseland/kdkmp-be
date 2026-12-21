<?php

declare(strict_types=1);

namespace App\Filament\Resources\JournalEntries\Actions;

use App\Models\ChartOfAccount;
use App\Services\OpeningBalanceService;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

class CreateOpeningBalanceAction
{
    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    public static function openingBalanceRowsAreBalanced(array $rows): bool
    {
        return OpeningBalanceService::openingBalanceRowsAreBalanced($rows);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    public static function openingBalanceRowsHaveEntries(array $rows): bool
    {
        return OpeningBalanceService::openingBalanceRowsHaveEntries($rows);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{0: float, 1: float}
     */
    public static function sumOpeningBalanceRows(array $rows): array
    {
        return OpeningBalanceService::sumOpeningBalanceRows($rows);
    }

    private static function resolveCooperativeId(): ?int
    {
        $tenantId = filament()->getTenant()?->getKey();
        if (is_numeric($tenantId)) {
            return (int) $tenantId;
        }

        $userCooperativeId = Auth::user()?->cooperative_id;
        if (is_numeric($userCooperativeId)) {
            return (int) $userCooperativeId;
        }

        return null;
    }

    public static function make(): Action
    {
        return Action::make('create_opening_balance')
            ->label('Saldo Awal (Migrasi)')
            ->icon('heroicon-o-arrow-down-on-square')
            ->color('gray')
            ->modalHeading('Input Saldo Awal Akun')
            ->modalDescription('Masukkan saldo awal untuk setiap akun khusus onboarding/migrasi awal. Saldo awal akan dicatat sebagai jurnal dengan tipe "Saldo Awal".')
            ->modalWidth('7xl')
            ->modalAlignment('start')
            ->form([
                Grid::make(2)
                    ->schema([
                        DatePicker::make('opening_balance_date')
                            ->label('Tanggal Saldo Awal')
                            ->required()
                            ->helperText('Tanggal saldo awal biasanya tanggal 1 Januari tahun berjalan atau tanggal mulai menggunakan sistem.'),

                        Textarea::make('description')
                            ->label('Keterangan')
                            ->placeholder('Contoh: Saldo awal per 1 Januari 2026')
                            ->required()
                            ->rows(2)
                            ->helperText('Keterangan untuk jurnal saldo awal'),
                    ]),

                Repeater::make('opening_balances')
                    ->label('Saldo Awal per Akun')
                    ->live()
                    ->rule(function (): Closure {
                        return function (string $attribute, mixed $value, Closure $fail): void {
                            $rows = is_array($value) ? $value : [];

                            if (! OpeningBalanceService::openingBalanceRowsHaveEntries($rows)) {
                                $fail('Minimal satu akun dengan saldo debit atau kredit harus diisi.');

                                return;
                            }

                            if (OpeningBalanceService::openingBalanceRowsAreBalanced($rows)) {
                                return;
                            }

                            [$totalDebit, $totalCredit] = OpeningBalanceService::sumOpeningBalanceRows($rows);

                            $fail('Total debit ('.number_format($totalDebit, 0, ',', '.').') harus sama dengan total kredit ('.number_format($totalCredit, 0, ',', '.').').');
                        };
                    })
                    ->schema([
                        Grid::make(12)
                            ->schema([
                                Select::make('account_id')
                                    ->label('Akun')
                                    ->options(function (): array {
                                        $cooperativeId = self::resolveCooperativeId();
                                        if (! $cooperativeId) {
                                            return [];
                                        }

                                        return app(OpeningBalanceService::class)
                                            ->activeAccountOptions($cooperativeId);
                                    })
                                    ->searchable()
                                    ->preload()
                                    ->required()
                                    ->live()
                                    ->distinct()
                                    ->disableOptionsWhenSelectedInSiblingRepeaterItems()
                                    ->validationMessages(['distinct' => 'Akun ini sudah ada di baris lain.'])
                                    ->columnSpan(6),

                                TextInput::make('debit_amount')
                                    ->label('Saldo Debit')
                                    ->prefix('Rp')
                                    ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 2)
                                    ->numeric()
                                    ->minValue(0)
                                    ->nullable()
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function (callable $set, $state): void {
                                        if ((float) $state > 0) {
                                            $set('credit_amount', null);
                                        }
                                    })
                                    ->visible(function (callable $get): bool {
                                        $accountId = $get('account_id');
                                        if (! $accountId) {
                                            return true;
                                        }
                                        $account = ChartOfAccount::find($accountId);

                                        return $account && in_array($account->normal_balance, ['debit'], true);
                                    })
                                    ->columnSpan(2),

                                TextInput::make('credit_amount')
                                    ->label('Saldo Kredit')
                                    ->prefix('Rp')
                                    ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 2)
                                    ->numeric()
                                    ->minValue(0)
                                    ->nullable()
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function (callable $set, $state): void {
                                        if ((float) $state > 0) {
                                            $set('debit_amount', null);
                                        }
                                    })
                                    ->visible(function (callable $get): bool {
                                        $accountId = $get('account_id');
                                        if (! $accountId) {
                                            return true;
                                        }
                                        $account = ChartOfAccount::find($accountId);

                                        return $account && in_array($account->normal_balance, ['credit'], true);
                                    })
                                    ->columnSpan(2),

                                TextInput::make('description')
                                    ->label('Keterangan')
                                    ->placeholder('Opsional')
                                    ->maxLength(255)
                                    ->columnSpan(2),
                            ]),
                    ])
                    ->columns(1)
                    ->defaultItems(0)
                    ->addActionLabel('Tambah Akun')
                    ->itemLabel(
                        fn (array $state): ?string => $state['account_id']
                            ? ChartOfAccount::find($state['account_id'])?->name
                            : 'Akun Baru'
                    )
                    ->columnSpanFull()
                    ->reorderable()
                    ->collapsible()
                    ->helperText('Tambahkan akun yang memiliki saldo awal. Pastikan total debit = total kredit.'),
            ])
            ->action(function (array $data): void {
                $cooperativeId = self::resolveCooperativeId();
                if (! $cooperativeId) {
                    Notification::make()
                        ->title('Tenant tidak ditemukan')
                        ->body('Koperasi aktif tidak terdeteksi. Silakan refresh halaman dan coba lagi.')
                        ->danger()
                        ->send();

                    return;
                }

                try {
                    $journalEntry = app(OpeningBalanceService::class)->createManual(
                        $cooperativeId,
                        (string) $data['opening_balance_date'],
                        (string) $data['description'],
                        $data['opening_balances'] ?? [],
                    );

                    Notification::make()
                        ->title('Saldo Awal Berhasil Dibuat')
                        ->body("Jurnal saldo awal berhasil dibuat dengan nomor: {$journalEntry->journal_number}. Silakan posting jurnal untuk mengaktifkan saldo awal.")
                        ->success()
                        ->send();
                } catch (RuntimeException $exception) {
                    $isExisting = str_contains($exception->getMessage(), 'sudah ada jurnal saldo awal');
                    $title = $isExisting
                        ? 'Saldo Awal Sudah Ada'
                        : (str_contains($exception->getMessage(), 'Periode') ? 'Periode Terkunci' : 'Gagal');

                    Notification::make()
                        ->title($title)
                        ->body($exception->getMessage())
                        ->{$isExisting ? 'warning' : 'danger'}()
                        ->send();
                }
            })
            ->successNotificationTitle('Saldo Awal Berhasil Dibuat');
    }
}
