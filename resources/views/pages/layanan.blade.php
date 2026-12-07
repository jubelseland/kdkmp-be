@extends('layouts.app')

@section('title', 'Layanan - KPRI KORPRI Banten')
@section('meta_description', 'Layanan KPRI KORPRI Banten: simpan pinjam, pengadaan barang & jasa, kepemilikan kendaraan, dan cleaning service untuk anggota ASN.')

@section('content')
<div class="bg-white">
    <x-landing.header.page-hero
        crumb="Layanan"
        title="Layanan koperasi untuk ASN Provinsi Banten"
        description="Simpan pinjam, pengadaan barang dan jasa, kepemilikan kendaraan, dan cleaning service. Semua diajukan lewat satu keanggotaan."
        image="assets/images/pengukuhan-barisan-pelantikan.webp">
        <x-slot:actions>
            <a href="{{ route('register') }}" class="inline-flex h-12 items-center justify-center rounded-md bg-[#c9a227] px-6 text-base font-semibold text-[#072845] transition hover:bg-[#e8d48b]">Daftar Anggota</a>
            <a href="https://wa.me/6281188092890" target="_blank" rel="noopener noreferrer" class="inline-flex h-12 items-center justify-center rounded-md border border-white/50 px-6 text-base font-semibold text-white transition hover:border-white hover:bg-white/10">Tanya via WhatsApp</a>
        </x-slot:actions>
    </x-landing.header.page-hero>

    <x-landing.features.service-grid />
    <x-landing.ornament.section-divider variant="3" from="#dde8f5" to="#ffffff" />
    <x-landing.download.cta bg="bg-white" />
</div>
@endsection
