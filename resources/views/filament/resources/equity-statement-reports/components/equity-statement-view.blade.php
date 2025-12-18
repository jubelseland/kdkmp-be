@php
// Data sudah di-pass dari page
$hasData = ($equityData['total_beginning_equity'] ?? 0) > 0 ||
($equityData['total_additions'] ?? 0) > 0 ||
($equityData['total_reductions'] ?? 0) > 0 ||
count($equityData['grouped_accounts']['modal'] ?? []) > 0 ||
count($equityData['grouped_accounts']['shu'] ?? []) > 0;

// Get account balances for each category
$modalPokok = collect($equityData['grouped_accounts']['modal'] ?? [])->firstWhere('account_code', '3101');
$modalWajib = collect($equityData['grouped_accounts']['modal'] ?? [])->firstWhere('account_code', '3102');
$shu = collect($equityData['grouped_accounts']['shu'] ?? [])->firstWhere('account_code', '3106');
$cadangan = collect($equityData['grouped_accounts']['cadangan'] ?? []);
$hibah = collect($equityData['grouped_accounts']['hibah'] ?? [])->firstWhere('account_code', '3103');

// Calculate ending balances (Saldo Awal + Penambahan - Pengurangan)
// Modal Pokok
$modalPokokBegin = $modalPokok['beginning_balance'] ?? 0;
$modalPokokAdd = $equityData['breakdown']['penambahan_modal_pokok'] ?? 0;
$modalPokokRed = $equityData['breakdown']['pengurangan_modal_pokok'] ?? 0;
$totalModalPokok = $modalPokokBegin + $modalPokokAdd - $modalPokokRed;

// Modal Wajib
$modalWajibBegin = $modalWajib['beginning_balance'] ?? 0;
$modalWajibAdd = $equityData['breakdown']['penambahan_modal_wajib'] ?? 0;
$modalWajibRed = $equityData['breakdown']['pengurangan_modal_wajib'] ?? 0;
$totalModalWajib = $modalWajibBegin + $modalWajibAdd - $modalWajibRed;

// SHU (Sisa Hasil Usaha)
$shuBegin = $shu['beginning_balance'] ?? 0;
$shuAdd = $equityData['breakdown']['sisa_hasil_usaha'] ?? 0;
$shuRed = $equityData['breakdown']['pembagian_shu'] ?? 0;
$totalShu = $shuBegin + $shuAdd - $shuRed;

// Cadangan
$cadanganBegin = $cadangan->sum('beginning_balance');
$cadanganAdd = $equityData['breakdown']['pembagian_shu'] ?? 0; // Alokasi dari SHU
$cadanganRed = 0; // Pengurangan cadangan (bisa ditambahkan jika ada)
$totalCadangan = $cadanganBegin + $cadanganAdd - $cadanganRed;

// Hibah
$hibahBegin = $hibah['beginning_balance'] ?? 0;
$hibahAdd = $equityData['breakdown']['penerimaan_hibah'] ?? 0;
$hibahRed = 0;
$totalHibah = $hibahBegin + $hibahAdd - $hibahRed;

// OCI (Penghasilan Komprehensif Lain) - Akun 3107
$oci = collect($equityData['grouped_accounts']['other'] ?? [])->firstWhere('account_code', '3107');
$ociBegin = $oci['beginning_balance'] ?? 0;
$ociPeriod = $equityData['breakdown']['penghasilan_komprehensif_lain'] ?? 0;
$totalOci = $ociBegin + $ociPeriod;
@endphp

@if(!$hasData)
<div class="flex items-center justify-center min-h-[400px]">
  <div class="text-center max-w-2xl w-full px-4">
    <!-- Icon -->
    <div class="mx-auto flex items-center justify-center h-20 w-20 rounded-full bg-gray-100 dark:bg-gray-800 mb-6">
      <svg class="h-12 w-12 text-gray-400 dark:text-gray-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
      </svg>
    </div>

    <!-- Heading -->
    <h3 class="text-2xl font-bold text-gray-900 dark:text-white mb-2">
      Tidak Ada Data Laporan
    </h3>

    <!-- Description -->
    <p class="text-gray-600 dark:text-gray-400 mb-6">
      Tidak ada data transaksi ekuitas untuk periode yang dipilih.
    </p>

    <!-- Period Info Card -->
    <div class="bg-primary-50 dark:bg-primary-900/20 border border-primary-200 dark:border-primary-800 rounded-lg p-4 mb-6">
      <div class="flex items-center justify-center gap-2 mb-2">
        <svg class="h-5 w-5 text-primary-600 dark:text-primary-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
        </svg>
        <span class="text-sm font-semibold text-primary-700 dark:text-primary-300">Periode Laporan</span>
      </div>
      <p class="text-center text-lg font-medium text-primary-900 dark:text-primary-100">
        {{ \Carbon\Carbon::parse($equityData['period_start'])->format('d/m/Y') }} - {{ \Carbon\Carbon::parse($equityData['period_end'])->format('d/m/Y') }}
      </p>
    </div>
  </div>
