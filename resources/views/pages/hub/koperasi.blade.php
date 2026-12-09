@extends('layouts.hub')
@section('title', 'Daftar Koperasi di Koperasi Hub')
@section('meta_description', 'Jelajahi koperasi desa, kelurahan, dan umum yang bergabung di Koperasi Hub. Lihat unit usaha, jumlah anggota, dan pengurus tiap koperasi.')
@push('meta')
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'CollectionPage', 'name' => 'Daftar Koperasi di Koperasi Hub', 'url' => route('koperasi.index'), 'inLanguage' => 'id-ID', 'mainEntity' => ['@type' => 'ItemList', 'itemListElement' => collect($tenants)->values()->map(fn ($t, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $t['name'], 'url' => route('portal', $t['slug'])])->all()]], JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) !!}</script>
@endpush
@section('content')
<main>
  <x-hub.page-hero title="Daftar Koperasi" lead="Pilih koperasi untuk melihat portalnya: unit usaha, data keanggotaan, dan pengurus." />
  <section class="px-4 pb-20" x-data="{ q: '', type: 'all' }" aria-label="Daftar koperasi">
    <div class="mx-auto max-w-6xl">
      <div class="flex flex-col gap-3 sm:flex-row">
        <label class="sr-only" for="cari">Cari koperasi</label>
        <input id="cari" type="search" x-model="q" placeholder="Cari nama atau lokasi koperasi" class="h-12 w-full rounded-full sm:flex-1 border-0 bg-white px-5 text-base ring-1 ring-sky-200 focus:ring-2 focus:ring-[#2872c8]">
        <div class="flex flex-wrap gap-2" role="group" aria-label="Filter tipe">
          @foreach(['all' => 'Semua', 'Koperasi Desa/Kelurahan Merah Putih' => 'Desa/Kelurahan', 'Koperasi Umum' => 'Umum'] as $k => $l)
            <button type="button" @click="type = @js($k)" :class="type === @js($k) ? 'bg-[#2872c8] text-white' : 'bg-white text-[#2872c8] ring-1 ring-sky-200'" class="inline-flex h-11 items-center rounded-full px-5 text-sm font-semibold">{{ $l }}</button>
          @endforeach
        </div>
      </div>
      <div class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
        @foreach($tenants as $t)
          <div x-show="(type === 'all' || type === @js($t['type'])) && @js(mb_strtolower($t['name'].' '.$t['location'])).includes(q.toLowerCase())"><x-hub.tenant-card :t="$t" /></div>
        @endforeach
      </div>
      @if(! count($tenants))<p class="mt-8 rounded-2xl bg-white p-8 text-center text-slate-600 ring-1 ring-sky-100">Belum ada koperasi yang ditampilkan.</p>@endif
    </div>
  </section>
  <x-hub.cta bg="bg-[#f3f8fe]" />
</main>
@endsection
