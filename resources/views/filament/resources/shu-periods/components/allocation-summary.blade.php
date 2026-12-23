@php
$totalShu = $record->shu_amount;
$totalPercentage = $allocations->sum('percentage');
$totalAmount = $allocations->sum('amount');
$allocatedPercent = min(100, ($totalAmount / max(1, $totalShu)) * 100);
@endphp

<div class="space-y-6">
  <x-filament::section>
    <x-slot name="heading">
      Ringkasan Periode
    </x-slot>
    <x-slot name="description">
      Total SHU dan status alokasi untuk tahun {{ $record->period_year }}
    </x-slot>

    <div class="grid grid-cols-3 gap-4">
      <div>
        <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Periode</p>
        <p class="mt-1 text-base font-semibold text-gray-900 dark:text-white">{{ $record->period_year }}</p>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
          {{ \Carbon\Carbon::parse($record->period_start_date)->translatedFormat('d F') }}
          -
          {{ \Carbon\Carbon::parse($record->period_end_date)->translatedFormat('d F Y') }}
        </p>
      </div>
      <div>
        <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Total SHU</p>
        <p class="mt-1 text-base font-semibold text-gray-900 dark:text-white">Rp {{ number_format($totalShu, 0, ',', '.') }}</p>
      </div>
      <div>
        <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Persentase Teralokasi</p>
        <p class="mt-1 text-base font-semibold text-gray-900 dark:text-white">{{ number_format($totalPercentage, 0) }}%</p>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ number_format($totalAmount, 0, ',', '.') }} dari Rp {{ number_format($totalShu, 0, ',', '.') }}</p>
      </div>
    </div>
  </x-filament::section>

  @if ($record->distribution_rules)
    @include('filament.resources.shu-periods.components.distribution-rules', ['rules' => $record->distribution_rules])
  @endif

  <x-filament::section>
    <x-slot name="heading">
      Rincian Alokasi
    </x-slot>
    <x-slot name="description">
      Breakdown nominal per kategori sesuai pengaturan alokasi SHU
    </x-slot>

    <div class="w-full overflow-x-auto rounded-xl border border-gray-200/70 dark:border-gray-800/60">
      <table class="w-full min-w-full divide-y divide-gray-200 dark:divide-gray-800">
        <thead class="bg-gray-50 dark:bg-gray-800/60">
          <tr>
            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-300">Nama Alokasi</th>
            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-300">Tipe</th>
            <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-300">Persentase</th>
            <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-300">Nominal</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100 bg-white dark:divide-gray-800 dark:bg-gray-900/70">
          @forelse($allocations as $allocation)
          <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/40">
            <td class="px-4 py-3 text-sm font-semibold text-gray-900 dark:text-gray-100">
              {{ $allocation->allocation_name }}
            </td>
            <td class="px-4 py-3 text-sm text-gray-600 dark:text-gray-300">
              {{ ucfirst($allocation->allocation_type) }}
            </td>
            <td class="px-4 py-3 text-sm text-right text-gray-600 dark:text-gray-300">
              {{ number_format($allocation->percentage, 0) }}%
            </td>
            <td class="px-4 py-3 text-sm text-right font-semibold text-gray-900 dark:text-gray-100">
              Rp {{ number_format($allocation->amount, 0, ',', '.') }}
            </td>
          </tr>
          @empty
          <tr>
            <td colspan="4" class="px-4 py-10 text-center text-sm text-gray-500 dark:text-gray-400">
              Belum ada data alokasi untuk periode ini.
            </td>
          </tr>
          @endforelse
        </tbody>
        <tfoot class="bg-gray-50 dark:bg-gray-800/70">
          <tr>
            <th colspan="3" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-300">
              Total Teralokasi
            </th>
            <th class="px-4 py-3 text-right text-sm font-bold text-gray-900 dark:text-gray-100">
              Rp {{ number_format($totalAmount, 0, ',', '.') }}
            </th>
          </tr>
        </tfoot>
      </table>
    </div>
  </x-filament::section>
</div>