</div>
@else

<div class="space-y-6">
  <!-- Equity Statement Table -->
  <x-filament::section>
    <x-slot name="heading">
      Laporan Perubahan Ekuitas
    </x-slot>

    <x-slot name="description">
      Periode: {{ \Carbon\Carbon::parse($equityData['period_start'])->format('d/m/Y') }} - {{ \Carbon\Carbon::parse($equityData['period_end'])->format('d/m/Y') }}
    </x-slot>

    <div class="overflow-x-auto">
      <table class="w-full min-w-full divide-y divide-gray-200 dark:divide-gray-700">
        <thead>
          <tr>
            <th class="px-4 py-3 text-center text-sm font-bold text-white bg-red-600 dark:bg-red-700 uppercase tracking-wider border-r border-red-700 dark:border-red-800 rounded-tl-lg">
              Keterangan
            </th>
            <th class="px-4 py-3 text-center text-sm font-bold text-white bg-red-600 dark:bg-red-700 uppercase tracking-wider border-r border-red-700 dark:border-red-800">
              Simpanan Pokok
            </th>
            <th class="px-4 py-3 text-center text-sm font-bold text-white bg-red-600 dark:bg-red-700 uppercase tracking-wider border-r border-red-700 dark:border-red-800">
              Simpanan Wajib
            </th>
            <th class="px-4 py-3 text-center text-sm font-bold text-white bg-red-600 dark:bg-red-700 uppercase tracking-wider border-r border-red-700 dark:border-red-800">
              Sisa Hasil Usaha
            </th>
            <th class="px-4 py-3 text-center text-sm font-bold text-white bg-red-600 dark:bg-red-700 uppercase tracking-wider border-r border-red-700 dark:border-red-800">
              Cadangan
            </th>
            <th class="px-4 py-3 text-center text-sm font-bold text-white bg-red-600 dark:bg-red-700 uppercase tracking-wider border-r border-red-700 dark:border-red-800">
              Hibah
            </th>
            <th class="px-4 py-3 text-center text-sm font-bold text-white bg-red-600 dark:bg-red-700 uppercase tracking-wider rounded-tr-lg">
              Penghasilan Komprehensif Lain
            </th>
          </tr>
        </thead>
        <tbody class="bg-white dark:bg-gray-900 divide-y divide-gray-200 dark:divide-gray-700">
          <!-- Saldo Awal -->
          <tr class="bg-yellow-50 dark:bg-yellow-900/20">
            <td class="px-4 py-3 text-sm font-semibold text-gray-900 dark:text-white border-r border-gray-200 dark:border-gray-700">
              Saldo {{ \Carbon\Carbon::parse($equityData['period_start'])->subDay()->format('d M Y') }}
            </td>
            <td class="px-4 py-3 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700">
              @if(($modalPokok['beginning_balance'] ?? 0) > 0)
              {{ number_format($modalPokok['beginning_balance'], 0, ',', '.') }}
              @else
              -
              @endif
            </td>
            <td class="px-4 py-3 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700">
              @if(($modalWajib['beginning_balance'] ?? 0) > 0)
              {{ number_format($modalWajib['beginning_balance'], 0, ',', '.') }}
              @else
              -
              @endif
            </td>
            <td class="px-4 py-3 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700">
              @if(($shu['beginning_balance'] ?? 0) > 0)
              {{ number_format($shu['beginning_balance'], 0, ',', '.') }}
              @else
              -
              @endif
            </td>
            <td class="px-4 py-3 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700">
              @if($cadangan->sum('beginning_balance') > 0)
              {{ number_format($cadangan->sum('beginning_balance'), 0, ',', '.') }}
              @else
              -
              @endif
            </td>
            <td class="px-4 py-3 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700">
              @if(($hibah['beginning_balance'] ?? 0) > 0)
              {{ number_format($hibah['beginning_balance'], 0, ',', '.') }}
              @else
              -
              @endif
            </td>
            <td class="px-4 py-3 text-sm text-right text-gray-700 dark:text-gray-300">
              @if($ociBegin > 0)
              {{ number_format($ociBegin, 0, ',', '.') }}
              @else
              -
              @endif
            </td>
          </tr>

          <!-- Perubahan Ekuitas -->
          <tr>
            <td class="px-4 py-2 text-sm font-semibold text-gray-900 dark:text-white border-r border-gray-200 dark:border-gray-700" colspan="7">
              Perubahan ekuitas di {{ \Carbon\Carbon::parse($equityData['period_start'])->format('Y') }}:
            </td>
          </tr>

          <!-- Sisa Hasil Usaha -->
          <tr class="hover:bg-gray-50 dark:hover:bg-gray-800">
            <td class="px-6 py-2 text-sm text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700">
              Sisa hasil usaha
            </td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right font-medium text-success-600 dark:text-success-400 border-r border-gray-200 dark:border-gray-700">
              {{ number_format($equityData['breakdown']['sisa_hasil_usaha'] ?? 0, 0, ',', '.') }}
            </td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300"></td>
          </tr>

          <!-- Penghasilan Komprehensif Lain -->
          <tr class="hover:bg-gray-50 dark:hover:bg-gray-800">
            <td class="px-6 py-2 text-sm text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700">
              Penghasilan komprehensif lain
            </td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right font-medium text-success-600 dark:text-success-400">
              @if(($ociPeriod ?? 0) > 0)
              {{ number_format($ociPeriod, 0, ',', '.') }}
              @else
              -
              @endif
            </td>
          </tr>

          <!-- Pembagian Sisa Hasil Usaha -->
          <tr class="hover:bg-gray-50 dark:hover:bg-gray-800">
            <td class="px-6 py-2 text-sm text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700">
              Pembagian Sisa Hasil Usaha
            </td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right font-medium text-danger-600 dark:text-danger-400 border-r border-gray-200 dark:border-gray-700">
              @if(($equityData['breakdown']['pembagian_shu'] ?? 0) > 0)
              ({{ number_format($equityData['breakdown']['pembagian_shu'], 0, ',', '.') }})
              @else
              -
              @endif
            </td>
            <td class="px-4 py-2 text-sm text-right font-medium text-success-600 dark:text-success-400 border-r border-gray-200 dark:border-gray-700">
              @if(($equityData['breakdown']['pembagian_shu'] ?? 0) > 0)
              {{ number_format($equityData['breakdown']['pembagian_shu'], 0, ',', '.') }}
              @else
              -
              @endif
            </td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300"></td>
          </tr>

          <!-- Penerimaan Hibah -->
          <tr class="hover:bg-gray-50 dark:hover:bg-gray-800">
            <td class="px-6 py-2 text-sm text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700">
              Penerimaan Hibah
            </td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right font-medium text-success-600 dark:text-success-400 border-r border-gray-200 dark:border-gray-700">
              @if(($equityData['breakdown']['penerimaan_hibah'] ?? 0) > 0)
              {{ number_format($equityData['breakdown']['penerimaan_hibah'], 0, ',', '.') }}
              @else
              -
              @endif
            </td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300"></td>
          </tr>

          <!-- Penambahan Modal -->
          <tr>
            <td class="px-6 py-2 text-sm font-semibold text-gray-900 dark:text-white border-r border-gray-200 dark:border-gray-700">
              Penambahan modal
            </td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300"></td>
          </tr>

          <tr class="hover:bg-gray-50 dark:hover:bg-gray-800">
            <td class="px-8 py-2 text-sm text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700">
              Simpanan Pokok
            </td>
            <td class="px-4 py-2 text-sm text-right font-medium text-success-600 dark:text-success-400 border-r border-gray-200 dark:border-gray-700">
              @if(($equityData['breakdown']['penambahan_modal_pokok'] ?? 0) > 0)
              {{ number_format($equityData['breakdown']['penambahan_modal_pokok'], 0, ',', '.') }}
              @else
              -
              @endif
            </td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300"></td>
          </tr>

          <tr class="hover:bg-gray-50 dark:hover:bg-gray-800">
            <td class="px-8 py-2 text-sm text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700">
              Simpanan Wajib
            </td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right font-medium text-success-600 dark:text-success-400 border-r border-gray-200 dark:border-gray-700">
              @if(($equityData['breakdown']['penambahan_modal_wajib'] ?? 0) > 0)
              {{ number_format($equityData['breakdown']['penambahan_modal_wajib'], 0, ',', '.') }}
              @else
              -
              @endif
            </td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300"></td>
          </tr>

          <!-- Pengurangan Modal -->
          <tr>
            <td class="px-6 py-2 text-sm font-semibold text-gray-900 dark:text-white border-r border-gray-200 dark:border-gray-700">
              Pengurangan modal
            </td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300"></td>
          </tr>

          <tr class="hover:bg-gray-50 dark:hover:bg-gray-800">
            <td class="px-8 py-2 text-sm text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700">
              Simpanan Pokok
            </td>
            <td class="px-4 py-2 text-sm text-right font-medium text-danger-600 dark:text-danger-400 border-r border-gray-200 dark:border-gray-700">
              @if(($equityData['breakdown']['pengurangan_modal_pokok'] ?? 0) > 0)
              ({{ number_format($equityData['breakdown']['pengurangan_modal_pokok'], 0, ',', '.') }})
              @else
              -
              @endif
            </td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300"></td>
          </tr>

          <tr class="hover:bg-gray-50 dark:hover:bg-gray-800">
            <td class="px-8 py-2 text-sm text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700">
              Simpanan Wajib
            </td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right font-medium text-danger-600 dark:text-danger-400 border-r border-gray-200 dark:border-gray-700">
              @if(($equityData['breakdown']['pengurangan_modal_wajib'] ?? 0) > 0)
              ({{ number_format($equityData['breakdown']['pengurangan_modal_wajib'], 0, ',', '.') }})
              @else
              -
              @endif
            </td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300 border-r border-gray-200 dark:border-gray-700"></td>
            <td class="px-4 py-2 text-sm text-right text-gray-700 dark:text-gray-300"></td>
          </tr>

          <!-- Saldo Akhir -->
          <tr class="bg-success-50 dark:bg-success-900/20 border-t-2 border-gray-300 dark:border-gray-600">
            <td class="px-4 py-3 text-sm font-bold text-gray-900 dark:text-white border-r border-gray-200 dark:border-gray-700">
              Saldo {{ \Carbon\Carbon::parse($equityData['period_end'])->format('d M Y') }}
            </td>
            <td class="px-4 py-3 text-sm text-right font-bold text-success-600 dark:text-success-400 border-r border-gray-200 dark:border-gray-700">
              @if($totalModalPokok > 0)
              {{ number_format($totalModalPokok, 0, ',', '.') }}
              @else
              -
              @endif
            </td>
            <td class="px-4 py-3 text-sm text-right font-bold text-success-600 dark:text-success-400 border-r border-gray-200 dark:border-gray-700">
              @if($totalModalWajib > 0)
              {{ number_format($totalModalWajib, 0, ',', '.') }}
              @else
              -
              @endif
            </td>
            <td class="px-4 py-3 text-sm text-right font-bold text-success-600 dark:text-success-400 border-r border-gray-200 dark:border-gray-700">
              @if($totalShu > 0)
              {{ number_format($totalShu, 0, ',', '.') }}
              @else
              -
              @endif
            </td>
            <td class="px-4 py-3 text-sm text-right font-bold text-success-600 dark:text-success-400 border-r border-gray-200 dark:border-gray-700">
              @if($totalCadangan > 0)
              {{ number_format($totalCadangan, 0, ',', '.') }}
              @else
              -
              @endif
            </td>
            <td class="px-4 py-3 text-sm text-right font-bold text-success-600 dark:text-success-400 border-r border-gray-200 dark:border-gray-700">
              @if($totalHibah > 0)
              {{ number_format($totalHibah, 0, ',', '.') }}
              @else
              -
              @endif
            </td>
            <td class="px-4 py-3 text-sm text-right font-bold text-success-600 dark:text-success-400">
              @if($totalOci > 0)
              {{ number_format($totalOci, 0, ',', '.') }}
              @else
              -
              @endif
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </x-filament::section>
</div>
@endif