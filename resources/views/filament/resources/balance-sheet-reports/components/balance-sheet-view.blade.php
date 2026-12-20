@php
// Ensure balanceSheetData exists
if (!isset($balanceSheetData)) {
$balanceSheetData = [
'date' => now()->format('Y-m-d'),
'assets' => [
'current_assets' => [],
'total_current_assets' => 0,
'fixed_assets' => [],
'total_fixed_assets' => 0,
'intangible_assets' => [],
'total_intangible_assets' => 0,
'total_assets' => 0,
],
'liabilities' => [
'current_liabilities' => [],
'total_current_liabilities' => 0,
'long_term_liabilities' => [],
'total_long_term_liabilities' => 0,
'total_liabilities' => 0,
],
'equity' => [
'equity_accounts' => [],
'total_equity' => 0,
],
'total_liabilities_and_equity' => 0,
'is_balanced' => true,
];
}

$hasData = $balanceSheetData['assets']['total_assets'] > 0 ||
$balanceSheetData['liabilities']['total_liabilities'] > 0 ||
$balanceSheetData['equity']['total_equity'] > 0 ||
count($balanceSheetData['assets']['current_assets']) > 0 ||
count($balanceSheetData['assets']['fixed_assets']) > 0 ||
count($balanceSheetData['assets']['intangible_assets'] ?? []) > 0 ||
count($balanceSheetData['liabilities']['current_liabilities']) > 0 ||
count($balanceSheetData['liabilities']['long_term_liabilities']) > 0 ||
count($balanceSheetData['equity']['equity_accounts']) > 0;
@endphp

