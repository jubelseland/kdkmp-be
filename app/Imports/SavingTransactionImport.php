<?php

namespace App\Imports;

use App\Filament\Resources\SavingTransactions\Schemas\SavingTransactionForm;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Services\SavingTransactionSettlementService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Concerns\SkipsOnError;
use Maatwebsite\Excel\Concerns\SkipsOnFailure;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithBatchInserts;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Validators\Failure;
use Throwable;

class SavingTransactionImport implements SkipsOnError, SkipsOnFailure, ToCollection, WithBatchInserts, WithChunkReading, WithHeadingRow, WithMultipleSheets
{
    /**
     * Hanya lembar isian; lembar Petunjuk tidak dibaca.
     *
     * @return array<int, self>
     */
    public function sheets(): array
    {
        return [0 => $this];
    }

    protected array $errors = [];

    /** @var list<int> */
    private array $importedIds = [];

    protected int $successCount = 0;

    protected int $failureCount = 0;

    public function collection(Collection $rows): void
    {
        $cooperativeId = Auth::user()?->cooperative_id;

        if (! $cooperativeId) {
            throw new \Exception('Cooperative ID tidak ditemukan. Pastikan Anda sudah login.');
        }

        foreach ($rows as $index => $row) {
            try {
                $data = $row->toArray();

                // Normalisasi key umum dari template
                $data = $this->normalizeKeys($data);

                // Clean: Excel text prefix (')
                if (isset($data['no_rekening'])) {
                    $data['no_rekening'] = ltrim((string) $data['no_rekening'], "'");
                }

                // Normalisasi nominal "jumlah" (hapus pemisah ribuan)
                if (isset($data['jumlah'])) {
                    $data['jumlah'] = $this->normalizeAmount($data['jumlah']);
                }

                $validator = Validator::make($data, [
                    'no_rekening' => ['required', 'string'],
                    'jenis_transaksi' => ['required', 'in:pokok,wajib,sukarela,penarikan'],
                    'jumlah' => ['required', 'numeric', 'min:0'],
                    'metode_pembayaran' => ['required', 'in:cash,bank_transfer,qris,ewallet,other'],
                    'tanggal_transaksi' => ['required', 'date'],
                    'deskripsi' => ['nullable', 'string'],
                ]);

                if ($validator->fails()) {
                    $this->errors[] = [
                        'row' => $index + 2,
                        'errors' => $validator->errors()->all(),
                        'data' => $data,
                    ];
                    $this->failureCount++;

                    continue;
                }

                $savingAccount = SavingAccount::query()
                    ->where('account_number', $data['no_rekening'])
                    ->where('cooperative_id', $cooperativeId)
                    ->first();

                if (! $savingAccount) {
                    $this->errors[] = [
                        'row' => $index + 2,
                        'errors' => ["No rekening '{$data['no_rekening']}' tidak ditemukan untuk koperasi ini."],
                        'data' => $data,
                    ];
                    $this->failureCount++;

                    continue;
                }

                $paymentMethod = PaymentMethod::query()
                    ->exceptInternalMethods()
                    ->where('cooperative_id', $cooperativeId)
                    ->where('type', $data['metode_pembayaran'])
                    ->where('is_active', true)
                    ->first();

                if (! $paymentMethod) {
                    $this->errors[] = [
                        'row' => $index + 2,
                        'errors' => ["Metode pembayaran '{$data['metode_pembayaran']}' tidak valid / belum tersedia di sistem."],
                        'data' => $data,
                    ];
                    $this->failureCount++;

                    continue;
                }

                $referenceNumber = SavingTransactionForm::generateReferenceNumber();

                $transactionDate = Carbon::parse($data['tanggal_transaksi'])->format('Y-m-d');
                $amount = (float) $data['jumlah'];

                $balanceBefore = (float) ($savingAccount->balance ?? 0);

                // Satu baris satu transaksi database: baris yang ditolak tidak meninggalkan transaksi pending.
                DB::transaction(function () use ($cooperativeId, $savingAccount, $paymentMethod, $referenceNumber, $data, $amount, $balanceBefore, $transactionDate): void {
                    $this->assertNotImportedBefore($savingAccount, $data, $amount, $transactionDate);

                    $transaction = SavingTransaction::create([
                        'cooperative_id' => $cooperativeId,
                        'saving_account_id' => $savingAccount->id,
                        'payment_method_id' => $paymentMethod->id,
                        'reference_number' => $referenceNumber,
                        'transaction_type' => $data['jenis_transaksi'],
                        'amount' => $amount,
                        'balance_before' => $balanceBefore,
                        'balance_after' => $balanceBefore, // pending: belum mengubah saldo
                        'confirmation_status' => 'pending',
                        'processed_by' => null,
                        'transaction_date' => $transactionDate,
                        'description' => $data['deskripsi'] ?? null,
                    ]);

                    app(SavingTransactionSettlementService::class)->settle($transaction, Auth::id());

                    $this->importedIds[] = $transaction->id;
                });

                $this->successCount++;
            } catch (\Exception $e) {
                $this->errors[] = [
                    'row' => $index + 2,
                    'errors' => [$e->getMessage()],
                    'data' => $row->toArray(),
                ];
                $this->failureCount++;
            }
        }
    }

