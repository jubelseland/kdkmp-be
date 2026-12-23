@php
  $rupiah = fn ($value) => 'Rp '.number_format((float) $value, 0, ',', '.');
  $shu = $materials->firstWhere('material_type', \App\Models\RatMeetingMaterial::SHU_CALCULATION)?->payload;
@endphp

<div class="space-y-4 text-sm">
  <p class="text-gray-500 dark:text-gray-400">
    Dibekukan {{ $meeting->announced_at?->translatedFormat('d F Y H:i') }}
    @if ($meeting->announcedByUser) oleh {{ $meeting->announcedByUser->name }} @endif
  </p>

  <ul class="divide-y divide-gray-100 dark:divide-gray-800">
    @foreach ($materials as $material)
      <li class="flex items-center justify-between py-2">
        <span class="font-medium text-gray-900 dark:text-gray-100">{{ $material->title }}</span>
        <span class="text-gray-500 dark:text-gray-400">{{ $material->captured_at->translatedFormat('d/m/Y H:i') }}</span>
      </li>
    @endforeach
  </ul>

  @if ($shu)
    <div class="overflow-x-auto">
      <table class="w-full divide-y divide-gray-200 dark:divide-gray-800">
        <tbody class="divide-y divide-gray-100 text-gray-900 dark:divide-gray-800 dark:text-gray-100">
          <tr><td class="py-1.5">SHU sebelum pajak</td><td class="py-1.5 text-right">{{ $rupiah($shu['shu_before_tax']) }}</td></tr>
          <tr><td class="py-1.5">Pajak</td><td class="py-1.5 text-right">{{ $rupiah($shu['tax_amount']) }}</td></tr>
          @if (($shu['prior_loss_offset'] ?? 0) > 0)
            <tr><td class="py-1.5">Dikurangi rugi tahun sebelumnya</td><td class="py-1.5 text-right">{{ $rupiah($shu['prior_loss_offset']) }}</td></tr>
          @endif
          <tr class="font-semibold"><td class="py-1.5">SHU yang dibagikan</td><td class="py-1.5 text-right">{{ $rupiah($shu['shu_amount']) }}</td></tr>
          @foreach ($shu['allocations'] as $allocation)
            <tr class="text-gray-600 dark:text-gray-300">
              <td class="py-1.5 pl-4">{{ $allocation['name'] }} ({{ rtrim(rtrim(number_format($allocation['percentage'], 2, ',', '.'), '0'), ',') }}%)</td>
              <td class="py-1.5 text-right">{{ $rupiah($allocation['amount']) }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  @endif
</div>
