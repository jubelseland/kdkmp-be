{{-- Pilihan bagian di menu Produk. Tautan biasa: tiap bagian punya kolom, saringan, dan pencariannya sendiri. --}}
<x-filament::tabs label="Jenis barang">
    @foreach ($tabs as $kind => $label)
        <x-filament::tabs.item
            tag="a"
            :active="$active === $kind"
            :href="\App\Filament\Resources\Products\ProductResource::getUrl('index', ['jenis' => $kind])"
        >
            {{ $label }}
        </x-filament::tabs.item>
    @endforeach
</x-filament::tabs>