    /**
     * Cegah setoran ganda saat berkas yang sama diunggah ulang. Baris kembar dalam satu
     * berkas tetap diterima karena transaksi dari proses ini dikecualikan.
     *
     * @param  array<string, mixed>  $data
     */
    private function assertNotImportedBefore(SavingAccount $savingAccount, array $data, float $amount, string $transactionDate): void
    {
        // Kunci rekening agar dua impor bersamaan tidak sama-sama lolos.
        SavingAccount::query()->lockForUpdate()->find($savingAccount->id);

        $description = $data['deskripsi'] ?? null;

        $exists = SavingTransaction::query()
            ->where('saving_account_id', $savingAccount->id)
            ->where('transaction_type', $data['jenis_transaksi'])
            ->where('amount', $amount)
            ->where('transaction_date', $transactionDate)
            ->whereIn('confirmation_status', ['pending', 'confirmed'])
            ->when(
                filled($description),
                fn ($query) => $query->where('description', $description),
                fn ($query) => $query->whereNull('description'),
            )
            ->whereKeyNot($this->importedIds)
            ->lockForUpdate()
            ->exists();

        if ($exists) {
            throw new \Exception('Transaksi yang sama sudah ada (rekening, jenis, jumlah, tanggal, dan keterangan). Bila memang setoran terpisah, ubah keterangannya.');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function normalizeKeys(array $data): array
    {
        $mapped = [];
        foreach ($data as $key => $value) {
            $k = strtolower(trim((string) $key));
            $k = str_replace([' ', '-'], '_', $k);

            $mapped[$k] = $value;
        }

        // alias support
        if (! array_key_exists('no_rekening', $mapped) && array_key_exists('account_number', $mapped)) {
            $mapped['no_rekening'] = $mapped['account_number'];
        }
        if (! array_key_exists('jenis_transaksi', $mapped) && array_key_exists('transaction_type', $mapped)) {
            $mapped['jenis_transaksi'] = $mapped['transaction_type'];
        }
        if (! array_key_exists('metode_pembayaran', $mapped) && array_key_exists('payment_method', $mapped)) {
            $mapped['metode_pembayaran'] = $mapped['payment_method'];
        }
        if (! array_key_exists('tanggal_transaksi', $mapped) && array_key_exists('transaction_date', $mapped)) {
            $mapped['tanggal_transaksi'] = $mapped['transaction_date'];
        }

        return $mapped;
    }

    protected function normalizeAmount(mixed $raw): mixed
    {
        if ($raw === null) {
            return null;
        }

        if (is_numeric($raw)) {
            return $raw;
        }

        $value = trim((string) $raw);

        // Remove currency prefix and spaces
        $value = str_replace(['Rp', 'rp', ' ', "\u{00A0}"], '', $value);

        // If contains comma as decimal separator, convert to dot
        // Example: 50.000,25 -> 50000.25
        if (str_contains($value, ',') && str_contains($value, '.')) {
            $value = str_replace('.', '', $value);
            $value = str_replace(',', '.', $value);
        } elseif (str_contains($value, ',')) {
            // 50000,25 -> 50000.25 or 50,000 -> 50.000 (ambiguous)
            $value = str_replace(',', '.', $value);
        }

        // Remove any remaining thousand separators (common: .)
        // Only if we don't already have a decimal dot with 2 digits at end
        if (preg_match('/\.\d{3}(\D|$)/', $value)) {
            $value = str_replace('.', '', $value);
        }

        return $value;
    }

    public function onError(Throwable $e): void
    {
        $this->errors[] = [
            'row' => 'Unknown',
            'errors' => [$e->getMessage()],
            'data' => [],
        ];
    }

    public function onFailure(Failure ...$failures): void
    {
        foreach ($failures as $failure) {
            $this->errors[] = [
                'row' => $failure->row(),
                'errors' => $failure->errors(),
                'data' => $failure->values(),
            ];
            $this->failureCount++;
        }
    }

    public function getErrors(): array
    {
        return $this->errors;
    }

    public function getSuccessCount(): int
    {
        return $this->successCount;
    }

    public function getFailureCount(): int
    {
        return $this->failureCount;
    }

    public function batchSize(): int
    {
        return 100;
    }

    public function chunkSize(): int
    {
        return 100;
    }
}
