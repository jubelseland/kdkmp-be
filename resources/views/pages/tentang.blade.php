@extends('layouts.app')

@section('title', 'Tentang Kami - KPRI KORPRI Banten')
@section('meta_description', 'Profil, visi, misi, dan legalitas KPRI KORPRI Banten — koperasi pegawai ASN di lingkungan Pemprov Banten.')

@section('content')
<div class="bg-white">
    <x-landing.header.page-hero
        crumb="Tentang Kami"
        title="Mengenal KPRI KORPRI Banten"
        description="Profil, visi dan misi, serta legalitas koperasi pegawai di lingkungan Pemerintah Provinsi Banten."
        image="assets/images/pengukuhan-penandatanganan.webp" />

    <x-landing.content.image-titles />
    <x-landing.features.main-feature bg="bg-white" />
</div>
@endsection
