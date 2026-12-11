@props(['portal' => null])
<footer class="relative isolate overflow-hidden bg-gradient-to-b from-[#e3effc] to-[#cfe4fa]" aria-labelledby="footer-heading" id="kontak">
    <h2 id="footer-heading" class="sr-only">Footer</h2>

    <div class="mx-auto max-w-7xl px-6 pt-14 lg:px-8 lg:pt-16">
        <div class="grid gap-12 lg:grid-cols-[1.1fr_1.3fr_1.1fr] lg:gap-10">
            {{-- Merek --}}
            <div class="flex flex-col items-start gap-4">
                <img src="{{ asset('assets/logos/hub-lockup.webp') }}" alt="Koperasi Hub" loading="lazy" width="720" height="421" class="h-20 w-auto">
                <p class="max-w-sm text-base leading-7 text-slate-700">
                    @if($portal) {{ $portal->name }}{{ $portal->address ? ', '.$portal->address : '' }}. Portal ini berjalan di Koperasi Hub.
                    @else Satu pintu digital untuk koperasi desa, kelurahan, dan umum. @endif
                </p>
                <a href="https://wa.me/6281188092890" class="text-base font-semibold text-[#2872c8] hover:text-[#1f62b4]">WhatsApp 0811-8809-2890</a>
                <x-landing.download.play-store-badge :href="config('app.mobile_apps.member')" size="default" label="Unduh aplikasi anggota di Google Play" />
            </div>

            {{-- Menu navigasi --}}
            <div>
                <h3 class="border-b border-sky-300/60 pb-4 text-sm font-extrabold uppercase tracking-[0.14em] text-[#1d54a0]">Menu navigasi</h3>
                <div class="mt-6 grid grid-cols-2 gap-8">
                    <div>
                        <p class="text-lg font-bold text-[#1d54a0]">Halaman</p>
                        <ul role="list" class="mt-4 space-y-3">
                            <li><a href="{{ route('home') }}" class="text-base text-slate-700 hover:text-[#2872c8]">Beranda</a></li>
                            <li><a href="{{ route('tentang') }}" class="text-base text-slate-700 hover:text-[#2872c8]">Tentang</a></li>
                            <li><a href="{{ route('koperasi.index') }}" class="text-base text-slate-700 hover:text-[#2872c8]">Koperasi</a></li>
                            <li><a href="{{ route('home').'#statistik' }}" class="text-base text-slate-700 hover:text-[#2872c8]">Statistik</a></li>
                            <li><a href="{{ route('news.index') }}" class="text-base text-slate-700 hover:text-[#2872c8]">Berita</a></li>
                        </ul>
                    </div>
                    <div>
                        <p class="text-lg font-bold text-[#1d54a0]">Anggota</p>
                        <ul role="list" class="mt-4 space-y-3">
                            <li><a href="{{ config('app.mobile_apps.member') }}" target="_blank" rel="noopener" class="text-base text-slate-700 hover:text-[#2872c8]">Download Aplikasi</a></li>
                            <li><a href="{{ route('login') }}" class="text-base text-slate-700 hover:text-[#2872c8]">Masuk</a></li>
                            <li><a href="{{ route('privacy.policy') }}" class="text-base text-slate-700 hover:text-[#2872c8]">Privasi</a></li>
                            <li><a href="{{ route('terms.of.service') }}" class="text-base text-slate-700 hover:text-[#2872c8]">Syarat &amp; Ketentuan</a></li>
                        </ul>
                    </div>
                </div>
            </div>

            {{-- Pengembang dan pendukung --}}
            <div class="lg:text-right">
                <div class="flex items-center gap-3 lg:flex-row-reverse">
                    <img src="{{ asset('assets/logos/jubelse.png') }}" alt="" loading="lazy" width="109" height="109" class="size-11 rounded-full">
                    <p class="text-base font-extrabold uppercase tracking-wide text-[#1d54a0]">PT Jubelse Land Indonesia</p>
                </div>
                <address class="mt-4 space-y-1 text-base not-italic leading-7 text-slate-700">
                    <p>Apartemen Paragon Village, Blok CLG-00G</p>
                    <p>Jl. Raya Binong Kavling 9 RT007 RW002</p>
                    <p>Binong Curug, Tangerang 15810</p>
                </address>
                <div class="mt-6 flex items-center gap-3 lg:justify-end">
                    <span class="text-sm font-medium text-slate-600">Didukung oleh</span>
                    @if(file_exists(public_path('assets/logos/dekopin.png')))
                        <img src="{{ asset('assets/logos/dekopin.png') }}" alt="Dekopin" loading="lazy" class="h-10 w-auto">
                    @else
                        <span class="text-base font-extrabold tracking-wide text-[#1d54a0]">DEKOPIN</span>
                    @endif
                </div>
            </div>
        </div>

        <div class="mt-12 flex flex-col gap-2 border-t border-sky-300/60 pt-6 text-sm text-slate-700 sm:flex-row sm:items-center sm:justify-between">
            <p>&copy; {{ date('Y') }} Koperasi Hub. Hak cipta dilindungi.</p>
            <a href="mailto:official@jubelse.com" class="font-semibold text-[#1d54a0] hover:text-[#2872c8]">official@jubelse.com</a>
        </div>
    </div>

    {{-- Wordmark besar, sengaja terpotong separuh oleh tepi bawah footer --}}
    <p aria-hidden="true" class="mt-2 h-[clamp(2.2rem,6.4vw,5.8rem)] select-none overflow-hidden whitespace-nowrap text-center font-black leading-[1] tracking-tight text-[#2872c8]/[0.16]" style="font-family:'Nunito Logo','Nunito',ui-rounded,sans-serif;font-size:clamp(2.5rem,12.4vw,11rem)">Koperasi <span class="italic text-[#f2a900]/[0.34]">Hub</span></p>
</footer>
