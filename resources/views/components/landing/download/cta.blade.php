<section class="bg-white transition-colors">
    <div class="mx-auto max-w-7xl py-12 sm:px-6 sm:py-16 lg:px-8">
        <div class="relative isolate overflow-hidden bg-gray-900 px-6 py-24 text-center shadow-2xl sm:rounded-3xl sm:px-16">
            <h2 class="mx-auto max-w-2xl text-3xl font-bold tracking-tight text-white sm:text-4xl">
                Mulai Digitalisasi Koperasi Anda Hari Ini
            </h2>
            <p class="mx-auto mt-6 max-w-xl text-lg leading-8 text-gray-300">
                Tingkatkan pelayanan anggota koperasi dengan sistem yang lebih cepat, transparan, dan terintegrasi untuk operasional harian.
            </p>
            <div class="mt-10 flex justify-center">
                <div class="flex flex-col items-start gap-6 sm:flex-row sm:gap-10">
                    <div class="flex flex-col items-start gap-2">
                        <span class="text-xs font-medium uppercase tracking-wide text-gray-400">Aplikasi Anggota</span>
                        <x-landing.download.play-store-badge
                            :href="config('app.mobile_apps.member')"
                            size="lg"
                            label="Unduh aplikasi anggota di Google Play"
                        />
                    </div>
                    <div class="flex flex-col items-start gap-2">
                        <span class="text-xs font-medium uppercase tracking-wide text-gray-400">Aplikasi Kurir</span>
                        <x-landing.download.play-store-badge
                            :href="config('app.mobile_apps.courier')"
                            size="lg"
                            label="Unduh aplikasi kurir di Google Play"
                        />
                    </div>
                </div>
            </div>

            <svg viewBox="0 0 1024 1024" class="absolute left-1/2 top-1/2 -z-10 h-[64rem] w-[64rem] -translate-x-1/2 [mask-image:radial-gradient(closest-side,white,transparent)]" aria-hidden="true">
                <circle cx="512" cy="512" r="512" fill="url(#cta-koperasi-gradient)" fill-opacity="0.7" />
                <defs>
                    <radialGradient id="cta-koperasi-gradient">
                        <stop stop-color="#8b5cf6" />
                        <stop offset="1" stop-color="#A72283" />
                    </radialGradient>
                </defs>
            </svg>
        </div>
    </div>
</section>