@php
// Path relatif: mask CSS lintas origin diblokir, jadi jangan bergantung pada APP_URL.
$watermark = parse_url(asset('assets/logos/logo-korpri.svg'), PHP_URL_PATH);
@endphp
<x-landing.ornament.batik-band variant="1" :fade="false" class="relative z-10 -mb-5 h-14 sm:-mb-7 sm:h-20" />
<footer class="relative isolate overflow-hidden bg-[#072845]" aria-labelledby="footer-heading" id="kontak">
    <h2 id="footer-heading" class="sr-only">Footer</h2>

    {{-- Lambang KORPRI sebagai latar satu tone, terpotong di sudut kanan bawah --}}
    <div aria-hidden="true"
        class="pointer-events-none absolute -bottom-24 -right-24 -z-10 h-[26rem] w-[26rem] bg-white/[0.08] sm:-right-12 lg:-bottom-28 lg:right-[4%] lg:h-[32rem] lg:w-[32rem]"
        style="-webkit-mask: url('{{ $watermark }}') center / contain no-repeat; mask: url('{{ $watermark }}') center / contain no-repeat;"></div>

    <div class="mx-auto max-w-7xl px-6 pb-24 pt-12 lg:px-8 lg:pt-16">
        <div class="xl:grid xl:grid-cols-3 xl:gap-8">
            <div data-reveal class="flex flex-col items-start gap-4">
                <div class="flex items-center gap-3">
                    <img src="{{ asset('assets/logos/lambang-banten.png') }}"
                        alt="Lambang Provinsi Banten"
                        loading="lazy"
                        width="126" height="132"
                        class="h-14 w-auto">
                    <img src="{{ asset('assets/logos/logo-korpri.png') }}"
                        alt="Logo KORPRI"
                        loading="lazy"
                        width="130" height="132"
                        class="h-14 w-auto">
                    <span class="ml-1 text-lg font-bold leading-tight text-white">KPRI KORPRI<br>Banten</span>
                </div>
                <p class="max-w-md text-sm leading-6 text-slate-300">
                    Koperasi pegawai di lingkungan Pemerintah Provinsi Banten. Sekretariat: Jl. Raya Petir, Cilaku, Curug, Kota Serang, Banten 42171.
                </p>
                <p class="text-sm text-slate-300">
                    WhatsApp:
                    <a href="https://wa.me/6281188092890" class="font-semibold text-[#e8d48b] hover:text-white">0811-8809-2890</a>
                </p>
            </div>

            <div data-reveal data-reveal-delay="120" class="mt-12 grid grid-cols-2 gap-8 xl:col-span-2 xl:mt-0">
                <div>
                    <h3 class="text-sm font-semibold leading-6 text-white">Navigasi</h3>
                    <ul role="list" class="mt-6 space-y-4">
                        <li><a href="{{ route('home') }}" class="text-sm text-slate-300 hover:text-white">Beranda</a></li>
                        <li><a href="{{ route('layanan') }}" class="text-sm text-slate-300 hover:text-white">Layanan</a></li>
                        <li><a href="{{ route('tentang') }}" class="text-sm text-slate-300 hover:text-white">Tentang Kami</a></li>
                        <li><a href="{{ route('tentang.struktur') }}" class="text-sm text-slate-300 hover:text-white">Struktur Organisasi</a></li>
                        <li><a href="{{ route('tentang.mars') }}" class="text-sm text-slate-300 hover:text-white">Mars KORPRI</a></li>
                        <li><a href="{{ route('kontak') }}" class="text-sm text-slate-300 hover:text-white">Kontak</a></li>
                        <li><a href="{{ route('news.index') }}" class="text-sm text-slate-300 hover:text-white">Artikel & Berita</a></li>
                    </ul>
                </div>
                <div>
                    <h3 class="text-sm font-semibold leading-6 text-white">Anggota</h3>
                    <ul role="list" class="mt-6 space-y-4">
                        <li><a href="{{ route('register') }}" class="text-sm text-slate-300 hover:text-white">Daftar Anggota</a></li>
                        <li><a href="{{ route('login') }}" class="text-sm text-slate-300 hover:text-white">Masuk</a></li>
                        <li><a href="{{ route('home') }}#alur" class="text-sm text-slate-300 hover:text-white">Alur Pendaftaran</a></li>
                        <li><a href="{{ route('privacy.policy') }}" class="text-sm text-slate-300 hover:text-white">Privasi</a></li>
                        <li><a href="{{ route('terms.of.service') }}" class="text-sm text-slate-300 hover:text-white">Syarat & Ketentuan</a></li>
                    </ul>
                    <div class="mt-8">
                        <x-landing.download.play-store-badge
                            :href="config('app.mobile_apps.member')"
                            size="default"
                            label="Unduh aplikasi anggota di Google Play"
                        />
                    </div>
                </div>
            </div>
        </div>

        <div class="mt-10 border-t border-white/10 pt-8">
            <p class="text-xs leading-5 text-slate-400">
                &copy; {{ date('Y') }} KPRI KORPRI Banten. Hak cipta dilindungi.
            </p>
        </div>
    </div>
</footer>
