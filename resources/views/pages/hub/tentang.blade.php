@extends('layouts.hub')
@section('title', 'Tentang Koperasi Hub – Platform Digital Koperasi Indonesia')
@section('meta_description', 'Kenali Koperasi Hub: platform yang menghubungkan koperasi desa, kelurahan, dan umum untuk keanggotaan, simpan pinjam, usaha, dan laporan yang terbuka.')
@push('meta')
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'AboutPage', 'name' => 'Tentang Koperasi Hub', 'url' => route('tentang'), 'inLanguage' => 'id-ID'], JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) !!}</script>
@endpush
@section('content')
<main>
  <x-hub.page-hero title="Tentang Koperasi Hub" lead="Satu platform untuk koperasi desa, kelurahan, dan umum: pengurus mengelola, anggota memantau, masyarakat melihat." />
  <x-hub.sambutan />
  <x-hub.bento />
  <section class="bg-white px-4 py-16 sm:py-20" aria-labelledby="misi-h">
    <div class="mx-auto max-w-6xl">
      <h2 id="misi-h" class="text-3xl font-extrabold text-[#1d54a0]">Yang kami upayakan</h2>
      <ul class="mt-8 grid gap-5 md:grid-cols-3">
        @foreach([['Data yang rapi', 'Keanggotaan, simpanan, pinjaman, dan buku besar tercatat di satu tempat.'], ['Keterbukaan', 'Setiap koperasi punya portal publik berisi usaha, jumlah anggota, dan pengurus.'], ['Akses mudah', 'Anggota cukup memakai aplikasi di ponsel, kapan saja.']] as [$t, $d])
          <li class="rounded-2xl bg-[#f3f8fe] p-6 ring-1 ring-sky-100"><h3 class="text-lg font-bold text-[#2872c8]">{{ $t }}</h3><p class="mt-2 text-base leading-7 text-slate-600">{{ $d }}</p></li>
        @endforeach
      </ul>
    </div>
  </section>
  <x-hub.cta bg="bg-[#f3f8fe]" />
</main>
@endsection
