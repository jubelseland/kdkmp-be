<?php

namespace App\Filament\Resources\JournalEntries\Actions;

use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Services\AccountingPeriodLockService;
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
use Illuminate\Support\Facades\DB;

class CreateOpeningBalanceAction
{
    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    public static function openingBalanceRowsAreBalanced(array $rows): bool
    {
        [$totalDebit, $totalCredit] = self::sumOpeningBalanceRows($rows);

        return abs($totalDebit - $totalCredit) <= 0.01;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    public static function openingBalanceRowsHaveEntries(array $rows): bool
    {
        return collect($rows)->contains(function (array $row): bool {
            if (empty($row['account_id'])) {
                return false;
            }

            $debit = (float) ($row['debit_amount'] ?? 0);
            $credit = (float) ($row['credit_amount'] ?? 0);

            return $debit > 0 || $credit > 0;
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{0: float, 1: float}
     */
    public static function sumOpeningBalanceRows(array $rows): array
    {
        $totalDebit = (float) collect($rows)->sum(fn(array $row): float => (float) ($row['debit_amount'] ?? 0));
        $totalCredit = (float) collect($rows)->sum(fn(array $row): float => (float) ($row['credit_amount'] ?? 0));

        return [$totalDebit, $totalCredit];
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
            ->label('Input Saldo Awal')
            ->icon('heroicon-o-arrow-down-on-square')
            ->color('info')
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

                            if (! self::openingBalanceRowsHaveEntries($rows)) {
                                $fail('Minimal satu akun dengan saldo debit atau kredit harus diisi.');

                                return;
                            }

                            if (self::openingBalanceRowsAreBalanced($rows)) {
                                return;
                            }

                            [$totalDebit, $totalCredit] = self::sumOpeningBalanceRows($rows);

                            $fail('Total debit (' . number_format($totalDebit, 0, ',', '.') . ') harus sama dengan total kredit (' . number_format($totalCredit, 0, ',', '.') . ').');
                        };
                    })
                    ->schema([
                        Grid::make(12)
                            ->schema([
                                Select::make('account_id')
                                    ->label('Akun')
                                    ->options(function () {
                                        $cooperativeId = self::resolveCooperativeId();
                                        if (! $cooperativeId) {
                                            return [];
                                        }

                                        return ChartOfAccount::forCooperative($cooperativeId)
                                            ->where('is_active', true)
                                            ->orderBy('account_type')
                                            ->orderBy('code')
                                            ->get()
                                            ->mapWithKeys(function ($account) {
                                                return [$account->id => "{$account->code} - {$account->name} ({$account->account_type_label})"];
                                            });
                                    })
                                    ->searchable()
                                    ->preload()
                                    ->required()
                                    ->live()
                                    ->columnSpan(6),

                                TextInput::make('debit_amount')
                                    ->label('Saldo Debit')
                                    ->prefix('Rp')
                                    ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 2)
                                    ->numeric()
                                    ->minValue(0)
                                    ->nullable()
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function (callable $set, $state) {
                                        if ((float) $state > 0) {
                                            $set('credit_amount', null);
                                        }
                                    })
                                    ->visible(function (callable $get) {
                                        $accountId = $get('account_id');
                                        if (! $accountId) {
                                            return true;
                                        }
                                        $account = ChartOfAccount::find($accountId);

                                        return $account && in_array($account->normal_balance, ['debit']);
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
                                    ->afterStateUpdated(function (callable $set, $state) {
                                        if ((float) $state > 0) {
                                            $set('debit_amount', null);
                                        }
                                    })
                                    ->visible(function (callable $get) {
                                        $accountId = $get('account_id');
                                        if (! $accountId) {
                                            return true;
                                        }
                                        $account = ChartOfAccount::find($accountId);

                                        return $account && in_array($account->normal_balance, ['credit']);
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
                        fn(array $state): ?string => $state['account_id']
                            ? ChartOfAccount::find($state['account_id'])?->name
                            : 'Akun Baru'
                    )
                    ->columnSpanFull()
                    ->reorderable()
                    ->collapsible()
                    ->helperText('Tambahkan akun yang memiliki saldo awal. Pastikan total debit = total kredit.'),
            ])
            ->action(function (array $data) {
                $rows = $data['opening_balances'] ?? [];

                if (! self::openingBalanceRowsHaveEntries($rows)) {
                    Notification::make()
                        ->title('Saldo awal belum diisi')
                        ->body('Tambahkan minimal satu akun dengan saldo debit atau kredit.')
                        ->danger()
                        ->send();

                    return;
                }

                if (! self::openingBalanceRowsAreBalanced($rows)) {
                    [$totalDebit, $totalCredit] = self::sumOpeningBalanceRows($rows);

                    Notification::make()
                        ->title('Jurnal tidak seimbang')
                        ->body('Total debit (' . number_format($totalDebit, 0, ',', '.') . ') harus sama dengan total kredit (' . number_format($totalCredit, 0, ',', '.') . ').')
                        ->danger()
                        ->send();

                    return;
                }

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
                    app(AccountingPeriodLockService::class)->assertUnlocked(
                        $cooperativeId,
                        $data['opening_balance_date'],
                        'Pembuatan saldo awal'
                    );
                } catch (\RuntimeException $exception) {
                    Notification::make()
                        ->title('Periode Terkunci')
                        ->body($exception->getMessage())
                        ->danger()
                        ->send();

                    return;
                }

                // Cek apakah sudah ada jurnal saldo awal untuk tanggal tersebut
                $existingOpeningBalance = JournalEntry::where('cooperative_id', $cooperativeId)
                    ->where('journal_type', 'opening_balance')
                    ->where('journal_date', $data['opening_balance_date'])
                    ->where('status', 'posted')
                    ->first();

                if ($existingOpeningBalance) {
                    Notification::make()
                        ->title('Saldo Awal Sudah Ada')
                        ->body("Sudah ada jurnal saldo awal untuk tanggal {$data['opening_balance_date']} ({$existingOpeningBalance->journal_number}). Silakan hapus atau reverse jurnal tersebut terlebih dahulu jika ingin membuat saldo awal baru.")
                        ->warning()
                        ->send();

                    return;
                }

                DB::transaction(function () use ($data) {
                    $cooperativeId = self::resolveCooperativeId();

                    // Create journal entry
                    $journalEntry = JournalEntry::create([
                        'cooperative_id' => $cooperativeId,
                        'journal_date' => $data['opening_balance_date'],
                        'description' => $data['description'],
                        'journal_type' => 'opening_balance',
                        'status' => 'draft',
                        'notes' => 'Jurnal Saldo Awal - Input manual oleh admin',
                    ]);

                    // Create journal details
                    foreach ($data['opening_balances'] as $index => $balance) {
                        if (empty($balance['account_id'])) {
                            continue;
                        }

                        $debitAmount = (float) ($balance['debit_amount'] ?? 0);
                        $creditAmount = (float) ($balance['credit_amount'] ?? 0);

                        // Skip jika kedua saldo 0
                        if ($debitAmount == 0 && $creditAmount == 0) {
                            continue;
                        }

                        JournalEntryDetail::create([
                            'journal_entry_id' => $journalEntry->id,
                            'chart_of_account_id' => $balance['account_id'],
                            'debit_amount' => $debitAmount,
                            'credit_amount' => $creditAmount,
                            'description' => $balance['description'] ?? 'Saldo Awal',
                            'order' => $index,
                        ]);
                    }

                    Notification::make()
                        ->title('Saldo Awal Berhasil Dibuat')
                        ->body("Jurnal saldo awal berhasil dibuat dengan nomor: {$journalEntry->journal_number}. Silakan posting jurnal untuk mengaktifkan saldo awal.")
                        ->success()
                        ->send();
                });
            })
            ->successNotificationTitle('Saldo Awal Berhasil Dibuat');
    }
}
