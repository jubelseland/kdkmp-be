@php
// Data sudah di-pass dari page
$hasData = $incomeStatement['total_revenue'] > 0 ||
$incomeStatement['total_expenses'] > 0 ||
count($incomeStatement['revenues']) > 0 ||
count($incomeStatement['expenses']) > 0;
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
      Tidak ada data transaksi untuk periode yang dipilih.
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
        {{ \Carbon\Carbon::parse($incomeStatement['period_start'])->format('d/m/Y') }} - {{ \Carbon\Carbon::parse($incomeStatement['period_end'])->format('d/m/Y') }}
      </p>
    </div>

    <!-- Instructions -->
    <div class="bg-gray-50 dark:bg-gray-800/50 rounded-lg p-6 border border-gray-200 dark:border-gray-700">
      <h4 class="text-lg font-semibold text-gray-900 dark:text-white mb-4 flex items-center gap-2">
        <svg class="h-5 w-5 text-gray-500 dark:text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
        </svg>
        Untuk melihat data laporan PHU, pastikan:
      </h4>
      <ul class="space-y-3 text-left">
        <li class="flex items-start gap-3">
          <svg class="h-5 w-5 text-success-500 dark:text-success-400 mt-0.5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
          </svg>
          <span class="text-gray-700 dark:text-gray-300">Sudah ada transaksi jurnal yang di-posting dalam periode tersebut</span>
        </li>
        <li class="flex items-start gap-3">
          <svg class="h-5 w-5 text-success-500 dark:text-success-400 mt-0.5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
          </svg>
          <span class="text-gray-700 dark:text-gray-300">Transaksi menggunakan akun dengan kategori: Pendapatan, HPP, atau Beban</span>
        </li>
        <li class="flex items-start gap-3">
          <svg class="h-5 w-5 text-success-500 dark:text-success-400 mt-0.5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
          </svg>
          <span class="text-gray-700 dark:text-gray-300">Periode yang dipilih sudah benar</span>
        </li>
      </ul>
    </div>
  </div>
</div>
@else

