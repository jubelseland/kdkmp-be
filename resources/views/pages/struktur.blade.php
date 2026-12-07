@extends('layouts.app')

@section('title', 'Struktur Organisasi - KPRI KORPRI Banten')
@section('meta_description', 'Struktur organisasi KPRI KORPRI Banten: Rapat Anggota, pengawas, pengurus, dan pengelola unit usaha.')

@section('content')
<div class="bg-white">
    <x-landing.header.page-hero
        crumb="Struktur Organisasi"
        parent="Tentang Kami"
        :parent-url="route('tentang')"
        title="Struktur organisasi KPRI KORPRI Banten"
        description="Rapat Anggota, pengawas, pengurus, dan pengelola unit usaha yang menjalankan koperasi."
        image="assets/images/pengukuhan-barisan-pengurus.webp" />

    <section class="bg-slate-100 pb-16 pt-10 sm:pb-24" aria-labelledby="bagan-title">
        <div class="mx-auto max-w-7xl px-6 lg:px-8">
            <div data-reveal class="mx-auto max-w-3xl text-center">
                <h2 id="bagan-title" class="text-3xl font-bold tracking-tight text-[#0b3a6e] sm:text-4xl">Bagan organisasi</h2>
                <p class="mt-4 text-lg leading-8 text-slate-700">
                    Garis menunjukkan jalur tanggung jawab: tiap jabatan melapor ke jabatan di atasnya.
                </p>
            </div>

            <div data-reveal class="org mt-12" x-data="orgFit">
                <div x-ref="frame" class="flex justify-center overflow-x-auto px-2 py-2 lg:overflow-visible lg:p-0">
                    <div :style="size" class="w-full lg:w-auto lg:shrink-0">
                        <div x-ref="chart" :style="scaleStyle" class="w-full origin-top-left lg:w-max">
                            <ul class="org-root">
                                <x-landing.organization.node :node="\App\Support\LandingOrganization::tree()" />
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <p data-reveal class="mx-auto mt-12 max-w-2xl text-center text-base leading-7 text-slate-600">
                Susunan pengurus mengikuti hasil Rapat Anggota terakhir. Nama pengurus akan ditampilkan di sini setelah data resmi dikonfirmasi.
            </p>
        </div>
    </section>
</div>
@endsection
