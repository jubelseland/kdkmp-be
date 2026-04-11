@php
$testimonials = [
[
'quote' => 'Marketplace koperasi sangat membantu saya untuk berbelanja kebutuhan sehari-hari dengan harga yang lebih terjangkau.',
'name' => 'Siti Nurhaliza',
'role' => 'Anggota',
'image' => 'https://images.unsplash.com/photo-1494790108377-be9c29b29330?ixlib=rb-1.2.1&ixid=eyJhcHBfaWQiOjEyMDd9&auto=format&fit=facearea&facepad=2&w=256&h=256&q=80',
'featured' => false
],
[
'quote' => 'Layanan kesehatan koperasi sangat membantu keluarga saya. Harga terjangkau dan kualitas pelayanan baik.',
'name' => 'Ahmad Wijaya',
'role' => 'Anggota',
'image' => 'https://images.unsplash.com/photo-1517841905240-472988babdf9?ixlib=rb-1.2.1&ixid=eyJhcHBfaWQiOjEyMDd9&auto=format&fit=facearea&facepad=2&w=256&h=256&q=80',
'featured' => false
],
[
'quote' => 'Koperasi umum di Kabupaten Tangerang sangat membantu saya dalam mengelola keuangan. Layanan simpan pinjamnya mudah dan proses cepat. Saya sangat puas dengan pelayanannya.',
'name' => 'Budi Santoso',
'role' => 'Anggota Aktif',
'image' => 'https://images.unsplash.com/photo-1550525811-e5869dd03032?ixlib=rb-=eyJhcHBfaWQiOjEyMDd9&auto=format&fit=facearea&facepad=2&w=1024&h=1024&q=80',
'featured' => true
],
[
'quote' => 'Proses pinjaman cepat dan mudah. Saya sangat terbantu dengan layanan koperasi ini.',
'name' => 'Dedi Kurniawan',
'role' => 'Anggota',
'image' => 'https://images.unsplash.com/photo-1472099645785-5658abf4ff4e?ixlib=rb-1.2.1&ixid=eyJhcHBfaWQiOjEyMDd9&auto=format&fit=facearea&facepad=2&w=256&h=256&q=80',
'featured' => false
],
[
'quote' => 'Sistem digital koperasi sangat modern dan mudah digunakan. Saya bisa mengakses semua layanan dari smartphone.',
'name' => 'Rina Mulyani',
'role' => 'Anggota',
'image' => 'https://images.unsplash.com/photo-1519345182560-3f2917c472ef?ixlib=rb-1.2.1&ixid=eyJhcHBfaWQiOjEyMDd9&auto=format&fit=facearea&facepad=2&w=256&h=256&q=80',
'featured' => false
],
[
'quote' => 'Tabungan koperasi memberikan bunga yang kompetitif. Saya merasa aman dan nyaman menabung di sini.',
'name' => 'Agus Prasetyo',
'role' => 'Anggota',
'image' => 'https://images.unsplash.com/photo-1507003211169-0a1dd7228f2d?ixlib=rb-1.2.1&ixid=eyJhcHBfaWQiOjEyMDd9&auto=format&fit=facearea&facepad=2&w=256&h=256&q=80',
'featured' => false
],
[
'quote' => 'Pelayanan customer service sangat responsif dan ramah. Setiap pertanyaan saya selalu dijawab dengan cepat.',
'name' => 'Sari Dewi',
'role' => 'Anggota',
'image' => 'https://images.unsplash.com/photo-1438761681033-6461ffad8d80?ixlib=rb-1.2.1&ixid=eyJhcHBfaWQiOjEyMDd9&auto=format&fit=facearea&facepad=2&w=256&h=256&q=80',
'featured' => false
],
];
@endphp

