<?php

namespace Database\Seeders;

use App\Models\ChartOfAccount;
use Illuminate\Database\Seeder;

class ChartOfAccountSeeder extends Seeder
{
  /**
   * Run the database seeds.
   */
  public function run(): void
  {
    $cooperativeId = 1;

    $accounts = [
      // ========== ASET (1xxx) ==========
      // Level 1: ASET
      [
        'cooperative_id' => $cooperativeId,
        'code' => '1000',
        'name' => 'ASET',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'parent_id' => null,
        'level' => 1,
        'order' => 1,
        'is_active' => true,
        'description' => 'Akun utama untuk semua aset',
      ],

      // Level 2: Aset Lancar
      [
        'cooperative_id' => $cooperativeId,
        'code' => '1100',
        'name' => 'Aset Lancar',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'parent_id' => null, // Akan di-update setelah parent dibuat
        'level' => 2,
        'order' => 1,
        'is_active' => true,
        'description' => 'Aset yang dapat dicairkan dalam waktu kurang dari 1 tahun',
      ],

      // Level 3: Detail Aset Lancar
      [
        'cooperative_id' => $cooperativeId,
        'code' => '1110',
        'name' => 'Kas',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'parent_id' => null,
        'level' => 3,
        'order' => 1,
        'is_active' => true,
        'description' => 'Uang tunai yang ada di kas koperasi',
      ],
      [
        'cooperative_id' => $cooperativeId,
        'code' => '1120',
        'name' => 'Bank',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'parent_id' => null,
        'level' => 3,
        'order' => 2,
        'is_active' => true,
        'description' => 'Saldo rekening bank koperasi',
      ],
      [
        'cooperative_id' => $cooperativeId,
        'code' => '1130',
        'name' => 'Piutang Anggota',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'parent_id' => null,
        'level' => 3,
        'order' => 3,
        'is_active' => true,
        'description' => 'Piutang dari pinjaman anggota',
      ],
      [
        'cooperative_id' => $cooperativeId,
        'code' => '1140',
        'name' => 'Piutang Bunga',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'parent_id' => null,
        'level' => 3,
        'order' => 4,
        'is_active' => true,
        'description' => 'Piutang bunga dari pinjaman anggota',
      ],

      // Level 2: Aset Tidak Lancar
      [
        'cooperative_id' => $cooperativeId,
        'code' => '1200',
        'name' => 'Aset Tidak Lancar',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'parent_id' => null,
        'level' => 2,
        'order' => 2,
        'is_active' => true,
        'description' => 'Aset yang tidak dapat dicairkan dalam waktu kurang dari 1 tahun',
      ],

      // Level 3: Detail Aset Tidak Lancar
      [
        'cooperative_id' => $cooperativeId,
        'code' => '1210',
        'name' => 'Peralatan',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'parent_id' => null,
        'level' => 3,
        'order' => 1,
        'is_active' => true,
        'description' => 'Peralatan kantor dan operasional',
      ],
      [
        'cooperative_id' => $cooperativeId,
        'code' => '1220',
        'name' => 'Akumulasi Penyusutan Peralatan',
        'account_type' => 'asset',
        'normal_balance' => 'credit',
        'parent_id' => null,
        'level' => 3,
        'order' => 2,
        'is_active' => true,
        'description' => 'Akumulasi penyusutan peralatan (contra account)',
      ],

      // ========== LIABILITAS (2xxx) ==========
      // Level 1: LIABILITAS
      [
        'cooperative_id' => $cooperativeId,
        'code' => '2000',
        'name' => 'LIABILITAS',
        'account_type' => 'liability',
        'normal_balance' => 'credit',
        'parent_id' => null,
        'level' => 1,
        'order' => 2,
        'is_active' => true,
        'description' => 'Akun utama untuk semua liabilitas',
      ],

      // Level 2: Liabilitas Jangka Pendek
      [
        'cooperative_id' => $cooperativeId,
        'code' => '2100',
        'name' => 'Liabilitas Jangka Pendek',
        'account_type' => 'liability',
        'normal_balance' => 'credit',
        'parent_id' => null,
        'level' => 2,
        'order' => 1,
        'is_active' => true,
        'description' => 'Kewajiban yang harus dibayar dalam waktu kurang dari 1 tahun',
      ],

      // Level 3: Detail Liabilitas Jangka Pendek
      [
        'cooperative_id' => $cooperativeId,
        'code' => '2110',
        'name' => 'Simpanan Pokok',
        'account_type' => 'liability',
        'normal_balance' => 'credit',
        'parent_id' => null,
        'level' => 3,
        'order' => 1,
        'is_active' => true,
        'description' => 'Simpanan pokok dari anggota',
      ],
      [
        'cooperative_id' => $cooperativeId,
        'code' => '2120',
        'name' => 'Simpanan Wajib',
        'account_type' => 'liability',
        'normal_balance' => 'credit',
        'parent_id' => null,
        'level' => 3,
        'order' => 2,
        'is_active' => true,
        'description' => 'Simpanan wajib dari anggota',
      ],
      [
        'cooperative_id' => $cooperativeId,
        'code' => '2130',
        'name' => 'Simpanan Sukarela',
        'account_type' => 'liability',
        'normal_balance' => 'credit',
        'parent_id' => null,
        'level' => 3,
        'order' => 3,
        'is_active' => true,
        'description' => 'Simpanan sukarela dari anggota',
      ],
      [
        'cooperative_id' => $cooperativeId,
        'code' => '2140',
        'name' => 'Hutang Usaha',
        'account_type' => 'liability',
        'normal_balance' => 'credit',
        'parent_id' => null,
        'level' => 3,
        'order' => 4,
        'is_active' => true,
        'description' => 'Hutang kepada supplier atau pihak ketiga',
      ],

      // ========== EKUITAS (3xxx) ==========
      // Level 1: EKUITAS
      [
        'cooperative_id' => $cooperativeId,
        'code' => '3000',
        'name' => 'EKUITAS',
        'account_type' => 'equity',
        'normal_balance' => 'credit',
        'parent_id' => null,
        'level' => 1,
        'order' => 3,
        'is_active' => true,
        'description' => 'Akun utama untuk semua ekuitas',
      ],

      // Level 2: Modal
      [
        'cooperative_id' => $cooperativeId,
        'code' => '3100',
        'name' => 'Modal',
        'account_type' => 'equity',
        'normal_balance' => 'credit',
        'parent_id' => null,
        'level' => 2,
        'order' => 1,
        'is_active' => true,
        'description' => 'Modal koperasi',
      ],

      // Level 3: Detail Modal
      [
        'cooperative_id' => $cooperativeId,
        'code' => '3110',
        'name' => 'Modal Awal',
        'account_type' => 'equity',
        'normal_balance' => 'credit',
        'parent_id' => null,
        'level' => 3,
        'order' => 1,
        'is_active' => true,
        'description' => 'Modal awal koperasi',
      ],

      // Level 2: SHU
      [
        'cooperative_id' => $cooperativeId,
        'code' => '3200',
        'name' => 'SHU',
        'account_type' => 'equity',
        'normal_balance' => 'credit',
        'parent_id' => null,
        'level' => 2,
        'order' => 2,
        'is_active' => true,
        'description' => 'Sisa Hasil Usaha',
      ],

      // Level 3: Detail SHU
      [
        'cooperative_id' => $cooperativeId,
        'code' => '3210',
        'name' => 'SHU Belum Dibagikan',
        'account_type' => 'equity',
        'normal_balance' => 'credit',
        'parent_id' => null,
        'level' => 3,
        'order' => 1,
        'is_active' => true,
        'description' => 'SHU yang belum dibagikan ke anggota',
      ],

      // Level 2: Cadangan
      [
        'cooperative_id' => $cooperativeId,
        'code' => '3300',
        'name' => 'Cadangan',
        'account_type' => 'equity',
        'normal_balance' => 'credit',
        'parent_id' => null,
        'level' => 2,
        'order' => 3,
        'is_active' => true,
        'description' => 'Cadangan koperasi',
      ],

      // ========== PENDAPATAN (4xxx) ==========
      // Level 1: PENDAPATAN
      [
        'cooperative_id' => $cooperativeId,
        'code' => '4000',
        'name' => 'PENDAPATAN',
        'account_type' => 'revenue',
        'normal_balance' => 'credit',
        'parent_id' => null,
        'level' => 1,
        'order' => 4,
        'is_active' => true,
        'description' => 'Akun utama untuk semua pendapatan',
      ],

      // Level 2: Pendapatan Operasional
      [
        'cooperative_id' => $cooperativeId,
        'code' => '4100',
        'name' => 'Pendapatan Operasional',
        'account_type' => 'revenue',
        'normal_balance' => 'credit',
        'parent_id' => null,
        'level' => 2,
        'order' => 1,
        'is_active' => true,
        'description' => 'Pendapatan dari operasional koperasi',
      ],

      // Level 3: Detail Pendapatan Operasional
      [
        'cooperative_id' => $cooperativeId,
        'code' => '4110',
        'name' => 'Pendapatan Bunga Pinjaman',
        'account_type' => 'revenue',
        'normal_balance' => 'credit',
        'parent_id' => null,
        'level' => 3,
        'order' => 1,
        'is_active' => true,
        'description' => 'Pendapatan dari bunga pinjaman anggota',
      ],
      [
        'cooperative_id' => $cooperativeId,
        'code' => '4120',
        'name' => 'Pendapatan Denda',
        'account_type' => 'revenue',
        'normal_balance' => 'credit',
        'parent_id' => null,
        'level' => 3,
        'order' => 2,
        'is_active' => true,
        'description' => 'Pendapatan dari denda keterlambatan angsuran',
      ],
      [
        'cooperative_id' => $cooperativeId,
        'code' => '4130',
        'name' => 'Pendapatan Provisi',
        'account_type' => 'revenue',
        'normal_balance' => 'credit',
        'parent_id' => null,
        'level' => 3,
        'order' => 3,
        'is_active' => true,
        'description' => 'Pendapatan dari provisi pinjaman',
      ],
      [
        'cooperative_id' => $cooperativeId,
        'code' => '4140',
        'name' => 'Pendapatan Administrasi',
        'account_type' => 'revenue',
        'normal_balance' => 'credit',
        'parent_id' => null,
        'level' => 3,
        'order' => 4,
        'is_active' => true,
        'description' => 'Pendapatan dari biaya administrasi',
      ],

      // ========== BEBAN (5xxx) ==========
      // Level 1: BEBAN
      [
        'cooperative_id' => $cooperativeId,
        'code' => '5000',
        'name' => 'BEBAN',
        'account_type' => 'expense',
        'normal_balance' => 'debit',
        'parent_id' => null,
        'level' => 1,
        'order' => 5,
        'is_active' => true,
        'description' => 'Akun utama untuk semua beban',
      ],

      // Level 2: Beban Operasional
      [
        'cooperative_id' => $cooperativeId,
        'code' => '5100',
        'name' => 'Beban Operasional',
        'account_type' => 'expense',
        'normal_balance' => 'debit',
        'parent_id' => null,
        'level' => 2,
        'order' => 1,
        'is_active' => true,
        'description' => 'Beban operasional koperasi',
      ],

      // Level 3: Detail Beban Operasional
      [
        'cooperative_id' => $cooperativeId,
        'code' => '5110',
        'name' => 'Beban Gaji',
        'account_type' => 'expense',
        'normal_balance' => 'debit',
        'parent_id' => null,
        'level' => 3,
        'order' => 1,
        'is_active' => true,
        'description' => 'Beban gaji karyawan',
      ],
      [
        'cooperative_id' => $cooperativeId,
        'code' => '5120',
        'name' => 'Beban Sewa',
        'account_type' => 'expense',
        'normal_balance' => 'debit',
        'parent_id' => null,
        'level' => 3,
        'order' => 2,
        'is_active' => true,
        'description' => 'Beban sewa kantor',
      ],
      [
        'cooperative_id' => $cooperativeId,
        'code' => '5130',
        'name' => 'Beban Listrik',
        'account_type' => 'expense',
        'normal_balance' => 'debit',
        'parent_id' => null,
        'level' => 3,
        'order' => 3,
        'is_active' => true,
        'description' => 'Beban listrik dan air',
      ],
      [
        'cooperative_id' => $cooperativeId,
        'code' => '5140',
        'name' => 'Beban Penyusutan',
        'account_type' => 'expense',
        'normal_balance' => 'debit',
        'parent_id' => null,
        'level' => 3,
        'order' => 4,
        'is_active' => true,
        'description' => 'Beban penyusutan peralatan',
      ],
    ];

    // Truncate table chart_of_accounts untuk cooperative_id tertentu
    ChartOfAccount::where('cooperative_id', $cooperativeId)->delete();

    // Create accounts
    foreach ($accounts as $account) {
      ChartOfAccount::create($account);
    }

    // Update parent_id untuk hierarki
    $this->updateParentIds($cooperativeId);
  }