<div class="space-y-6">
  <!-- Summary Cards (Custom Widget) -->
  <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
    <x-filament::section>
      <x-slot name="heading">Total Aset</x-slot>
      <div class="text-2xl font-bold text-primary-600">
        Rp {{ number_format($balanceSheetData['assets']['total_assets'] ?? 0, 0, ',', '.') }}
      </div>
    </x-filament::section>

    <x-filament::section>
      <x-slot name="heading">Total Kewajiban</x-slot>
      <div class="text-2xl font-bold text-warning-600">
        Rp {{ number_format($balanceSheetData['liabilities']['total_liabilities'] ?? 0, 0, ',', '.') }}
      </div>
    </x-filament::section>

    <x-filament::section>
      <x-slot name="heading">Total Ekuitas</x-slot>
      <div class="text-2xl font-bold text-success-600">
        Rp {{ number_format($balanceSheetData['equity']['total_equity'] ?? 0, 0, ',', '.') }}
      </div>
    </x-filament::section>

    <x-filament::section>
      <x-slot name="heading">Status Keseimbangan</x-slot>
      <div class="text-lg font-bold {{ ($balanceSheetData['is_balanced'] ?? false) ? 'text-success-600' : 'text-danger-600' }}">
        {{ ($balanceSheetData['is_balanced'] ?? false) ? 'SEIMBANG' : 'TIDAK SEIMBANG' }}
      </div>
    </x-filament::section>
  </div>

  <!-- Balance Sheet Table -->
  <x-filament::section>
    <x-slot name="heading">
      Laporan Posisi Keuangan
    </x-slot>

    <x-slot name="description">
      Per Tanggal: {{ \Carbon\Carbon::parse($balanceSheetData['date'])->format('d/m/Y') }}
      @if($balanceSheetData['is_balanced'])
      <span class="ml-2 inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-success-100 text-success-800 dark:bg-success-900 dark:text-success-200">
        <svg class="w-3 h-3 mr-1" fill="currentColor" viewBox="0 0 20 20">
          <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
        </svg>
        Seimbang
      </span>
      @else
      <span class="ml-2 inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-danger-100 text-danger-800 dark:bg-danger-900 dark:text-danger-200">
        <svg class="w-3 h-3 mr-1" fill="currentColor" viewBox="0 0 20 20">
          <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd" />
        </svg>
        Tidak Seimbang
      </span>
      @endif
    </x-slot>

    <div class="overflow-x-auto">
      <table class="w-full min-w-full divide-y divide-gray-200 dark:divide-gray-700">
        <thead>
          <tr>
            <th class="px-4 py-3 text-left text-sm font-bold text-white bg-primary-600 dark:bg-primary-700 uppercase tracking-wider rounded-tl-lg">
              Keterangan
            </th>
            <th class="px-4 py-3 text-right text-sm font-bold text-white bg-primary-600 dark:bg-primary-700 uppercase tracking-wider rounded-tr-lg">
              Jumlah (Rp)
            </th>
          </tr>
        </thead>
        <tbody class="bg-white dark:bg-gray-900 divide-y divide-gray-200 dark:divide-gray-700">
          <!-- ASET -->
          <tr class="bg-primary-50 dark:bg-primary-900/20">
            <td class="px-4 py-3 text-sm font-bold text-primary-900 dark:text-primary-100 uppercase">
              ASET
            </td>
            <td class="px-4 py-3"></td>
          </tr>

          <!-- Aset Lancar -->
          <tr>
            <td class="px-6 py-2 text-sm font-semibold text-gray-900 dark:text-white">
              Aset Lancar
            </td>
            <td class="px-4 py-2"></td>
          </tr>

          @if(count($balanceSheetData['assets']['current_assets']) > 0)
          @foreach($balanceSheetData['assets']['current_assets'] as $asset)
          <tr class="hover:bg-gray-50 dark:hover:bg-gray-800">
            <td class="px-10 py-2 text-sm text-gray-700 dark:text-gray-300">
              {{ $asset['account_code'] }} - {{ $asset['account_name'] }}
            </td>
            <td class="px-4 py-2 text-sm text-right text-gray-900 dark:text-white font-medium">
              @if(abs($asset['amount']) > 0.01)
              {{ $asset['amount'] < 0 ? '-' : '' }}{{ number_format(abs($asset['amount']), 0, ',', '.') }}
              @else
              -
              @endif
            </td>
          </tr>
          @endforeach
          @else
          <tr>
            <td class="px-10 py-2 text-sm text-gray-500 dark:text-gray-400 italic text-center" colspan="2">
              Belum ada aset lancar
            </td>
          </tr>
          @endif

          <tr class="bg-gray-100 dark:bg-gray-800 border-t border-gray-300 dark:border-gray-600">
            <td class="px-8 py-2 text-sm font-semibold text-gray-900 dark:text-white">
              Total Aset Lancar
            </td>
            <td class="px-4 py-2 text-sm text-right font-bold text-gray-900 dark:text-white">
              {{ number_format($balanceSheetData['assets']['total_current_assets'], 0, ',', '.') }}
            </td>
          </tr>

          <!-- Aset Tetap -->
          <tr>
            <td class="px-6 py-2 text-sm font-semibold text-gray-900 dark:text-white">
              Aset Tetap
            </td>
            <td class="px-4 py-2"></td>
          </tr>

          @if(count($balanceSheetData['assets']['fixed_assets']) > 0)
          @foreach($balanceSheetData['assets']['fixed_assets'] as $asset)
          <tr class="hover:bg-gray-50 dark:hover:bg-gray-800">
            <td class="px-10 py-2 text-sm text-gray-700 dark:text-gray-300">
              {{ $asset['account_code'] }} - {{ $asset['account_name'] }}
            </td>
            <td class="px-4 py-2 text-sm text-right text-gray-900 dark:text-white font-medium">
              @if(($asset['net_amount'] ?? $asset['amount'] ?? 0) > 0)
              {{ number_format($asset['net_amount'] ?? $asset['amount'], 0, ',', '.') }}
              @else
              -
              @endif
            </td>
          </tr>
          @if(isset($asset['depreciation_amount']) && $asset['depreciation_amount'] > 0)
          <tr class="hover:bg-gray-50 dark:hover:bg-gray-800">
            <td class="px-14 py-1 text-xs text-gray-500 dark:text-gray-400 italic">
              Dikurangi: Akumulasi Penyusutan
              @if(isset($asset['depreciation_account']))
              ({{ $asset['depreciation_account']['account_code'] }})
              @endif
            </td>
            <td class="px-4 py-1 text-xs text-right text-gray-600 dark:text-gray-400">
              ({{ number_format($asset['depreciation_amount'], 0, ',', '.') }})
            </td>
          </tr>
          @endif
          @endforeach
          @else
          <tr>
            <td class="px-10 py-2 text-sm text-gray-500 dark:text-gray-400 italic text-center" colspan="2">
              Belum ada aset tetap
            </td>
          </tr>
          @endif

          <tr class="bg-gray-100 dark:bg-gray-800 border-t border-gray-300 dark:border-gray-600">
            <td class="px-8 py-2 text-sm font-semibold text-gray-900 dark:text-white">
              Total Aset Tetap
            </td>
            <td class="px-4 py-2 text-sm text-right font-bold text-gray-900 dark:text-white">
              {{ number_format($balanceSheetData['assets']['total_fixed_assets'], 0, ',', '.') }}
            </td>
          </tr>

          <!-- Aset Tak Berwujud -->
          <tr>
            <td class="px-6 py-2 text-sm font-semibold text-gray-900 dark:text-white">
              Aset Tak Berwujud
            </td>
            <td class="px-4 py-2"></td>
          </tr>

          @if(count($balanceSheetData['assets']['intangible_assets'] ?? []) > 0)
          @foreach($balanceSheetData['assets']['intangible_assets'] as $asset)
          <tr class="hover:bg-gray-50 dark:hover:bg-gray-800">
            <td class="px-10 py-2 text-sm text-gray-700 dark:text-gray-300">
              {{ $asset['account_code'] }} - {{ $asset['account_name'] }}
            </td>
            <td class="px-4 py-2 text-sm text-right text-gray-900 dark:text-white font-medium">
              @if(($asset['net_amount'] ?? $asset['amount'] ?? 0) > 0)
              {{ number_format($asset['net_amount'] ?? $asset['amount'], 0, ',', '.') }}
              @else
              -
              @endif
            </td>
          </tr>
          @if(isset($asset['depreciation_amount']) && $asset['depreciation_amount'] > 0)
          <tr class="hover:bg-gray-50 dark:hover:bg-gray-800">
            <td class="px-14 py-1 text-xs text-gray-500 dark:text-gray-400 italic">
              Dikurangi: Akumulasi Amortisasi
              @if(isset($asset['depreciation_account']))
              ({{ $asset['depreciation_account']['account_code'] }})
              @endif
            </td>
            <td class="px-4 py-1 text-xs text-right text-gray-600 dark:text-gray-400">
              ({{ number_format($asset['depreciation_amount'], 0, ',', '.') }})
            </td>
          </tr>
          @endif
          @endforeach
          @else
          <tr>
            <td class="px-10 py-2 text-sm text-gray-500 dark:text-gray-400 italic text-center" colspan="2">
              Belum ada aset tak berwujud
            </td>
          </tr>
          @endif

          <tr class="bg-gray-100 dark:bg-gray-800 border-t border-gray-300 dark:border-gray-600">
            <td class="px-8 py-2 text-sm font-semibold text-gray-900 dark:text-white">
              Total Aset Tak Berwujud
            </td>
            <td class="px-4 py-2 text-sm text-right font-bold text-gray-900 dark:text-white">
              {{ number_format($balanceSheetData['assets']['total_intangible_assets'] ?? 0, 0, ',', '.') }}
            </td>
          </tr>

          <!-- Total Aset -->
          <tr class="bg-primary-100 dark:bg-primary-900/30 border-t-2 border-primary-500 dark:border-primary-600">
            <td class="px-4 py-3 text-sm font-bold text-primary-900 dark:text-primary-100 uppercase">
              Total Aset
            </td>
            <td class="px-4 py-3 text-sm text-right font-bold text-primary-900 dark:text-primary-100 text-lg">
              {{ number_format($balanceSheetData['assets']['total_assets'], 0, ',', '.') }}
            </td>
          </tr>

          <!-- KEWAJIBAN -->
          <tr class="bg-warning-50 dark:bg-warning-900/20">
            <td class="px-4 py-3 text-sm font-bold text-warning-900 dark:text-warning-100 uppercase">
              KEWAJIBAN
            </td>
            <td class="px-4 py-3"></td>
          </tr>

          <!-- Kewajiban Jangka Pendek -->
          <tr>
            <td class="px-6 py-2 text-sm font-semibold text-gray-900 dark:text-white">
              Kewajiban Jangka Pendek
            </td>
            <td class="px-4 py-2"></td>
          </tr>

          @if(count($balanceSheetData['liabilities']['current_liabilities']) > 0)
          @foreach($balanceSheetData['liabilities']['current_liabilities'] as $liability)
          <tr class="hover:bg-gray-50 dark:hover:bg-gray-800">
            <td class="px-10 py-2 text-sm text-gray-700 dark:text-gray-300">
              {{ $liability['account_code'] }} - {{ $liability['account_name'] }}
            </td>
            <td class="px-4 py-2 text-sm text-right text-gray-900 dark:text-white font-medium">
              @if(abs($liability['amount']) > 0.01)
              {{ $liability['amount'] < 0 ? '-' : '' }}{{ number_format(abs($liability['amount']), 0, ',', '.') }}
              @else
              -
              @endif
            </td>
          </tr>
          @endforeach
          @else
          <tr>
            <td class="px-10 py-2 text-sm text-gray-500 dark:text-gray-400 italic text-center" colspan="2">
              Belum ada kewajiban jangka pendek
            </td>
          </tr>
          @endif

          <tr class="bg-gray-100 dark:bg-gray-800 border-t border-gray-300 dark:border-gray-600">
            <td class="px-8 py-2 text-sm font-semibold text-gray-900 dark:text-white">
              Total Kewajiban Jangka Pendek
            </td>
            <td class="px-4 py-2 text-sm text-right font-bold text-gray-900 dark:text-white">
              {{ number_format($balanceSheetData['liabilities']['total_current_liabilities'], 0, ',', '.') }}
            </td>
          </tr>

          <!-- Kewajiban Jangka Panjang -->
          <tr>
            <td class="px-6 py-2 text-sm font-semibold text-gray-900 dark:text-white">
              Kewajiban Jangka Panjang
            </td>
            <td class="px-4 py-2"></td>
          </tr>

          @if(count($balanceSheetData['liabilities']['long_term_liabilities']) > 0)
          @foreach($balanceSheetData['liabilities']['long_term_liabilities'] as $liability)
          <tr class="hover:bg-gray-50 dark:hover:bg-gray-800">
            <td class="px-10 py-2 text-sm text-gray-700 dark:text-gray-300">
              {{ $liability['account_code'] }} - {{ $liability['account_name'] }}
            </td>
            <td class="px-4 py-2 text-sm text-right text-gray-900 dark:text-white font-medium">
              @if(abs($liability['amount']) > 0.01)
              {{ $liability['amount'] < 0 ? '-' : '' }}{{ number_format(abs($liability['amount']), 0, ',', '.') }}
              @else
              -
              @endif
            </td>
          </tr>
          @endforeach
          @else
          <tr>
            <td class="px-10 py-2 text-sm text-gray-500 dark:text-gray-400 italic text-center" colspan="2">
              Belum ada kewajiban jangka panjang
            </td>
          </tr>
          @endif

          <tr class="bg-gray-100 dark:bg-gray-800 border-t border-gray-300 dark:border-gray-600">
            <td class="px-8 py-2 text-sm font-semibold text-gray-900 dark:text-white">
              Total Kewajiban Jangka Panjang
            </td>
            <td class="px-4 py-2 text-sm text-right font-bold text-gray-900 dark:text-white">
              {{ number_format($balanceSheetData['liabilities']['total_long_term_liabilities'], 0, ',', '.') }}
            </td>
          </tr>

          <!-- Total Kewajiban -->
          <tr class="bg-warning-100 dark:bg-warning-900/30 border-t-2 border-warning-500 dark:border-warning-600">
            <td class="px-4 py-3 text-sm font-bold text-warning-900 dark:text-warning-100 uppercase">
              Total Kewajiban
            </td>
            <td class="px-4 py-3 text-sm text-right font-bold text-warning-900 dark:text-warning-100 text-lg">
              {{ number_format($balanceSheetData['liabilities']['total_liabilities'], 0, ',', '.') }}
            </td>
          </tr>

          <!-- EKUITAS -->
          <tr class="bg-success-50 dark:bg-success-900/20">
            <td class="px-4 py-3 text-sm font-bold text-success-900 dark:text-success-100 uppercase">
              EKUITAS
            </td>
            <td class="px-4 py-3"></td>
          </tr>

          @if(count($balanceSheetData['equity']['equity_accounts']) > 0)
          @foreach($balanceSheetData['equity']['equity_accounts'] as $equity)
          <tr class="hover:bg-gray-50 dark:hover:bg-gray-800">
            <td class="px-6 py-2 text-sm text-gray-700 dark:text-gray-300">
              {{ filled($equity['account_code']) ? $equity['account_code'].' - ' : '' }}{{ $equity['account_name'] }}
            </td>
            <td class="px-4 py-2 text-sm text-right text-gray-900 dark:text-white font-medium">
              @if(abs($equity['amount']) > 0.01)
              {{ $equity['amount'] < 0 ? '-' : '' }}{{ number_format(abs($equity['amount']), 0, ',', '.') }}
              @else
              -
              @endif
            </td>
          </tr>
          @endforeach
          @else
          <tr>
            <td class="px-6 py-2 text-sm text-gray-500 dark:text-gray-400 italic text-center" colspan="2">
              Belum ada ekuitas
            </td>
          </tr>
          @endif

          <!-- Total Ekuitas -->
          <tr class="bg-success-100 dark:bg-success-900/30 border-t-2 border-success-500 dark:border-success-600">
            <td class="px-4 py-3 text-sm font-bold text-success-900 dark:text-success-100 uppercase">
              Total Ekuitas
            </td>
            <td class="px-4 py-3 text-sm text-right font-bold text-success-900 dark:text-success-100 text-lg">
              @php $totalEquity = $balanceSheetData['equity']['total_equity'] ?? 0; @endphp
              @if(abs($totalEquity) > 0.01)
              {{ $totalEquity < 0 ? '-' : '' }}{{ number_format(abs($totalEquity), 0, ',', '.') }}
              @else
              -
              @endif
            </td>
          </tr>

          <!-- Total Kewajiban dan Ekuitas -->
          <tr class="bg-gray-200 dark:bg-gray-700 border-t-4 border-gray-400 dark:border-gray-500">
            <td class="px-4 py-4 text-sm font-bold text-gray-900 dark:text-white uppercase text-lg">
              Total Kewajiban dan Ekuitas
            </td>
            <td class="px-4 py-4 text-sm text-right font-bold text-gray-900 dark:text-white text-xl">
              @php $totalLiabilitiesAndEquity = $balanceSheetData['total_liabilities_and_equity'] ?? 0; @endphp
              @if(abs($totalLiabilitiesAndEquity) > 0.01)
              {{ $totalLiabilitiesAndEquity < 0 ? '-' : '' }}{{ number_format(abs($totalLiabilitiesAndEquity), 0, ',', '.') }}
              @else
              -
              @endif
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </x-filament::section>

  @if(!$hasData)
  <!-- Info Card for Empty Data -->
  <x-filament::section>
    <div class="flex items-center justify-center py-8">
      <div class="text-center max-w-xl">
        <div class="mx-auto flex items-center justify-center h-16 w-16 rounded-full bg-gray-100 dark:bg-gray-800 mb-4">
          <svg class="h-10 w-10 text-gray-400 dark:text-gray-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
          </svg>
        </div>
        <h4 class="text-lg font-semibold text-gray-900 dark:text-white mb-2">
          Belum Ada Transaksi
        </h4>
        <p class="text-sm text-gray-600 dark:text-gray-400">
          Belum ada transaksi yang tercatat pada periode ini. Struktur laporan tetap ditampilkan untuk referensi.
        </p>
      </div>
    </div>
  </x-filament::section>
  @endif
</div>