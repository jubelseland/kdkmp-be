@extends('layouts.app')

@section('title', 'Kontak - KPRI KORPRI Banten')
@section('meta_description', 'Hubungi sekretariat KPRI KORPRI Banten via WhatsApp dan kanal resmi untuk layanan anggota ASN.')

@section('content')
<div class="bg-white">
    <x-landing.header.page-hero
        crumb="Kontak"
        title="Hubungi sekretariat KPRI KORPRI Banten"
        description="Untuk pertanyaan keanggotaan, pengajuan layanan, atau verifikasi berkas, hubungi kanal resmi berikut."
        image="assets/images/img-gallery-2.jpeg" />

    <section class="mx-auto max-w-5xl px-6 py-16 sm:py-20 lg:px-8">
        <dl class="grid gap-6 md:grid-cols-3">
            <div data-reveal class="rounded-3xl border border-slate-200 bg-slate-50 p-8">
                <dt class="text-lg font-semibold text-[#0b3a6e]">WhatsApp</dt>
                <dd class="mt-3 text-base leading-7 text-slate-600">
                    <a href="https://wa.me/6281188092890" target="_blank" rel="noopener noreferrer" class="text-xl font-semibold text-[#1a5fad] hover:underline">0811-8809-2890</a>
                    <p class="mt-2">Cara tercepat untuk bertanya ke pengurus.</p>
                </dd>
            </div>
            <div data-reveal data-reveal-delay="120" class="rounded-3xl border border-slate-200 bg-slate-50 p-8">
                <dt class="text-lg font-semibold text-[#0b3a6e]">Alamat</dt>
                <dd class="mt-3 text-base leading-7 text-slate-600">
                    Alamat sekretariat lengkap akan ditampilkan setelah dikonfirmasi pengurus.
                </dd>
            </div>
            <div data-reveal data-reveal-delay="240" class="rounded-3xl border border-slate-200 bg-slate-50 p-8">
                <dt class="text-lg font-semibold text-[#0b3a6e]">Pendaftaran anggota</dt>
                <dd class="mt-3 text-base leading-7 text-slate-600">
                    <p>Mulai dari situs ini, lalu lengkapi berkas.</p>
                    <a href="{{ route('register') }}"
                        class="mt-5 inline-flex h-12 items-center justify-center rounded-md bg-[#c9a227] px-6 text-base font-semibold text-[#072845] transition hover:bg-[#e8d48b]">
                        Daftar Anggota
                    </a>
                </dd>
            </div>
        </dl>
    </section>
</div>
@endsection
