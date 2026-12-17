<div class="space-y-4 text-sm">
  @if ($error)
    <p class="font-medium text-danger-600 dark:text-danger-400">{{ $error }}</p>
  @else
    @if ($processedAt)
      <p class="font-medium text-success-600 dark:text-success-400">
        Bulan ini sudah diproses pada {{ $processedAt->translatedFormat('d F Y H:i') }}.
      </p>
    @else
      <p class="text-gray-500 dark:text-gray-400">
        Belum diproses.
        {{ $taxEnabled ? 'Pajak 0% bila jasa seorang anggota sampai Rp 240.000 sebulan, 10% atas seluruhnya bila lebih.' : 'Potongan pajak jasa simpanan dimatikan untuk koperasi ini.' }}
        Sesudah diproses, hasilnya tidak bisa dibatalkan dari sini.
      </p>
    @endif

    <div class="max-h-96 w-full overflow-auto">
      <table class="w-full min-w-full divide-y divide-gray-200 dark:divide-gray-800">
        <thead>
          <tr class="text-left text-gray-500 dark:text-gray-400">
            <th class="px-3 py-2">Anggota</th>
            <th class="px-3 py-2">Simpanan</th>
            <th class="px-3 py-2 text-right">Jasa</th>
            <th class="px-3 py-2 text-right">Pajak</th>
            <th class="px-3 py-2 text-right">Diterima</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100 text-gray-900 dark:divide-gray-800 dark:text-gray-100">
          @forelse ($members as $memberId => $member)
            <tr>
              <td class="px-3 py-2">{{ $member['name'] }} <span class="text-gray-500">{{ $member['number'] }}</span></td>
              <td class="px-3 py-2">
                @foreach ($rows->get($memberId, []) as $row)
                  <div>{{ $row['saving_type'] }} {{ $row['rate'] }}%: Rp {{ number_format($row['basis_amount'], 0, ',', '.') }}</div>
                @endforeach
              </td>
              <td class="px-3 py-2 text-right">Rp {{ number_format($member['gross'], 0, ',', '.') }}</td>
              <td class="px-3 py-2 text-right">Rp {{ number_format($member['tax'], 0, ',', '.') }}</td>
              <td class="px-3 py-2 text-right font-semibold">Rp {{ number_format($member['net'], 0, ',', '.') }}</td>
            </tr>
          @empty
            <tr>
              <td colspan="5" class="px-3 py-6 text-center text-gray-500">
                Tidak ada jasa untuk bulan ini. Periksa tarif jenis simpanan.
              </td>
            </tr>
          @endforelse
        </tbody>
        <tfoot class="font-bold text-gray-900 dark:text-white">
          <tr>
            <td class="px-3 py-2" colspan="2">Total</td>
            <td class="px-3 py-2 text-right">Rp {{ number_format(array_sum(array_column($members, 'gross')), 0, ',', '.') }}</td>
            <td class="px-3 py-2 text-right">Rp {{ number_format(array_sum(array_column($members, 'tax')), 0, ',', '.') }}</td>
            <td class="px-3 py-2 text-right">Rp {{ number_format(array_sum(array_column($members, 'net')), 0, ',', '.') }}</td>
          </tr>
        </tfoot>
      </table>
    </div>
  @endif
</div>
