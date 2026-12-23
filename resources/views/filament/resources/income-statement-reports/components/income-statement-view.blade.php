@php
// Data sudah di-pass dari page
$hasData = $incomeStatement['total_revenue'] > 0 ||
$incomeStatement['total_expenses'] > 0 ||
count($incomeStatement['revenues']) > 0 ||
count($incomeStatement['expenses']) > 0;
@endphp

@if(!$hasData)
@php $activityYears = $this->getYearsWithActivity(); @endphp
<x-filament::section>
  <div style="text-align:center;padding:32px 16px;">
    <h3 style="font-size:1.125rem;font-weight:600;margin-bottom:6px;">Belum ada transaksi pada periode ini</h3>
    <p style="opacity:.7;margin-bottom:16px;">
      Periode {{ \Carbon\Carbon::parse($incomeStatement['period_start'])->format('d/m/Y') }} sampai {{ \Carbon\Carbon::parse($incomeStatement['period_end'])->format('d/m/Y') }}
      belum memiliki jurnal pendapatan atau beban yang diposting.
    </p>

    @if(count($activityYears) > 0)
    <p style="margin-bottom:10px;">Jurnal pendapatan atau beban yang sudah diposting ada di tahun:</p>
    <div style="display:flex;flex-wrap:wrap;gap:8px;justify-content:center;">
      @foreach($activityYears as $year)
      <x-filament::button size="sm" wire:click="setYear({{ $year }})">Lihat tahun {{ $year }}</x-filament::button>
      @endforeach
    </div>
    @else
    <p style="opacity:.7;">Belum ada jurnal pendapatan atau beban yang diposting. Jurnal berstatus draf tidak ikut dihitung.</p>
    @endif
  </div>
</x-filament::section>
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

  <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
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

  @php $memberSummary = $incomeStatement['member_summary'] ?? null; @endphp
  @if($memberSummary && (($memberSummary['member'] ?? 0) + ($memberSummary['non_member'] ?? 0)) > 0)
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
            <td class="px-8 py-2 text-sm text-gray-900 dark:text-gray-100"><x-filament::link tag="button" type="button" wire:click="mountAction('ledger', { code: '{{ $revenue['code'] }}' })">{{ $revenue['code'] }}</x-filament::link></td>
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
            <td class="px-8 py-2 text-sm text-gray-900 dark:text-gray-100"><x-filament::link tag="button" type="button" wire:click="mountAction('ledger', { code: '{{ $cogs['code'] }}' })">{{ $cogs['code'] }}</x-filament::link></td>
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
            <td class="px-6 py-2 text-sm text-gray-900 dark:text-gray-100"><x-filament::link tag="button" type="button" wire:click="mountAction('ledger', { code: '{{ $expense['code'] }}' })">{{ $expense['code'] }}</x-filament::link></td>
            <td class="px-4 py-2 text-sm text-gray-700 dark:text-gray-300">{{ $expense['name'] }}</td>
            <td class="px-4 py-2 text-sm text-right text-danger-600 dark:text-danger-400 font-medium">
              Rp {{ number_format($expense['amount'], 0, ',', '.') }}
            </td>
          </tr>
          @endif
          @endforeach

          <!-- Total Beban (exclude 5401) -->
          <tr class="bg-danger-100 dark:bg-danger-900/30">
            <td colspan="2" class="px-4 py-2 font-bold text-danger-700 dark:text-danger-400">Total Beban
              @if(($bebanLainLain ?? 0) > 0 || collect($incomeStatement['expenses'] ?? [])->contains(fn ($e) => ($e['code'] ?? null) === '5401'))
              <span class="block text-xs font-normal text-gray-500 dark:text-gray-400">Belum termasuk akun 5401, lihat bagian Pendapatan/Beban Lain-lain di bawah.</span>
              @endif
            </td>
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
            <td class="px-6 py-2 text-sm text-gray-900 dark:text-gray-100"><x-filament::link tag="button" type="button" wire:click="mountAction('ledger', { code: '{{ $otherIncome['code'] }}' })">{{ $otherIncome['code'] }}</x-filament::link></td>
            <td class="px-4 py-2 text-sm text-gray-700 dark:text-gray-300">{{ $otherIncome['name'] }}</td>
            <td class="px-4 py-2 text-sm text-right text-success-600 dark:text-success-400 font-medium">
              Rp {{ number_format($otherIncome['amount'], 0, ',', '.') }}
            </td>
          </tr>
          @endforeach
          @endif

          @if($bebanLainLain > 0)
          <tr>
            <td class="px-6 py-2 text-sm text-gray-900 dark:text-gray-100"><x-filament::link tag="button" type="button" wire:click="mountAction('ledger', { code: '5401' })">5401</x-filament::link></td>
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