<footer class="bg-[#072845]" aria-labelledby="footer-heading" id="kontak">
    <h2 id="footer-heading" class="sr-only">Footer</h2>
    <div class="mx-auto max-w-7xl px-6 pb-8 pt-12 lg:px-8 lg:pt-16">
        <div class="xl:grid xl:grid-cols-3 xl:gap-8">
            <div data-reveal class="flex flex-col items-start gap-4">
                <div class="flex items-center gap-3">
                    <img src="{{ asset('assets/logos/logo-koperasi.png') }}"
                        alt="Logo KPRI KORPRI Banten"
                        loading="lazy"
                        width="160" height="160"
                        class="h-14 w-auto">
                    <span class="text-lg font-bold text-white">KPRI KORPRI Banten</span>
                </div>
                <p class="max-w-md text-sm leading-6 text-slate-300">
                    Koperasi pegawai di lingkungan Pemerintah Provinsi Banten. Alamat sekretariat lengkap akan ditampilkan setelah dikonfirmasi pengurus.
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
