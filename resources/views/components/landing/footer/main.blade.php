<footer class="bg-[#400D31] dark:bg-gray-900" aria-labelledby="footer-heading">
    <h2 id="footer-heading" class="sr-only">Footer</h2>
    <div class="mx-auto max-w-7xl px-6 pb-8 pt-8 sm:pt-10 lg:px-8 lg:pt-12">
        <div class="xl:grid xl:grid-cols-3 xl:gap-8">
            <!-- Logo -->
            <div class="flex flex-col items-start gap-3">
                <img src="{{ asset('assets/logos/logo-dashboard-eksisting.png') }}"
                    alt="Portal Koperasi Umum Kabupaten Tangerang"
                    loading="lazy"
                    class="h-28 w-auto">
                <p class="max-w-md text-sm leading-6 text-gray-200">
                    Gedung Usaha-Usaha Daerah (GUD), Jl. Atik Soewardi No.1, Kadu Agung, Kec. Tigaraksa, Kabupaten Tangerang, Banten 15720
                </p>
            </div>

            <!-- Links Grid -->
            <div class="mt-16 grid grid-cols-2 gap-8 xl:col-span-2 xl:mt-0">
                <div class="md:grid md:grid-cols-2 md:gap-8">
                    <!-- Layanan -->
                    <div>
                        <h3 class="text-sm font-semibold leading-6 text-white">Layanan</h3>
                        <ul role="list" class="mt-6 space-y-4">
                            <li>
                                <a href="#layanan" class="text-sm leading-6 text-gray-200 hover:text-white transition-colors">
                                    Simpan Pinjam
                                </a>
                            </li>
                            <li>
                                <a href="#marketplace" class="text-sm leading-6 text-gray-200 hover:text-white transition-colors">
                                    Marketplace
                                </a>
                            </li>
                            <li>
                                <a href="#layanan" class="text-sm leading-6 text-gray-200 hover:text-white transition-colors">
                                    Layanan Kesehatan
                                </a>
                            </li>
                            <li>
                                <a href="#layanan" class="text-sm leading-6 text-gray-200 hover:text-white transition-colors">
                                    Program Tabungan
                                </a>
                            </li>
                        </ul>
                    </div>

                    <!-- Dukungan -->
                    <div class="mt-10 md:mt-0">
                        <h3 class="text-sm font-semibold leading-6 text-white">Dukungan</h3>
                        <ul role="list" class="mt-6 space-y-4">
                            <li>
                                <a href="#" class="text-sm leading-6 text-gray-200 hover:text-white transition-colors">
                                    Panduan
                                </a>
                            </li>
                            <li>
                                <a href="#" class="text-sm leading-6 text-gray-200 hover:text-white transition-colors">
                                    FAQ
                                </a>
                            </li>
                            <li>
                                <a href="#" class="text-sm leading-6 text-gray-200 hover:text-white transition-colors">
                                    Kontak
                                </a>
                            </li>
                            <li>
                                <a href="#" class="text-sm leading-6 text-gray-200 hover:text-white transition-colors">
                                    Status Layanan
                                </a>
                            </li>
                        </ul>
                    </div>
                </div>

                <div class="md:grid md:grid-cols-2 md:gap-8">
                    <!-- Perusahaan -->
                    <div>
                        <h3 class="text-sm font-semibold leading-6 text-white">Perusahaan</h3>
                        <ul role="list" class="mt-6 space-y-4">
                            <li>
                                <a href="#tentang" class="text-sm leading-6 text-gray-200 hover:text-white transition-colors">
                                    Tentang Kami
                                </a>
                            </li>
                            <li>
                                <a href="#" class="text-sm leading-6 text-gray-200 hover:text-white transition-colors">
                                    Berita
                                </a>
                            </li>
                            <li>
                                <a href="#" class="text-sm leading-6 text-gray-200 hover:text-white transition-colors">
                                    Karir
                                </a>
                            </li>
                            <li>
                                <a href="#" class="text-sm leading-6 text-gray-200 hover:text-white transition-colors">
                                    Mitra
                                </a>
                            </li>
                        </ul>
                    </div>

                    <!-- Legal -->
                    <div class="mt-10 md:mt-0">
                        <h3 class="text-sm font-semibold leading-6 text-white">Legal</h3>
                        <ul role="list" class="mt-6 space-y-4">
                            <li>
                                <a href="#" class="text-sm leading-6 text-gray-200 hover:text-white transition-colors">
                                    Klaim
                                </a>
                            </li>
                            <li>
                                <a href="{{ route('privacy.policy') }}" class="text-sm leading-6 text-gray-200 hover:text-white transition-colors">
                                    Privasi
                                </a>
                            </li>
                            <li>
                                <a href="{{ route('terms.of.service') }}" class="text-sm leading-6 text-gray-200 hover:text-white transition-colors">
                                    Syarat & Ketentuan
                                </a>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <!-- Bottom Section -->
        <div class="mt-8 border-t border-white/10 pt-8 md:flex md:items-center md:justify-between">
            <!-- Social Links -->
            <div class="flex space-x-6 md:order-2">
                <a href="#" class="text-gray-200 hover:text-gray-100 transition-colors" aria-label="Facebook">
                    <span class="sr-only">Facebook</span>
                    <svg class="h-6 w-6" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path fill-rule="evenodd" d="M22 12c0-5.523-4.477-10-10-10S2 6.477 2 12c0 4.991 3.657 9.128 8.438 9.878v-6.987h-2.54V12h2.54V9.797c0-2.506 1.492-3.89 3.777-3.89 1.094 0 2.238.195 2.238.195v2.46h-1.26c-1.243 0-1.63.771-1.63 1.562V12h2.773l-.443 2.89h-2.33v6.988C18.343 21.128 22 16.991 22 12z" clip-rule="evenodd" />
                    </svg>
                </a>
                <a href="#" class="text-gray-200 hover:text-gray-100 transition-colors" aria-label="Instagram">
                    <span class="sr-only">Instagram</span>
                    <svg class="h-6 w-6" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path fill-rule="evenodd" d="M12.315 2c2.43 0 2.784.013 3.808.06 1.064.049 1.791.218 2.427.465a4.902 4.902 0 011.772 1.153 4.902 4.902 0 011.153 1.772c.247.636.416 1.363.465 2.427.048 1.067.06 1.407.06 4.123v.08c0 2.643-.012 2.987-.06 4.043-.049 1.064-.218 1.791-.465 2.427a4.902 4.902 0 01-1.153 1.772 4.902 4.902 0 01-1.772 1.153c-.636.247-1.363.416-2.427.465-1.067.048-1.407.06-4.123.06h-.08c-2.643 0-2.987-.012-4.043-.06-1.064-.049-1.791-.218-2.427-.465a4.902 4.902 0 01-1.772-1.153 4.902 4.902 0 01-1.153-1.772c-.247-.636-.416-1.363-.465-2.427-.047-1.024-.06-1.379-.06-3.808v-.63c0-2.43.013-2.784.06-3.808.049-1.064.218-1.791.465-2.427a4.902 4.902 0 011.153-1.772A4.902 4.902 0 015.45 2.525c.636-.247 1.363-.416 2.427-.465C8.901 2.013 9.256 2 11.685 2h.63zm-.081 1.802h-.468c-2.456 0-2.784.011-3.807.058-.975.045-1.504.207-1.857.344-.467.182-.8.398-1.15.748-.35.35-.566.683-.748 1.15-.137.353-.3.882-.344 1.857-.047 1.023-.058 1.351-.058 3.807v.468c0 2.456.011 2.784.058 3.807.045.975.207 1.504.344 1.857.182.466.399.8.748 1.15.35.35.683.566 1.15.748.353.137.882.3 1.857.344 1.054.048 1.37.058 4.041.058h.08c2.597 0 2.917-.01 3.96-.058.976-.045 1.505-.207 1.858-.344.466-.182.8-.398 1.15-.748.35-.35.566-.683.748-1.15.137-.353.3-.882.344-1.857.048-1.055.058-1.37.058-4.041v-.08c0-2.597-.01-2.917-.058-3.96-.045-.976-.207-1.505-.344-1.858a3.097 3.097 0 00-.748-1.15 3.098 3.098 0 00-1.15-.748c-.353-.137-.882-.3-1.857-.344-1.023-.047-1.351-.058-3.807-.058zM12 6.865a5.135 5.135 0 110 10.27 5.135 5.135 0 010-10.27zm0 1.802a3.333 3.333 0 100 6.666 3.333 3.333 0 000-6.666zm5.338-3.205a1.2 1.2 0 110 2.4 1.2 1.2 0 010-2.4z" clip-rule="evenodd" />
                    </svg>
                </a>
            </div>

            <!-- Copyright -->
            <p class="mt-8 text-xs leading-5 text-gray-200 md:order-1 md:mt-0">
                &copy; {{ date('Y') }} Dinas Koperasi & UMKM Kabupaten Tangerang developed by PT Jubelse Land Indonesia. All rights reserved.
            </p>
        </div>
    </div>
</footer>