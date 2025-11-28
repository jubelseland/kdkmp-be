<?php

namespace App\Services;

use App\Models\ShuDistribution;
use App\Models\SavingAccount;
use App\Models\SavingType;
use App\Models\SavingTransaction;
use App\Models\Member;
use App\Models\PaymentMethod;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ShuPayoutService
{
  /**
   * Proses pencairan SHU ke Simpanan Sukarela
   * 
   * @param ShuDistribution $distribution
   * @return SavingTransaction|null
   */
  public function payoutToVoluntarySavings(ShuDistribution $distribution): ?SavingTransaction
  {
    try {
      return DB::transaction(function () use ($distribution) {
        // Load relationships
        $distribution->load(['member', 'shuPeriod']);

        $member = $distribution->member;
        $cooperativeId = $distribution->cooperative_id;
        $amount = $distribution->total_amount;

        if (!$member) {
          throw new \Exception("Member tidak ditemukan untuk distribusi SHU #{$distribution->id}");
        }

        // Cari atau buat rekening Simpanan Sukarela
        $savingAccount = $this->getOrCreateVoluntarySavingAccount($member, $cooperativeId);

        if (!$savingAccount) {
          throw new \Exception("Gagal mendapatkan atau membuat rekening Simpanan Sukarela untuk anggota {$member->full_name}");
        }

        // Generate reference number
        $referenceNumber = $this->generateReferenceNumber($distribution);

        // Dapatkan payment method untuk pencairan SHU (transaksi internal)
        $paymentMethod = $this->getPaymentMethodForShuPayout($cooperativeId);

        // Simpan balance sebelum transaksi
        $balanceBefore = $savingAccount->balance;
        $balanceAfter = $balanceBefore + $amount;

        // Buat transaksi simpanan sukarela
        $transaction = SavingTransaction::create([
          'cooperative_id' => $cooperativeId,
          'saving_account_id' => $savingAccount->id,
          'processed_by' => Auth::id(),
          'transaction_type' => 'sukarela',
          'amount' => $amount,
          'balance_before' => $balanceBefore,
          'balance_after' => $balanceAfter,
          'payment_method_id' => $paymentMethod->id,
          'confirmation_status' => 'confirmed', // Langsung confirmed karena ini pencairan internal
          'description' => "Pencairan SHU Periode {$distribution->shuPeriod->period_year} - Jasa Modal: Rp " . number_format($distribution->jasa_modal_amount, 0, ',', '.') . ", Jasa Usaha: Rp " . number_format($distribution->jasa_usaha_amount, 0, ',', '.'),
          'reference_number' => $referenceNumber,
          'transaction_date' => now()->toDateString(),
        ]);

        // Update balance rekening simpanan
        $savingAccount->increment('balance', $amount);
        $savingAccount->increment('total_deposits', $amount);

        Log::info("ShuPayoutService: Pencairan SHU berhasil untuk distribusi #{$distribution->id}, transaksi #{$transaction->id}");

        return $transaction;
      });
    } catch (\Throwable $th) {
      Log::error("ShuPayoutService: Gagal mencairkan SHU untuk distribusi #{$distribution->id}", [
        'error' => $th->getMessage(),
        'trace' => $th->getTraceAsString(),
      ]);

      throw $th;
    }
  }

  /**
   * Dapatkan atau buat rekening Simpanan Sukarela untuk member
   * 
   * @param Member $member
   * @param int $cooperativeId
   * @return SavingAccount|null
   */
  private function getOrCreateVoluntarySavingAccount(Member $member, int $cooperativeId): ?SavingAccount
  {
    // Cari SavingType untuk Simpanan Sukarela
    $savingType = SavingType::where('cooperative_id', $cooperativeId)
      ->where(function ($query) {
        $query->where('name', 'LIKE', '%sukarela%')
          ->orWhere('name', 'LIKE', '%voluntary%');
      })
      ->where('is_active', true)
      ->first();

    if (!$savingType) {
      Log::error("ShuPayoutService: SavingType untuk Simpanan Sukarela tidak ditemukan untuk cooperative #{$cooperativeId}");
      return null;
    }

    // Cari rekening yang sudah ada
    $savingAccount = SavingAccount::where('member_id', $member->id)
      ->where('cooperative_id', $cooperativeId)
      ->where('saving_type_id', $savingType->id)
      ->first();

    // Jika belum ada, buat rekening baru
    if (!$savingAccount) {
      $member->createSavingAccount($savingType);
      // Reload untuk mendapatkan rekening yang baru dibuat
      $savingAccount = SavingAccount::where('member_id', $member->id)
        ->where('cooperative_id', $cooperativeId)
        ->where('saving_type_id', $savingType->id)
        ->first();
      Log::info("ShuPayoutService: Rekening Simpanan Sukarela baru dibuat untuk member #{$member->id}");
    }

    return $savingAccount;
  }

  /**
   * Dapatkan payment method untuk pencairan SHU (transaksi internal)
   * 
   * @param int $cooperativeId
   * @return PaymentMethod
   * @throws \Exception
   */
  private function getPaymentMethodForShuPayout(int $cooperativeId): PaymentMethod
  {
    // Cari payment method khusus untuk pencairan SHU atau transaksi internal
    $paymentMethod = PaymentMethod::where('cooperative_id', $cooperativeId)
      ->where('is_active', true)
      ->where(function ($query) {
        $query->where('name', 'LIKE', '%pencairan shu%')
          ->orWhere('name', 'LIKE', '%transfer internal%')
          ->orWhere('name', 'LIKE', '%internal%')
          ->orWhere('name', 'LIKE', '%shu%');
      })
      ->first();

    // Jika tidak ada, cari payment method dengan type "other" atau "cash"
    if (!$paymentMethod) {
      $paymentMethod = PaymentMethod::where('cooperative_id', $cooperativeId)
        ->where('is_active', true)
        ->whereIn('type', ['other', 'cash'])
        ->orderByRaw("CASE WHEN type = 'other' THEN 1 ELSE 2 END")
        ->first();
    }

    // Jika masih tidak ada, ambil payment method aktif pertama
    if (!$paymentMethod) {
      $paymentMethod = PaymentMethod::where('cooperative_id', $cooperativeId)
        ->where('is_active', true)
        ->first();
    }

    if (!$paymentMethod) {
      throw new \Exception("Payment method tidak ditemukan untuk cooperative #{$cooperativeId}. Silakan buat payment method terlebih dahulu.");
    }

    return $paymentMethod;
  }

  /**
   * Generate reference number untuk transaksi pencairan SHU
   * Format: SHU + DDMMYYYY + 4 karakter random
   * Contoh: SHU25112025ZLDW
   * 
   * @param ShuDistribution $distribution
   * @return string
   */
  private function generateReferenceNumber(ShuDistribution $distribution): string
  {
    // Prefix SHU
    $prefix = 'SHU';

    // Tanggal saat ini
    $date = now();
    $day = $date->format('d');      // 2 digit tanggal
    $month = $date->format('m');    // 2 digit bulan
    $year = $date->format('Y');     // 4 digit tahun

    // Generate random string 4 karakter
    $random = strtoupper(substr(str_shuffle('ABCDEFGHIJKLMNOPQRSTUVWXYZ'), 0, 4));

    return $prefix . $day . $month . $year . $random;
  }
}