<!-- Income Statement View -->
<div class="space-y-6">
  <!-- Summary Cards -->
  @php
  // Total beban untuk tampilan: exclude 5401 (Beban Lainnya) karena sudah dihitung di blok Pendapatan/Beban Lain-lain
  $displayTotalExpenses = collect($incomeStatement['expenses'] ?? [])
  ->reject(fn($expense) => ($expense['code'] ?? null) === '5401')
  ->sum('amount');
  @endphp

  <div class="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-5 gap-4">
    <x-filament::section>
      <x-slot name="heading">Total Pendapatan</x-slot>
      <div class="text-2xl font-bold text-info-600">
        Rp {{ number_format($incomeStatement['total_revenue'], 0, ',', '.') }}
      </div>
    </x-filament::section>

    <x-filament::section>
      <x-slot name="heading">Total HPP</x-slot>
      <div class="text-2xl font-bold text-danger-600">
        Rp {{ number_format($incomeStatement['total_cogs'], 0, ',', '.') }}
      </div>
    </x-filament::section>

    <x-filament::section>
      <x-slot name="heading">Total Beban</x-slot>
      {{-- Widget menampilkan total beban dari service (semua beban termasuk 5401) --}}
      <div class="text-2xl font-bold text-danger-600">
        Rp {{ number_format($incomeStatement['total_expenses'], 0, ',', '.') }}
      </div>
    </x-filament::section>

    <x-filament::section>
      <x-slot name="heading">SHU Sebelum Pajak</x-slot>
      <div class="text-2xl font-bold {{ $incomeStatement['income_before_tax'] >= 0 ? 'text-success-600' : 'text-danger-600' }}">
        Rp {{ number_format($incomeStatement['income_before_tax'], 0, ',', '.') }}
      </div>
    </x-filament::section>

    <x-filament::section>
      <x-slot name="heading">SHU Setelah Pajak</x-slot>
      <div class="text-2xl font-bold {{ $incomeStatement['net_income'] >= 0 ? 'text-success-600' : 'text-danger-600' }}">
        Rp {{ number_format($incomeStatement['net_income'], 0, ',', '.') }}
      </div>
    </x-filament::section>
  </div>

  @php
    $memberSummary = $incomeStatement['member_summary'] ?? null;
  @endphp
  @if($memberSummary && ($memberSummary['member'] + $memberSummary['non_member']) > 0)
  <x-filament::section>
    <x-slot name="heading">Pendapatan Usaha: Anggota dan Non Anggota</x-slot>
    <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
      <div>
        <div class="text-sm text-gray-500 dark:text-gray-400">Dari anggota</div>
        <div class="text-xl font-bold text-success-600">Rp {{ number_format($memberSummary['member'], 0, ',', '.') }}</div>
      </div>
      <div>
        <div class="text-sm text-gray-500 dark:text-gray-400">Dari non anggota</div>
        <div class="text-xl font-bold text-warning-600">Rp {{ number_format($memberSummary['non_member'], 0, ',', '.') }}</div>
      </div>
      <div>
        <div class="text-sm text-gray-500 dark:text-gray-400">Porsi dari anggota</div>
        <div class="text-xl font-bold">{{ number_format($memberSummary['member_percentage'], 1, ',', '.') }}%</div>
      </div>
      <div>
        <div class="text-sm text-gray-500 dark:text-gray-400">Belum dibedakan</div>
        <div class="text-xl font-bold">Rp {{ number_format($memberSummary['undifferentiated'], 0, ',', '.') }}</div>
      </div>
    </div>
  </x-filament::section>
  @endif

  <!-- Hierarchical Table -->
  <x-filament::section>
    <x-slot name="heading">Detail Laporan Perhitungan Hasil Usaha</x-slot>

    <div class="overflow-x-auto">
      <table class="w-full divide-y divide-gray-200 dark:divide-gray-700">
        <thead class="bg-gray-50 dark:bg-gray-800">
          <tr>
            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Kode Akun</th>
            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Nama Akun</th>
            <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Jumlah</th>
          </tr>
        </thead>
        <tbody class="bg-white dark:bg-gray-900 divide-y divide-gray-200 dark:divide-gray-700">
          <!-- PENDAPATAN -->
          <tr class="bg-success-50 dark:bg-success-900/20">
            <td colspan="3" class="px-4 py-2 font-bold text-success-700 dark:text-success-400">PENDAPATAN</td>
          </tr>

          @php
          // Tampilkan semua unit yang punya pendapatan atau HPP,
          // agar HPP unit tanpa pendapatan (mis. "Lainnya") tetap terlihat.
          $units = collect(array_keys($incomeStatement['revenues'] ?? []))
          ->merge(array_keys($incomeStatement['cogs'] ?? []))
          ->unique()
          ->values();
          @endphp

          @foreach($units as $unitName)
          @php
          $revenues = $incomeStatement['revenues'][$unitName] ?? [];
          $unitCogs = $incomeStatement['cogs'][$unitName] ?? [];
          @endphp
          <tr class="bg-gray-50 dark:bg-gray-800">
            <td colspan="3" class="px-6 py-2 font-semibold text-gray-700 dark:text-gray-300">* {{ $unitName }}</td>
          </tr>

          @foreach($revenues as $revenue)
          <tr>
            <td class="px-8 py-2 text-sm text-gray-900 dark:text-gray-100">{{ $revenue['code'] }}</td>
            <td class="px-4 py-2 text-sm text-gray-700 dark:text-gray-300">{{ $revenue['name'] }}</td>
            <td class="px-4 py-2 text-sm text-right text-success-600 dark:text-success-400 font-medium">
              Rp {{ number_format($revenue['amount'], 0, ',', '.') }}
            </td>
          </tr>
          @endforeach

          <!-- Laba Kotor per Unit -->
          @php
          $unitRevenue = collect($revenues)->sum('amount');
          $unitCOGS = collect($unitCogs)->sum('amount');
          $unitGrossProfit = $unitRevenue - $unitCOGS;
          @endphp
          @if($unitCOGS > 0)
          @foreach($unitCogs as $cogs)
          <tr>
            <td class="px-8 py-2 text-sm text-gray-900 dark:text-gray-100">{{ $cogs['code'] }}</td>
            <td class="px-4 py-2 text-sm text-gray-700 dark:text-gray-300">{{ $cogs['name'] }}</td>
            <td class="px-4 py-2 text-sm text-right text-danger-600 dark:text-danger-400 font-medium">
              Rp {{ number_format($cogs['amount'], 0, ',', '.') }}
            </td>
          </tr>
          @endforeach
          <tr class="bg-gray-100 dark:bg-gray-800">
            <td colspan="2" class="px-8 py-2 text-sm font-semibold text-gray-700 dark:text-gray-300">
              Laba Kotor {{ $unitName }}
            </td>
            <td class="px-4 py-2 text-sm text-right font-bold {{ $unitGrossProfit >= 0 ? 'text-success-600' : 'text-danger-600' }}">
              Rp {{ number_format($unitGrossProfit, 0, ',', '.') }}
            </td>
          </tr>
          @else
          <!-- Untuk Unit Simpan Pinjam yang tidak ada HPP -->
          <tr class="bg-gray-100 dark:bg-gray-800">
            <td colspan="2" class="px-8 py-2 text-sm font-semibold text-gray-700 dark:text-gray-300">
              Laba Hasil {{ $unitName }}
            </td>
            <td class="px-4 py-2 text-sm text-right font-bold text-success-600">
              Rp {{ number_format($unitRevenue, 0, ',', '.') }}
            </td>
          </tr>
          @endif
          @endforeach

          <!-- Total Pendapatan (sebelum dikurangi HPP) -->
          <tr class="bg-success-100 dark:bg-success-900/30">
            <td colspan="2" class="px-4 py-2 font-bold text-success-700 dark:text-success-400">Total Pendapatan</td>
            <td class="px-4 py-2 text-right font-bold text-success-700 dark:text-success-400">
              Rp {{ number_format($incomeStatement['total_revenue'], 0, ',', '.') }}
            </td>
          </tr>

          <!-- BEBAN -->
          <tr class="bg-danger-50 dark:bg-danger-900/20">
            <td colspan="3" class="px-4 py-2 font-bold text-danger-700 dark:text-danger-400">BEBAN</td>
          </tr>

          @foreach($incomeStatement['expenses'] as $expense)
          {{-- Jangan tampilkan 5401 di blok BEBAN, karena sudah ditampilkan di blok Pendapatan/Beban Lain-lain --}}
          @if(($expense['code'] ?? null) !== '5401')
          <tr>
            <td class="px-6 py-2 text-sm text-gray-900 dark:text-gray-100">{{ $expense['code'] }}</td>
            <td class="px-4 py-2 text-sm text-gray-700 dark:text-gray-300">{{ $expense['name'] }}</td>
            <td class="px-4 py-2 text-sm text-right text-danger-600 dark:text-danger-400 font-medium">
              Rp {{ number_format($expense['amount'], 0, ',', '.') }}
            </td>
          </tr>
          @endif
          @endforeach

          <!-- Total Beban (exclude 5401) -->
          <tr class="bg-danger-100 dark:bg-danger-900/30">
            <td colspan="2" class="px-4 py-2 font-bold text-danger-700 dark:text-danger-400">Total Beban</td>
            <td class="px-4 py-2 text-right font-bold text-danger-700 dark:text-danger-400">
              Rp {{ number_format($displayTotalExpenses, 0, ',', '.') }}
            </td>
          </tr>

          <!-- PENDAPATAN/BEBAN LAIN-LAIN (semua akun 42xx & 5401) -->
          @php
          $allOtherIncome = collect($incomeStatement['other_income'] ?? []);
          $totalOtherIncome = $allOtherIncome->sum('amount');

          $bebanLainLain = 0;
          $bebanLainLainName = 'Beban Lainnya';
          foreach ($incomeStatement['expenses'] ?? [] as $expense) {
          if (($expense['code'] ?? null) === '5401') {
          $bebanLainLain = $expense['amount'] ?? 0;
          $bebanLainLainName = $expense['name'] ?? 'Beban Lainnya';
          break;
          }
          }

          $netPendapatanBebanLainLain = $totalOtherIncome - $bebanLainLain;
          @endphp

          @if($totalOtherIncome > 0 || $bebanLainLain > 0)
          <tr class="bg-warning-50 dark:bg-warning-900/20">
            <td colspan="3" class="px-4 py-2 font-bold text-warning-700 dark:text-warning-400">PENDAPATAN/BEBAN LAIN-LAIN</td>
          </tr>

          @if($totalOtherIncome > 0)
          @foreach($allOtherIncome as $otherIncome)
          <tr>
            <td class="px-6 py-2 text-sm text-gray-900 dark:text-gray-100">{{ $otherIncome['code'] }}</td>
            <td class="px-4 py-2 text-sm text-gray-700 dark:text-gray-300">{{ $otherIncome['name'] }}</td>
            <td class="px-4 py-2 text-sm text-right text-success-600 dark:text-success-400 font-medium">
              Rp {{ number_format($otherIncome['amount'], 0, ',', '.') }}
            </td>
          </tr>
          @endforeach
          @endif

          @if($bebanLainLain > 0)
          <tr>
            <td class="px-6 py-2 text-sm text-gray-900 dark:text-gray-100">5401</td>
            <td class="px-4 py-2 text-sm text-gray-700 dark:text-gray-300">{{ $bebanLainLainName }}</td>
            <td class="px-4 py-2 text-sm text-right text-danger-600 dark:text-danger-400 font-medium">
              Rp {{ number_format($bebanLainLain, 0, ',', '.') }}
            </td>
          </tr>
          @endif

          <!-- Total Pendapatan/Beban Lain-lain (semua 42xx - 5401) -->
          <tr class="bg-warning-100 dark:bg-warning-900/30">
            <td colspan="2" class="px-4 py-2 font-bold text-warning-700 dark:text-warning-400">
              Total Pendapatan/Beban Lain-lain
            </td>
            <td class="px-4 py-2 text-sm text-right font-bold {{ $netPendapatanBebanLainLain >= 0 ? 'text-success-600' : 'text-danger-600' }}">
              Rp {{ number_format($netPendapatanBebanLainLain, 0, ',', '.') }}
            </td>
          </tr>
          @endif

          <!-- SUMMARY -->
          <tr class="bg-primary-50 dark:bg-primary-900/20">
            <td colspan="3" class="px-4 py-2 font-bold text-primary-700 dark:text-primary-400">RINGKASAN</td>
          </tr>

          <tr>
            <td colspan="2" class="px-6 py-2 text-sm font-semibold text-gray-700 dark:text-gray-300">SHU BERSIH SEBELUM PAJAK</td>
            <td class="px-4 py-2 text-sm text-right font-bold {{ $incomeStatement['income_before_tax'] >= 0 ? 'text-success-600' : 'text-danger-600' }}">
              Rp {{ number_format($incomeStatement['income_before_tax'], 0, ',', '.') }}
            </td>
          </tr>

          <tr>
            <td colspan="2" class="px-6 py-2 text-sm font-semibold text-gray-700 dark:text-gray-300">{{ $incomeStatement['tax_label'] ?? 'Pajak penghasilan badan' }}</td>
            <td class="px-4 py-2 text-sm text-right font-bold text-danger-600">
              Rp {{ number_format($incomeStatement['tax'], 0, ',', '.') }}
            </td>
          </tr>

          <tr>
            <td colspan="2" class="px-6 py-2 text-sm font-semibold text-gray-700 dark:text-gray-300">SHU BERSIH SETELAH PAJAK</td>
            <td class="px-4 py-2 text-sm text-right font-bold {{ $incomeStatement['net_income'] >= 0 ? 'text-success-600' : 'text-danger-600' }}">
              Rp {{ number_format($incomeStatement['net_income'], 0, ',', '.') }}
            </td>
          </tr>

          <tr>
            <td colspan="2" class="px-6 py-2 text-sm font-semibold text-gray-700 dark:text-gray-300">Penghasilan Komprehensif Lain</td>
            <td class="px-4 py-2 text-sm text-right font-medium text-gray-600">
              Rp {{ number_format($incomeStatement['other_comprehensive_income'], 0, ',', '.') }}
            </td>
          </tr>

          <tr class="bg-primary-100 dark:bg-primary-900/30">
            <td colspan="2" class="px-4 py-2 font-bold text-primary-700 dark:text-primary-400">PENGHASILAN KOMPREHENSIF (SHU)</td>
            <td class="px-4 py-2 text-right font-bold text-primary-700 dark:text-primary-400 text-lg">
              Rp {{ number_format($incomeStatement['comprehensive_income'], 0, ',', '.') }}
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </x-filament::section>
</div>
@endif