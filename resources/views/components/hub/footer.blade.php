@props(['portal' => null])
<footer class="relative isolate overflow-hidden bg-gradient-to-b from-[#e3effc] to-[#cfe4fa]" aria-labelledby="footer-heading" id="kontak">
    <h2 id="footer-heading" class="sr-only">Footer</h2>

    {{-- Lambang Hub sebagai latar satu tone, terpotong di sudut kanan bawah --}}
    <img aria-hidden="true" src="{{ asset('assets/logos/hub-mark.webp') }}" alt="" width="512" height="512" loading="lazy"
        class="pointer-events-none absolute -bottom-24 -right-24 -z-10 h-[26rem] w-[26rem] opacity-[0.12] sm:-right-12 lg:-bottom-28 lg:right-[4%] lg:h-[32rem] lg:w-[32rem]">

    <div class="mx-auto max-w-7xl px-6 pb-16 pt-14 lg:px-8 lg:pt-16">
        <div class="xl:grid xl:grid-cols-3 xl:gap-8">
            <div class="flex flex-col items-start gap-4">
                <div class="flex items-center gap-3">
                    <img src="{{ asset('assets/logos/hub-app-icon.png') }}" alt="Lambang Koperasi Hub" loading="lazy" width="512" height="512" class="h-14 w-14">
                    <span class="text-lg font-bold leading-tight text-[#1d54a0]">Koperasi Hub</span>
                </div>
                <p class="max-w-md text-sm leading-6 text-slate-600">
                    @if($portal) {{ $portal->name }}{{ $portal->address ? ', '.$portal->address : '' }}. Portal ini berjalan di Koperasi Hub.
                    @else Satu pintu digital untuk koperasi desa, kelurahan, dan umum. Sekretariat: Jl. Raya Petir, Cilaku, Curug, Kota Serang, Banten 42171. @endif
                </p>
                <p class="text-sm text-slate-600">
                    WhatsApp:
                    <a href="https://wa.me/6281188092890" class="font-semibold text-[#2872c8] hover:text-[#2872c8]">0811-8809-2890</a>
                </p>
            </div>

            <div class="mt-12 grid grid-cols-2 gap-8 xl:col-span-2 xl:mt-0">
                <div>
                    <h3 class="text-sm font-semibold leading-6 text-[#1d54a0]">Navigasi</h3>
                    <ul role="list" class="mt-6 space-y-4">
                        <li><a href="{{ route('home') }}" class="text-sm text-slate-600 hover:text-[#2872c8]">Beranda</a></li>
                        <li><a href="{{ route('tentang') }}" class="text-sm text-slate-600 hover:text-[#2872c8]">Tentang Koperasi Hub</a></li>
                        <li><a href="{{ route('koperasi.index') }}" class="text-sm text-slate-600 hover:text-[#2872c8]">Daftar Koperasi</a></li>
                        <li><a href="{{ route('home').'#statistik' }}" class="text-sm text-slate-600 hover:text-[#2872c8]">Statistik</a></li>
                        <li><a href="{{ route('news.index') }}" class="text-sm text-slate-600 hover:text-[#2872c8]">Artikel &amp; Berita</a></li>
                    </ul>
                </div>
                <div>
                    <h3 class="text-sm font-semibold leading-6 text-[#1d54a0]">Anggota</h3>
                    <ul role="list" class="mt-6 space-y-4">
                        <li><a href="{{ config('app.mobile_apps.member') }}" target="_blank" rel="noopener" class="text-sm text-slate-600 hover:text-[#2872c8]">Download Aplikasi</a></li>
                        <li><a href="{{ route('login') }}" class="text-sm text-slate-600 hover:text-[#2872c8]">Masuk</a></li>
                        <li><a href="{{ route('privacy.policy') }}" class="text-sm text-slate-600 hover:text-[#2872c8]">Privasi</a></li>
                        <li><a href="{{ route('terms.of.service') }}" class="text-sm text-slate-600 hover:text-[#2872c8]">Syarat &amp; Ketentuan</a></li>
                    </ul>
                    <div class="mt-8">
                        <x-landing.download.play-store-badge :href="config('app.mobile_apps.member')" size="default" label="Unduh aplikasi anggota di Google Play" />
                    </div>
                </div>
            </div>
        </div>

        <div class="mt-10 border-t border-sky-300/50 pt-8">
            <p class="text-xs leading-5 text-slate-500">&copy; {{ date('Y') }} Koperasi Hub. Hak cipta dilindungi.</p>
        </div>
    </div>
</footer>
