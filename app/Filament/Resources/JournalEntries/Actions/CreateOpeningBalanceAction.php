<?php

namespace App\Filament\Resources\JournalEntries\Actions;

use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Services\OpeningBalanceService;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\RawJs;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CreateOpeningBalanceAction
{
  public static function make(): Action
  {
    return Action::make('create_opening_balance')
      ->label('Input Saldo Awal')
      ->icon('heroicon-o-arrow-down-on-square')
      ->color('info')
      ->modalHeading('Input Saldo Awal Akun')
      ->modalDescription('Masukkan saldo awal untuk setiap akun. Saldo awal akan dicatat sebagai jurnal dengan tipe "Saldo Awal".')
      ->form([
        DatePicker::make('opening_balance_date')
          ->label('Tanggal Saldo Awal')
          ->required()
          ->default(now()->startOfYear())
          ->helperText('Tanggal saldo awal biasanya tanggal 1 Januari tahun berjalan atau tanggal mulai menggunakan sistem.')
          ->displayFormat('d/m/Y')
          ->native(false)
          ->live()
          ->afterStateUpdated(function (callable $set, $state) {
            // Reset generate otomatis jika tanggal berubah
            $set('generate_automatically', false);
          }),

        Checkbox::make('generate_automatically')
          ->label('Generate Otomatis dari Saldo Akhir Tahun Sebelumnya')
          ->helperText('Jika dicentang, form akan diisi otomatis dengan saldo akhir 31 Desember tahun sebelumnya. Anda bisa mengedit sebelum submit.')
          ->live()
          ->afterStateUpdated(function (callable $set, callable $get, $state) {
            if ($state) {
              // Generate otomatis dari saldo akhir
              $date = $get('opening_balance_date');
              if ($date) {
                $openingDate = \Carbon\Carbon::parse($date);
                $newYear = $openingDate->year;
                $previousYear = $newYear - 1;

                try {
                  $service = new OpeningBalanceService(new \App\Services\FinancialReportService());
                  $balances = $service->getPreviousYearEndingBalances(Auth::user()->cooperative_id, $newYear);

                  // Auto-fill repeater
                  $openingBalances = [];
                  foreach ($balances['accounts'] as $account) {
                    $openingBalances[] = [
                      'account_id' => $account['account_id'],
                      'debit_amount' => $account['debit_amount'],
                      'credit_amount' => $account['credit_amount'],
                      'description' => 'Saldo Awal ' . $account['account_code'] . ' - ' . $account['account_name'],
                    ];
                  }

                  $set('opening_balances', $openingBalances);
                  $set('description', "Saldo Awal Tahun {$newYear} (dari saldo akhir {$previousYear})");
                } catch (\Exception $e) {
                  Notification::make()
                    ->title('Error')
                    ->body('Tidak dapat mengambil saldo akhir tahun sebelumnya: ' . $e->getMessage())
                    ->danger()
                    ->send();
                }
              }
            }
          }),

        Placeholder::make('reference_balances')
          ->label('Saldo Akhir Tahun Sebelumnya (Referensi)')
          ->content(function (callable $get) {
            $date = $get('opening_balance_date');
            if (!$date) {
              return 'Pilih tanggal saldo awal terlebih dahulu untuk melihat saldo akhir tahun sebelumnya.';
            }

            try {
              $openingDate = \Carbon\Carbon::parse($date);
              $newYear = $openingDate->year;
              $previousYear = $newYear - 1;

              $service = new OpeningBalanceService(new \App\Services\FinancialReportService());
              $balances = $service->getPreviousYearEndingBalances(Auth::user()->cooperative_id, $newYear);

              if (empty($balances['accounts'])) {
                return "Tidak ada saldo akhir untuk tanggal 31 Desember {$previousYear}.";
              }

              $html = "<div class='text-sm space-y-1 p-3 bg-gray-50 rounded'>";
              $html .= "<p class='font-semibold mb-2'>Saldo Akhir 31 Desember {$previousYear}:</p>";
              $html .= "<p class='mb-2'><strong>Total: Rp " . number_format($balances['total_debit'], 0, ',', '.') . " (Debit) = Rp " . number_format($balances['total_credit'], 0, ',', '.') . " (Credit)</strong></p>";
              $html .= "<div class='max-h-40 overflow-y-auto border p-2 bg-white rounded'>";
              foreach (array_slice($balances['accounts'], 0, 10) as $account) {
                $amount = $account['debit_amount'] > 0
                  ? number_format($account['debit_amount'], 0, ',', '.') . ' (Debit)'
                  : number_format($account['credit_amount'], 0, ',', '.') . ' (Credit)';
                $html .= "<p class='text-xs'>{$account['account_code']} - {$account['account_name']}: <strong>Rp {$amount}</strong></p>";
              }
              if (count($balances['accounts']) > 10) {
                $html .= "<p class='text-xs text-gray-500 mt-2'>... dan " . (count($balances['accounts']) - 10) . " akun lainnya</p>";
              }
              $html .= "</div>";
              $html .= "<p class='text-xs text-gray-600 mt-2'>Centang 'Generate Otomatis' untuk mengisi form dengan saldo ini.</p>";
              $html .= "</div>";

              return new \Illuminate\Support\HtmlString($html);
            } catch (\Exception $e) {
              return "<div class='text-sm text-red-600'>Error: " . $e->getMessage() . "</div>";
            }
          })
          ->visible(fn(callable $get) => !empty($get('opening_balance_date'))),

        Textarea::make('description')
          ->label('Keterangan')
          ->default('Jurnal Saldo Awal')
          ->required()
          ->rows(2)
          ->helperText('Keterangan untuk jurnal saldo awal'),

        Repeater::make('opening_balances')
          ->label('Saldo Awal per Akun')
          ->schema([
            Select::make('account_id')
              ->label('Akun')
              ->options(function () {
                return ChartOfAccount::query()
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
              ->afterStateUpdated(function (callable $set, $state) {
                // Auto-set debit/credit berdasarkan normal balance
                if ($state) {
                  $account = ChartOfAccount::find($state);
                  if ($account) {
                    // Set default 0, user akan input sendiri
                    $set('debit_amount', 0);
                    $set('credit_amount', 0);
                  }
                }
              })
              ->columnSpan(3),

            TextInput::make('debit_amount')
              ->label('Saldo Debit')
              ->prefix('Rp')
              ->mask(RawJs::make('$money($input)'))
              ->stripCharacters(',')
              ->numeric()
              ->default(0)
              ->required()
              ->live(onBlur: true)
              ->afterStateUpdated(function (callable $set, callable $get, $state) {
                // Jika debit diisi, set credit ke 0
                if ($state > 0) {
                  $set('credit_amount', 0);
                }
              })
              ->visible(function (callable $get) {
                $accountId = $get('account_id');
                if (!$accountId) return true;
                $account = ChartOfAccount::find($accountId);
                return $account && in_array($account->normal_balance, ['debit']);
              })
              ->columnSpan(3),

            TextInput::make('credit_amount')
              ->label('Saldo Kredit')
              ->prefix('Rp')
              ->mask(RawJs::make('$money($input)'))
              ->stripCharacters(',')
              ->numeric()
              ->default(0)
              ->required()
              ->live(onBlur: true)
              ->afterStateUpdated(function (callable $set, callable $get, $state) {
                // Jika credit diisi, set debit ke 0
                if ($state > 0) {
                  $set('debit_amount', 0);
                }
              })
              ->visible(function (callable $get) {
                $accountId = $get('account_id');
                if (!$accountId) return true;
                $account = ChartOfAccount::find($accountId);
                return $account && in_array($account->normal_balance, ['credit']);
              })
              ->columnSpan(3),

            TextInput::make('description')
              ->label('Keterangan')
              ->placeholder('Opsional')
              ->maxLength(255)
              ->columnSpan(3),
          ])
          ->columns(12)
          ->defaultItems(1)
          ->minItems(1)
          ->addActionLabel('Tambah Akun')
          ->itemLabel(
            fn(array $state): ?string =>
            $state['account_id']
              ? ChartOfAccount::find($state['account_id'])?->name
              : 'Akun Baru'
          )
          ->reorderable()
          ->collapsible()
          ->helperText('Tambahkan akun yang memiliki saldo awal. Pastikan total debit = total kredit.'),
      ])
      ->action(function (array $data) {
        // Jika generate otomatis dicentang, gunakan service
        if (!empty($data['generate_automatically'])) {
          try {
            $openingDate = \Carbon\Carbon::parse($data['opening_balance_date']);
            $newYear = $openingDate->year;

            $service = new OpeningBalanceService(new \App\Services\FinancialReportService());
            $journalEntry = $service->generateOpeningBalanceFromPreviousYear(
              Auth::user()->cooperative_id,
              $newYear
            );

            // Update description jika user mengubahnya
            if (!empty($data['description']) && $data['description'] !== 'Jurnal Saldo Awal') {
              $journalEntry->update(['description' => $data['description']]);
            }

            Notification::make()
              ->title('Saldo Awal Berhasil Dibuat')
              ->body("Jurnal saldo awal berhasil dibuat dengan nomor: {$journalEntry->journal_number}.\n\nTotal akun: {$journalEntry->details()->count()} akun\nTotal Debit: Rp " . number_format($journalEntry->total_debit, 0, ',', '.') . "\nTotal Credit: Rp " . number_format($journalEntry->total_credit, 0, ',', '.') . "\n\nStatus: DRAFT (silakan review dan posting).")
              ->success()
              ->duration(15000)
              ->send();
            return;
          } catch (\Exception $e) {
            Notification::make()
              ->title('Gagal Generate Saldo Awal')
              ->body($e->getMessage())
              ->danger()
              ->duration(10000)
              ->send();
            return;
          }
        }

        // Manual input (existing logic)
        // Validasi: Total debit harus sama dengan total kredit
        $totalDebit = collect($data['opening_balances'])->sum('debit_amount');
        $totalCredit = collect($data['opening_balances'])->sum('credit_amount');

        if (abs($totalDebit - $totalCredit) > 0.01) {
          Notification::make()
            ->title('Jurnal Tidak Seimbang')
            ->body('Total debit (' . number_format($totalDebit, 0, ',', '.') . ') harus sama dengan total kredit (' . number_format($totalCredit, 0, ',', '.') . ').')
            ->danger()
            ->send();
          return;
        }

        // Cek apakah sudah ada jurnal saldo awal untuk tanggal tersebut
        $existingOpeningBalance = JournalEntry::where('cooperative_id', Auth::user()->cooperative_id)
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
          // Create journal entry
          $journalEntry = JournalEntry::create([
            'cooperative_id' => Auth::user()->cooperative_id,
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
