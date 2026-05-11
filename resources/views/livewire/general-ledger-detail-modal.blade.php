@if(isset($error))
<div class="p-4 text-red-600">
  {{ $error }}
</div>
@else
@php
$beginningBalance = $ledgerData['beginning_balance'];
$beginningBalanceAmount = $account->normal_balance === 'debit'
? $beginningBalance['debit'] - $beginningBalance['credit']
: $beginningBalance['credit'] - $beginningBalance['debit'];
$beginningBalanceSide = $account->normal_balance === 'debit'
? ($beginningBalanceAmount >= 0 ? 'Debit' : 'Kredit')
: ($beginningBalanceAmount >= 0 ? 'Kredit' : 'Debit');
$beginningBalanceBadgeColor = $beginningBalanceAmount == 0 ? 'gray' : ($beginningBalanceAmount < 0 ? 'danger' : 'success');
$endingBalance = (float) ($ledgerData['ending_balance'] ?? 0);
$endingBalanceSide = $account->normal_balance === 'debit'
? ($endingBalance >= 0 ? 'Debit' : 'Kredit')
: ($endingBalance >= 0 ? 'Kredit' : 'Debit');
$endingBalanceBadgeColor = $endingBalance == 0 ? 'gray' : ($endingBalance < 0 ? 'danger' : 'success');

$startDate = $this->startDate ?? Carbon::now()->startOfMonth()->format('Y-m-d');
$endDate = $this->endDate ?? Carbon::now()->format('Y-m-d');
@endphp

<div class="space-y-6">
  {{-- Informasi Akun --}}
  <x-filament::section>
    <x-slot name="heading">
      Informasi Akun
    </x-slot>

    <x-slot name="description">
      Detail transaksi untuk akun ini dalam periode yang dipilih
    </x-slot>

    <div class="grid grid-cols-3 gap-4">
      <div>
        <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Kode Akun</p>
        <p class="mt-1 text-base font-semibold text-gray-900 dark:text-white">{{ $ledgerData['account_code'] }}</p>
      </div>
      <div>
        <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Nama Akun</p>
        <p class="mt-1 text-base font-semibold text-gray-900 dark:text-white">{{ $ledgerData['account_name'] }}</p>
      </div>
      <div>
        <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Periode</p>
        <p class="mt-1 text-base font-semibold text-gray-900 dark:text-white">
          {{ \Carbon\Carbon::parse($startDate)->format('d/m/Y') }} -
          {{ \Carbon\Carbon::parse($endDate)->format('d/m/Y') }}
        </p>
      </div>
    </div>
  </x-filament::section>

  {{-- Saldo Awal --}}
  <x-filament::section>
    <x-slot name="heading">
      Saldo Awal
    </x-slot>

    <div class="flex items-center gap-2">
      <x-filament::badge :color="$beginningBalanceBadgeColor" size="lg">
        {{ $beginningBalanceSide }} Rp {{ number_format(abs($beginningBalanceAmount), 0, ',', '.') }}
      </x-filament::badge>
    </div>
  </x-filament::section>

  {{-- Tabel Transaksi --}}
  <x-filament::section>
    <x-slot name="heading">
      Detail Transaksi
    </x-slot>

    <div class="overflow-x-auto">
      <table class="w-full divide-y divide-gray-200 dark:divide-gray-700">
        <thead class="bg-gray-50 dark:bg-gray-800">
          <tr>
            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
              Tanggal
            </th>
            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
              No. Jurnal
            </th>
            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
              Keterangan
            </th>
            <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
              Debit
            </th>
            <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
              Kredit
            </th>
            <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
              Saldo
            </th>
          </tr>
        </thead>
        <tbody class="bg-white dark:bg-gray-900 divide-y divide-gray-200 dark:divide-gray-700">
          {{-- Saldo Awal Row --}}
          <tr class="bg-yellow-50 dark:bg-yellow-900/20">
            <td class="px-4 py-3 text-sm whitespace-nowrap">
              {{ \Carbon\Carbon::parse($startDate)->subDay()->format('d/m/Y') }}
            </td>
            <td class="px-4 py-3 text-sm font-semibold whitespace-nowrap">
              SALDO AWAL
            </td>
            <td class="px-4 py-3 text-sm whitespace-nowrap">
              Saldo Awal
            </td>
            <td class="px-4 py-3 text-sm text-right whitespace-nowrap">
              @if($account->normal_balance === 'debit' && $beginningBalanceAmount > 0)
              Rp {{ number_format(abs($beginningBalanceAmount), 0, ',', '.') }}
              @elseif($account->normal_balance === 'credit' && $beginningBalanceAmount < 0)
              Rp {{ number_format(abs($beginningBalanceAmount), 0, ',', '.') }}
              @else
              -
              @endif
            </td>
            <td class="px-4 py-3 text-sm text-right whitespace-nowrap">
              @if($account->normal_balance === 'credit' && $beginningBalanceAmount > 0)
              Rp {{ number_format(abs($beginningBalanceAmount), 0, ',', '.') }}
              @elseif($account->normal_balance === 'debit' && $beginningBalanceAmount < 0)
              Rp {{ number_format(abs($beginningBalanceAmount), 0, ',', '.') }}
              @else
              -
              @endif
            </td>
            <td class="px-4 py-3 text-sm text-right font-semibold whitespace-nowrap">
              Rp {{ number_format(abs($beginningBalanceAmount), 0, ',', '.') }}
            </td>
          </tr>

          {{-- Transaksi --}}
          @forelse($ledgerData['transactions'] as $transaction)
          <tr class="hover:bg-gray-50 dark:hover:bg-gray-800">
            <td class="px-4 py-3 text-sm whitespace-nowrap">
              {{ \Carbon\Carbon::parse($transaction['date'])->format('d/m/Y') }}
            </td>
            <td class="px-4 py-3 text-sm whitespace-nowrap">
              {{ $transaction['journal_number'] }}
            </td>
            <td class="px-4 py-3 text-sm">
              {{ $transaction['description'] }}
            </td>
            <td class="px-4 py-3 text-sm text-right whitespace-nowrap">
              @if($transaction['debit'] > 0)
              Rp {{ number_format($transaction['debit'], 0, ',', '.') }}
              @else
              -
              @endif
            </td>
            <td class="px-4 py-3 text-sm text-right whitespace-nowrap">
              @if($transaction['credit'] > 0)
              Rp {{ number_format($transaction['credit'], 0, ',', '.') }}
              @else
              -
              @endif
            </td>
            <td class="px-4 py-3 text-sm text-right font-semibold whitespace-nowrap">
              Rp {{ number_format($transaction['balance'], 0, ',', '.') }}
            </td>
          </tr>
          @empty
          <tr>
            <td colspan="6" class="px-4 py-8 text-center text-sm text-gray-500 dark:text-gray-400">
              Tidak ada transaksi dalam periode ini
            </td>
          </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </x-filament::section>

  {{-- Saldo Akhir --}}
  <x-filament::section>
    <x-slot name="heading">
      Saldo Akhir
    </x-slot>

    <div class="flex items-center gap-2">
      <x-filament::badge :color="$endingBalanceBadgeColor" size="lg">
        {{ $endingBalanceSide }} Rp {{ number_format(abs($endingBalance), 0, ',', '.') }}
      </x-filament::badge>
    </div>
  </x-filament::section>
</div>
@endif