<div class="relative isolate mt-32 sm:mt-0 sm:pt-32" id="testimonials">
    <!-- Background Pattern -->
    <svg class="absolute inset-0 -z-10 hidden h-full w-full stroke-gray-200 dark:stroke-gray-700 [mask-image:radial-gradient(64rem_64rem_at_top,white,transparent)] dark:[mask-image:radial-gradient(64rem_64rem_at_top,black,transparent)] sm:block" aria-hidden="true">
        <defs>
            <pattern id="55d3d46d-692e-45f2-becd-d8bdc9344f45" width="200" height="200" x="50%" y="0" patternUnits="userSpaceOnUse">
                <path d="M.5 200V.5H200" fill="none" />
            </pattern>
        </defs>
        <svg x="50%" y="0" class="overflow-visible fill-gray-50 dark:fill-gray-900">
            <path d="M-200.5 0h201v201h-201Z M599.5 0h201v201h-201Z M399.5 400h201v201h-201Z M-400.5 600h201v201h-201Z" stroke-width="0" />
        </svg>
        <rect width="100%" height="100%" stroke-width="0" fill="url(#55d3d46d-692e-45f2-becd-d8bdc9344f45)" />
    </svg>

    <!-- Gradient Effects -->
    <div class="relative">
        <div class="absolute inset-x-0 top-1/2 -z-10 -translate-y-1/2 transform-gpu overflow-hidden opacity-30 blur-3xl" aria-hidden="true">
            <div class="ml-[max(50%,38rem)] aspect-[1313/771] w-[82.0625rem] bg-gradient-to-tr from-red-400 to-red-600"
                style="clip-path: polygon(74.1% 44.1%, 100% 61.6%, 97.5% 26.9%, 85.5% 0.1%, 80.7% 2%, 72.5% 32.5%, 60.2% 62.4%, 52.4% 68.1%, 47.5% 58.3%, 45.2% 34.5%, 27.5% 76.7%, 0.1% 64.9%, 17.9% 100%, 27.6% 76.8%, 76.1% 97.7%, 74.1% 44.1%)">
            </div>
        </div>
        <div class="absolute inset-x-0 top-0 -z-10 flex transform-gpu overflow-hidden pt-8 opacity-25 blur-3xl xl:justify-end" aria-hidden="true">
            <div class="ml-[-22rem] aspect-[1313/771] w-[82.0625rem] flex-none origin-top-right rotate-[30deg] bg-gradient-to-tr from-red-400 to-red-600 xl:ml-0 xl:mr-[calc(50%-12rem)]"
                style="clip-path: polygon(74.1% 44.1%, 100% 61.6%, 97.5% 26.9%, 85.5% 0.1%, 80.7% 2%, 72.5% 32.5%, 60.2% 62.4%, 52.4% 68.1%, 47.5% 58.3%, 45.2% 34.5%, 27.5% 76.7%, 0.1% 64.9%, 17.9% 100%, 27.6% 76.8%, 76.1% 97.7%, 74.1% 44.1%)">
            </div>
        </div>

        <!-- Content -->
        <div class="mx-auto max-w-7xl px-6 lg:px-8">
            <div class="mx-auto max-w-xl sm:text-center">
                <h2 class="text-lg font-semibold leading-8 tracking-tight text-red-600">Testimoni</h2>
                <p class="mt-2 text-3xl font-bold tracking-tight text-gray-900 dark:text-white sm:text-4xl">
                    Kami telah melayani ribuan anggota dengan baik
                </p>
            </div>

            <div class="mx-auto mt-16 grid max-w-2xl grid-cols-1 grid-rows-1 gap-8 text-sm leading-6 text-gray-900 dark:text-gray-100 sm:mt-20 sm:grid-cols-2 xl:mx-0 xl:max-w-none xl:grid-flow-col xl:grid-cols-4">
                @foreach($testimonials as $index => $testimonial)
                @if($testimonial['featured'])
                <!-- Featured Testimonial -->
                <figure class="group col-span-2 hidden sm:block sm:rounded-2xl sm:bg-white dark:sm:bg-gray-800 sm:shadow-lg sm:ring-1 sm:ring-gray-900/5 dark:sm:ring-gray-100/5 xl:col-start-2 xl:row-end-1 transition-all duration-300 ease-in-out hover:scale-105 hover:shadow-2xl hover:-translate-y-2 hover:ring-2 hover:ring-red-500/50 dark:hover:ring-red-400/50 cursor-pointer">
                    <blockquote class="p-12 text-xl font-semibold leading-8 tracking-tight text-gray-900 dark:text-white transition-colors duration-300 group-hover:text-red-600 dark:group-hover:text-red-400">
                        <p>"{{ $testimonial['quote'] }}"</p>
                    </blockquote>
                    <figcaption class="flex items-center gap-x-4 border-t border-gray-900/10 dark:border-gray-100/10 px-6 py-4">
                        <img class="h-10 w-10 flex-none rounded-full bg-gray-50 transition-transform duration-300 group-hover:scale-110 group-hover:ring-2 group-hover:ring-red-500/50"
                            src="{{ $testimonial['image'] }}"
                            alt="{{ $testimonial['name'] }}"
                            loading="lazy">
                        <div class="flex-auto">
                            <div class="font-semibold">{{ $testimonial['name'] }}</div>
                            <div class="text-gray-600 dark:text-gray-400">{{ $testimonial['role'] }}</div>
                        </div>
                    </figcaption>
                </figure>
                @else
                <!-- Regular Testimonial -->
                <figure class="group rounded-2xl bg-white dark:bg-gray-800 p-6 shadow-lg ring-1 ring-gray-900/5 dark:ring-gray-100/5 transition-all duration-300 ease-in-out hover:scale-105 hover:shadow-2xl hover:-translate-y-2 hover:ring-2 hover:ring-red-500/50 dark:hover:ring-red-400/50 cursor-pointer">
                    <blockquote class="text-gray-900 dark:text-white transition-colors duration-300 group-hover:text-red-600 dark:group-hover:text-red-400">
                        <p>"{{ $testimonial['quote'] }}"</p>
                    </blockquote>
                    <figcaption class="mt-6 flex items-center gap-x-4">
                        <img class="h-10 w-10 rounded-full bg-gray-50 transition-transform duration-300 group-hover:scale-110 group-hover:ring-2 group-hover:ring-red-500/50"
                            src="{{ $testimonial['image'] }}"
                            alt="{{ $testimonial['name'] }}"
                            loading="lazy">
                        <div>
                            <div class="font-semibold">{{ $testimonial['name'] }}</div>
                            <div class="text-gray-600 dark:text-gray-400">{{ $testimonial['role'] }}</div>
                        </div>
                    </figcaption>
                </figure>
                @endif
                @endforeach
            </div>
        </div>
    </div>
</div>