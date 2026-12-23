<x-filament::section>
  <x-slot name="heading">
    Aturan Pembagian
  </x-slot>

  <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
    <div>
      <dt class="text-gray-500 dark:text-gray-400">Dasar saldo Jasa Modal</dt>
      <dd class="font-semibold text-gray-900 dark:text-white">{{ \App\Enums\ShuCapitalBalanceMethod::from($rules['capital_balance_method'])->getLabel() }}</dd>
    </div>
    <div>
      <dt class="text-gray-500 dark:text-gray-400">Porsi Jasa Modal / Jasa Usaha</dt>
      <dd class="font-semibold text-gray-900 dark:text-white">{{ (float) $rules['jasa_modal_percentage'] }}% / {{ (float) $rules['jasa_usaha_percentage'] }}%</dd>
    </div>
    <div>
      <dt class="text-gray-500 dark:text-gray-400">Simpanan yang dihitung</dt>
      <dd class="font-semibold text-gray-900 dark:text-white">{{ implode(', ', $rules['counted_saving_types']) ?: '-' }}</dd>
    </div>
    <div>
      <dt class="text-gray-500 dark:text-gray-400">Simpanan yang tidak dihitung</dt>
      <dd class="font-semibold text-gray-900 dark:text-white">{{ implode(', ', $rules['excluded_saving_types']) ?: '-' }}</dd>
    </div>
  </dl>
</x-filament::section>