  /**
   * Update parent_id untuk membuat hierarki yang benar
   */
  private function updateParentIds(int $cooperativeId): void
  {
    $accounts = ChartOfAccount::where('cooperative_id', $cooperativeId)->get()->keyBy('code');

    // Update parent untuk level 2
    if (isset($accounts['1100'])) {
      $accounts['1100']->update(['parent_id' => $accounts['1000']->id]);
    }
    if (isset($accounts['1200'])) {
      $accounts['1200']->update(['parent_id' => $accounts['1000']->id]);
    }
    if (isset($accounts['2100'])) {
      $accounts['2100']->update(['parent_id' => $accounts['2000']->id]);
    }
    if (isset($accounts['3100'])) {
      $accounts['3100']->update(['parent_id' => $accounts['3000']->id]);
    }
    if (isset($accounts['3200'])) {
      $accounts['3200']->update(['parent_id' => $accounts['3000']->id]);
    }
    if (isset($accounts['3300'])) {
      $accounts['3300']->update(['parent_id' => $accounts['3000']->id]);
    }
    if (isset($accounts['4100'])) {
      $accounts['4100']->update(['parent_id' => $accounts['4000']->id]);
    }
    if (isset($accounts['5100'])) {
      $accounts['5100']->update(['parent_id' => $accounts['5000']->id]);
    }

    // Update parent untuk level 3
    $level3Mapping = [
      '1110' => '1100',
      '1120' => '1100',
      '1130' => '1100',
      '1140' => '1100',
      '1210' => '1200',
      '1220' => '1200',
      '2110' => '2100',
      '2120' => '2100',
      '2130' => '2100',
      '2140' => '2100',
      '3110' => '3100',
      '3210' => '3200',
      '4110' => '4100',
      '4120' => '4100',
      '4130' => '4100',
      '4140' => '4100',
      '5110' => '5100',
      '5120' => '5100',
      '5130' => '5100',
      '5140' => '5100',
    ];

    foreach ($level3Mapping as $childCode => $parentCode) {
      if (isset($accounts[$childCode]) && isset($accounts[$parentCode])) {
        $accounts[$childCode]->update(['parent_id' => $accounts[$parentCode]->id]);
      }
    }
  }
}
