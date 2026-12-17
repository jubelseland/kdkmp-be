<div class="space-y-6">
  @if ($error)
    <p class="text-sm font-medium text-danger-600 dark:text-danger-400">{{ $error }}</p>
  @else
    @include('filament.resources.shu-periods.components.distribution-rules', ['rules' => $preview['rules']])

    <x-filament::section>
      <x-slot name="heading">
        Bagian per Anggota
      </x-slot>
      <x-slot name="description">
        Belum disimpan. Angka mengikuti data dan pengaturan saat ini.
      </x-slot>

      <div class="max-h-96 w-full overflow-auto">
        <table class="w-full min-w-full divide-y divide-gray-200 text-sm dark:divide-gray-800">
          <thead>
            <tr class="text-left text-gray-500 dark:text-gray-400">
              <th class="px-3 py-2">Anggota</th>
              <th class="px-3 py-2 text-right">Jasa Modal</th>
              <th class="px-3 py-2 text-right">Jasa Usaha</th>
              <th class="px-3 py-2 text-right">Total</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100 text-gray-900 dark:divide-gray-800 dark:text-gray-100">
            @forelse ($members as $member)
              @php($share = $preview['members'][$member->id])
              <tr>
                <td class="px-3 py-2">{{ $member->full_name }} <span class="text-gray-500">{{ $member->member_number }}</span></td>
                <td class="px-3 py-2 text-right">Rp {{ number_format($share['jasa_modal'], 0, ',', '.') }}</td>
                <td class="px-3 py-2 text-right">Rp {{ number_format($share['jasa_usaha'], 0, ',', '.') }}</td>
                <td class="px-3 py-2 text-right font-semibold">Rp {{ number_format($share['jasa_modal'] + $share['jasa_usaha'], 0, ',', '.') }}</td>
              </tr>
            @empty
              <tr>
                <td colspan="4" class="px-3 py-6 text-center text-gray-500">Belum ada anggota yang mendapat bagian.</td>
              </tr>
            @endforelse
          </tbody>
          <tfoot class="font-bold text-gray-900 dark:text-white">
            <tr>
              <td class="px-3 py-2">Total</td>
              <td class="px-3 py-2 text-right">Rp {{ number_format(array_sum(array_column($preview['members'], 'jasa_modal')), 0, ',', '.') }}</td>
              <td class="px-3 py-2 text-right">Rp {{ number_format(array_sum(array_column($preview['members'], 'jasa_usaha')), 0, ',', '.') }}</td>
              <td class="px-3 py-2 text-right">Rp {{ number_format(array_sum(array_column($preview['members'], 'jasa_modal')) + array_sum(array_column($preview['members'], 'jasa_usaha')), 0, ',', '.') }}</td>
            </tr>
          </tfoot>
        </table>
      </div>
    </x-filament::section>
  @endif
</div>
