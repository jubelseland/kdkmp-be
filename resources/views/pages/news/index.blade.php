@extends('layouts.app')

@section('title', 'Artikel & Berita - Portal Koperasi Umum Kabupaten Tangerang')

@push('styles')
<!-- AOS Animation Library -->
<link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
@endpush

@section('breadcrumb')
<!-- Breadcrumb -->
<nav class="bg-white dark:bg-gray-900 border-b border-gray-200 dark:border-gray-800 mt-20">
  <div class="mx-auto max-w-7xl px-6 lg:px-8 py-4">
    <ol class="flex items-center gap-x-2 text-sm">
      <li class="flex items-center gap-x-2">
        <a href="{{ route('home') }}" class="flex items-center gap-x-2 text-gray-500 dark:text-gray-400 hover:text-[#A72283] dark:hover:text-purple-300 transition-colors">
          <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12l8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25" />
          </svg>
          <span>Beranda</span>
        </a>
        <svg class="h-4 w-4 text-gray-400" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
        </svg>
      </li>
      <li class="flex items-center gap-x-2">
        <span class="flex items-center gap-x-2 text-[#A72283] dark:text-purple-300 font-medium">
          <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 7.5h1.5m-1.5 3h1.5m-7.5 3h7.5m-7.5 3h7.5m3-9h3.375c.621 0 1.125.504 1.125 1.125V18a2.25 2.25 0 01-2.25 2.25M16.5 7.5V18a2.25 2.25 0 002.25 2.25M16.5 7.5V4.875c0-.621-.504-1.125-1.125-1.125H4.125C3.504 3.75 3 4.254 3 4.875V18a2.25 2.25 0 002.25 2.25h13.5M6 7.5h3v3H6v-3z" />
          </svg>
          <span>Berita</span>
        </span>
      </li>
    </ol>
  </div>
</nav>
@endsection

@section('hero')
<!-- Hero Header with Wave -->
<section class="relative bg-gradient-to-br from-[#A72283] to-[#400D31] dark:from-[#A72283] dark:to-[#400D31] py-16 sm:py-20 lg:py-24 overflow-hidden">
  <!-- Decorative background elements -->
  <div class="absolute inset-0">
    <div class="absolute top-0 right-0 w-96 h-96 bg-white opacity-20 rounded-full blur-3xl transform translate-x-1/2 -translate-y-1/2"></div>
    <div class="absolute bottom-0 left-0 w-96 h-96 bg-white opacity-20 rounded-full blur-3xl transform -translate-x-1/2 translate-y-1/2"></div>
    <div class="absolute bottom-0 right-0 w-96 h-96 bg-white opacity-15 rounded-full translate-x-1/3 translate-y-1/3"></div>
  </div>

  <div class="relative mx-auto max-w-7xl px-6 lg:px-8">
    <div class="mx-auto max-w-3xl text-center flex flex-col items-center">
      <!-- Badge -->
      <div class="inline-flex items-center gap-x-2 rounded-full border border-white/30 bg-white/10 backdrop-blur-sm px-4 py-2 mb-6"
        data-aos="fade-down"
        data-aos-delay="100">
        <span class="relative flex h-2 w-2">
          <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-white opacity-75"></span>
          <span class="relative inline-flex rounded-full h-2 w-2 bg-white"></span>
        </span>
        <span class="text-sm font-semibold text-white tracking-wide">INFORMASI TERKINI</span>
      </div>

      <!-- Title -->
      <h1 class="group relative text-4xl font-bold tracking-tight text-white sm:text-5xl lg:text-6xl mb-6 cursor-pointer"
        data-aos="fade-up"
        data-aos-delay="300">
        Artikel & Berita
        <span class="absolute bottom-0 left-0 w-full h-1 bg-purple-300 dark:bg-purple-400 scale-x-0 group-hover:scale-x-100 transition-transform duration-500 origin-left"></span>
      </h1>

      <!-- Subtitle -->
      <p class="text-lg leading-8 text-purple-50 sm:text-xl"
        data-aos="fade-up"
        data-aos-delay="500">
        Informasi terbaru seputar koperasi, tips keuangan, dan artikel inspiratif untuk kesejahteraan anggota
      </p>
    </div>
  </div>

  <!-- Wave Shape -->
  <div class="absolute bottom-0 left-0 right-0">
    <svg class="w-full h-16 sm:h-20 lg:h-24 text-white dark:text-gray-900" viewBox="0 0 1440 120" fill="none" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="none">
      <path d="M0,64L80,58.7C160,53,320,43,480,48C640,53,800,75,960,80C1120,85,1280,75,1360,69.3L1440,64L1440,120L1360,120C1280,120,1120,120,960,120C800,120,640,120,480,120C320,120,160,120,80,120L0,120Z" fill="currentColor" />
    </svg>
  </div>
</section>
@endsection

@section('content')
<!-- Main Content -->
<main class="py-16 bg-white dark:bg-gray-900">
  <div class="mx-auto max-w-7xl px-6 lg:px-8">

    <!-- Category Filter Section -->
    <div class="mb-8" x-data="{ 
        selectedCategory: '{{ request('category', 'all') }}',
        categories: [
          { id: 'all', name: 'Semua Kategori', icon: 'grid' },
          { id: 'Informasi', name: 'Informasi', icon: 'lightbulb' },
          { id: 'Tips Koperasi', name: 'Tips Koperasi', icon: 'lightbulb' },
          { id: 'Keuangan', name: 'Keuangan', icon: 'currency' },
          { id: 'Simpan Pinjam', name: 'Simpan Pinjam', icon: 'currency' },
          { id: 'Bisnis', name: 'Bisnis', icon: 'briefcase' },
          { id: 'Teknologi', name: 'Teknologi', icon: 'cpu' },
          { id: 'Edukasi', name: 'Edukasi', icon: 'book' },
          { id: 'Komunitas', name: 'Komunitas', icon: 'users' },
          { id: 'Regulasi & Kebijakan', name: 'Regulasi & Kebijakan', icon: 'document' },
          { id: 'Lainnya', name: 'Lainnya', icon: 'dots' },
        ]
      }" x-init="$watch('selectedCategory', value => {
        const url = new URL(window.location.href);
        if (value === 'all') {
          url.searchParams.delete('category');
        } else {
          url.searchParams.set('category', value);
        }
        window.location.href = url.toString();
      })">
      <!-- Section Header -->
      <div class="flex items-center gap-x-3 mb-4">
        <div class="flex items-center gap-x-2 px-3 py-1.5 bg-purple-50 dark:bg-purple-900/20 rounded-lg border-l-4 border-[#A72283]">
          <svg class="h-5 w-5 text-[#A72283] dark:text-purple-300" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 7.5h1.5m-1.5 3h1.5m-7.5 3h7.5m-7.5 3h7.5m3-9h3.375c.621 0 1.125.504 1.125 1.125V18a2.25 2.25 0 01-2.25 2.25M16.5 7.5V18a2.25 2.25 0 002.25 2.25M16.5 7.5V4.875c0-.621-.504-1.125-1.125-1.125H4.125C3.504 3.75 3 4.254 3 4.875V18a2.25 2.25 0 002.25 2.25h13.5M6 7.5h3v3H6v-3z" />
          </svg>
          <span class="text-sm font-bold text-gray-700 dark:text-gray-200 uppercase tracking-wide">Informasi Terkini</span>
        </div>
      </div>

      <p class="text-gray-600 dark:text-gray-300 mb-4 text-sm">
        Pilih kategori untuk memfilter berita dan informasi sesuai topik yang Anda minati
      </p>

      <!-- Category Pills -->
      <div class="flex gap-3 overflow-x-auto pb-2 scrollbar-hide">
        <template x-for="category in categories" :key="category.id">
          <button @click="selectedCategory = category.id"
            :class="selectedCategory === category.id 
                ? 'bg-[#A72283] text-white shadow-md' 
                : 'bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 border border-gray-200 dark:border-gray-700'"
            class="flex items-center gap-x-2 px-4 py-2.5 rounded-lg font-medium text-sm whitespace-nowrap transition-all duration-200">

            <!-- Icons for each category -->
            <template x-if="category.icon === 'grid'">
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 016 3.75h2.25A2.25 2.25 0 0110.5 6v2.25a2.25 2.25 0 01-2.25 2.25H6a2.25 2.25 0 01-2.25-2.25V6zM3.75 15.75A2.25 2.25 0 016 13.5h2.25a2.25 2.25 0 012.25 2.25V18a2.25 2.25 0 01-2.25 2.25H6A2.25 2.25 0 013.75 18v-2.25zM13.5 6a2.25 2.25 0 012.25-2.25H18A2.25 2.25 0 0120.25 6v2.25A2.25 2.25 0 0118 10.5h-2.25a2.25 2.25 0 01-2.25-2.25V6zM13.5 15.75a2.25 2.25 0 012.25-2.25H18a2.25 2.25 0 012.25 2.25V18A2.25 2.25 0 0118 20.25h-2.25A2.25 2.25 0 0113.5 18v-2.25z" />
              </svg>
            </template>

            <template x-if="category.icon === 'info'">
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M11.25 9.75h1.5m-1.5 3h1.5m-7.5 3h12a2.25 2.25 0 002.25-2.25v-9A2.25 2.25 0 0017.25 3h-12A2.25 2.25 0 003 5.25v9A2.25 2.25 0 005.25 16.5z" />
              </svg>
            </template>

            <template x-if="category.icon === 'lightbulb'">
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 18v-5.25m0 0a6.01 6.01 0 001.5-.189m-1.5.189a6.01 6.01 0 01-1.5-.189m3.75 7.478a12.06 12.06 0 01-4.5 0m3.75 2.383a14.406 14.406 0 01-3 0M14.25 18v-.192c0-.983.658-1.823 1.508-2.316a7.5 7.5 0 10-7.517 0c.85.493 1.509 1.333 1.509 2.316V18" />
              </svg>
            </template>

            <template x-if="category.icon === 'currency'">
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m-3-2.818l.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
              </svg>
            </template>

            <template x-if="category.icon === 'wallet'">
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 7.5h16.5A1.75 1.75 0 0122 9.25v5.5A1.75 1.75 0 0120.25 16.5H3.75A1.75 1.75 0 012 14.75v-5.5A1.75 1.75 0 013.75 7.5z" />
                <path stroke-linecap="round" stroke-linejoin="round" d="M17 10.75h1.25a1 1 0 011 1v1.5a1 1 0 01-1 1H17a1.5 1.5 0 010-3z" />
              </svg>
            </template>

            <template x-if="category.icon === 'users'">
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" />
              </svg>
            </template>

            <template x-if="category.icon === 'cpu'">
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 3v1.5M4.5 8.25H3m18 0h-1.5M4.5 12H3m18 0h-1.5m-15 3.75H3m18 0h-1.5M8.25 19.5V21M12 3v1.5m0 15V21m3.75-18v1.5m0 15V21m-9-1.5h10.5a2.25 2.25 0 002.25-2.25V6.75a2.25 2.25 0 00-2.25-2.25H6.75A2.25 2.25 0 004.5 6.75v10.5a2.25 2.25 0 002.25 2.25zm.75-12h9v9h-9v-9z" />
              </svg>
            </template>

            <template x-if="category.icon === 'book'">
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18a8.967 8.967 0 00-6 2.292m0-14.25v14.25" />
              </svg>
            </template>

            <template x-if="category.icon === 'briefcase'">
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 14.15v4.25c0 1.094-.787 2.036-1.872 2.18-2.087.277-4.216.42-6.378.42s-4.291-.143-6.378-.42c-1.085-.144-1.872-1.086-1.872-2.18v-4.25m16.5 0a2.18 2.18 0 00.75-1.661V8.706c0-1.081-.768-2.015-1.837-2.175a48.114 48.114 0 00-3.413-.387m4.5 8.006c-.194.165-.42.295-.673.38A23.978 23.978 0 0112 15.75c-2.648 0-5.195-.429-7.577-1.22a2.016 2.016 0 01-.673-.38m0 0A2.18 2.18 0 013 12.489V8.706c0-1.081.768-2.015 1.837-2.175a48.111 48.111 0 013.413-.387m7.5 0V5.25A2.25 2.25 0 0013.5 3h-3a2.25 2.25 0 00-2.25 2.25v.894m7.5 0a48.667 48.667 0 00-7.5 0M12 12.75h.008v.008H12v-.008z" />
              </svg>
            </template>

            <template x-if="category.icon === 'document'">
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h3m1.5-12H8.25A2.25 2.25 0 006 6.25v11.5A2.25 2.25 0 008.25 20h7.5A2.25 2.25 0 0018 17.75V10.5L13.5 4z" />
              </svg>
            </template>

            <template x-if="category.icon === 'dots'">
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h.01M12 12h.01M19 12h.01" />
              </svg>
            </template>

            <span x-text="category.name"></span>
          </button>
        </template>
      </div>
    </div>

    <!-- Articles Grid -->
    @if($articles->count() > 0)
    <div class="grid grid-cols-1 gap-8 md:grid-cols-2 lg:grid-cols-3 mb-12">
      @foreach($articles as $article)
      <article class="group flex flex-col overflow-hidden rounded-2xl bg-white dark:bg-gray-800 shadow-lg hover:shadow-xl transition-all duration-300 hover:-translate-y-1">
        <!-- Image -->
        <div class="relative aspect-[16/9] overflow-hidden">
          <img src="{{ $article['image'] }}"
            alt="{{ $article['title'] }}"
            loading="lazy"
            class="h-full w-full object-cover transition-transform duration-300 group-hover:scale-105">
          <div class="absolute inset-0 bg-gradient-to-t from-gray-900/50 to-transparent"></div>

          <!-- Category Badge -->
          <div class="absolute top-4 left-4">
            <span class="inline-flex items-center rounded-full bg-[#A72283] px-3 py-1 text-xs font-medium text-white shadow-lg">
              {{ $article['category'] }}
            </span>
          </div>
        </div>

        <!-- Content -->
        <div class="flex flex-1 flex-col p-6">
          <!-- Meta -->
          <div class="flex items-center justify-between text-xs text-gray-500 dark:text-gray-400 mb-3">
            <time datetime="{{ $article['date'] }}">
              {{ $article['date_display'] }}
            </time>
            <div class="flex items-center gap-x-1.5">
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
              </svg>
              <span>{{ number_format($article['views']) }}</span>
            </div>
          </div>

          <!-- Title -->
          <h3 class="text-xl font-semibold text-gray-900 dark:text-white mb-2 line-clamp-2 group-hover:text-[#A72283] dark:group-hover:text-purple-300 transition-colors">
            <a href="{{ $article['link'] }}" class="hover:underline">
              {{ $article['title'] }}
            </a>
          </h3>

          <!-- Excerpt -->
          <p class="text-sm text-gray-600 dark:text-gray-300 line-clamp-3 mb-4 flex-1">
            {{ $article['excerpt'] }}
          </p>

          <!-- Author & CTA -->
          <div class="flex items-center justify-between pt-4 border-t border-gray-200 dark:border-gray-700">
            <div class="flex items-center gap-x-3">
              <img src="{{ $article['author_image'] }}"
                alt="{{ $article['author_name'] }}"
                loading="lazy"
                class="h-8 w-8 rounded-full">
              <div class="text-sm">
                <p class="font-medium text-gray-900 dark:text-white">{{ $article['author_name'] }}</p>
              </div>
            </div>

            <a href="{{ $article['link'] }}"
              class="inline-flex items-center gap-x-1 text-sm font-semibold text-[#A72283] dark:text-purple-300 hover:text-[#400D31] dark:hover:text-purple-200 transition-colors group/link">
              <span>Baca</span>
              <svg class="h-4 w-4 transition-transform group-hover/link:translate-x-1"
                fill="none"
                viewBox="0 0 24 24"
                stroke-width="2"
                stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
              </svg>
            </a>
          </div>
        </div>
      </article>
      @endforeach
    </div>
    @else
    <!-- Empty State when no articles in selected category -->
    <div class="mb-16">
      <div class="max-w-xl mx-auto text-center bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 px-8 py-12">
        <div class="mx-auto mb-6 flex h-16 w-16 items-center justify-center rounded-full bg-gray-50 dark:bg-gray-900/70">
          <svg class="h-8 w-8 text-gray-400 dark:text-gray-500" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5h7.5A2.25 2.25 0 0118 6.75v10.5A2.25 2.25 0 0115.75 19.5H8.25A2.25 2.25 0 016 17.25V6.75A2.25 2.25 0 018.25 4.5z" />
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 8.25h6M9 11.25h3.75" />
          </svg>
        </div>

        <h2 class="text-xl font-semibold text-gray-900 dark:text-white mb-2">
          Belum ada berita
        </h2>
        <p class="text-sm text-gray-600 dark:text-gray-300 mb-6 leading-relaxed">
          Belum ada berita yang dipublikasikan pada kategori ini.
          Silahkan coba pilih kategori lainnya.
        </p>

        <a href="{{ route('news.index') }}"
          class="inline-flex items-center gap-x-2 rounded-full bg-emerald-50 text-emerald-700 hover:bg-emerald-100 px-5 py-2.5 text-sm font-semibold transition-colors">
          <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
          </svg>
          <span>Lihat semua berita</span>
        </a>
      </div>
    </div>
    @endif

    <!-- Pagination -->
    <div class="flex items-center justify-between border-t border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 px-6 py-4 rounded-lg shadow">
      <div class="flex flex-1 justify-between sm:hidden">
        @if ($articles->onFirstPage())
        <span class="relative inline-flex items-center rounded-md px-4 py-2 text-sm font-medium text-gray-400 cursor-not-allowed">
          Previous
        </span>
        @else
        <a href="{{ $articles->previousPageUrl() }}"
          class="relative inline-flex items-center rounded-md px-4 py-2 text-sm font-medium text-[#A72283] dark:text-purple-300 hover:bg-purple-50 dark:hover:bg-gray-700">
          Previous
        </a>
        @endif

        @if ($articles->hasMorePages())
        <a href="{{ $articles->nextPageUrl() }}"
          class="relative ml-3 inline-flex items-center rounded-md px-4 py-2 text-sm font-medium text-[#A72283] dark:text-purple-300 hover:bg-purple-50 dark:hover:bg-gray-700">
          Next
        </a>
        @else
        <span class="relative ml-3 inline-flex items-center rounded-md px-4 py-2 text-sm font-medium text-gray-400 cursor-not-allowed">
          Next
        </span>
        @endif
      </div>

      <div class="hidden sm:flex sm:flex-1 sm:items-center sm:justify-between">
        <div>
          <p class="text-sm text-gray-700 dark:text-gray-300">
            Menampilkan
            <span class="font-medium">{{ $articles->firstItem() }}</span>
            sampai
            <span class="font-medium">{{ $articles->lastItem() }}</span>
            dari
            <span class="font-medium">{{ $articles->total() }}</span>
            artikel
          </p>
        </div>
        <div>
          <nav class="isolate inline-flex -space-x-px rounded-md shadow-sm" aria-label="Pagination">
            {{-- Previous Page Link --}}
            @if ($articles->onFirstPage())
            <span class="relative inline-flex items-center rounded-l-md px-2 py-2 text-gray-400 ring-1 ring-inset ring-gray-300 dark:ring-gray-700 cursor-not-allowed">
              <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                <path fill-rule="evenodd" d="M12.79 5.23a.75.75 0 01-.02 1.06L8.832 10l3.938 3.71a.75.75 0 11-1.04 1.08l-4.5-4.25a.75.75 0 010-1.08l4.5-4.25a.75.75 0 011.06.02z" clip-rule="evenodd" />
              </svg>
            </span>
            @else
            <a href="{{ $articles->previousPageUrl() }}"
              class="relative inline-flex items-center rounded-l-md px-2 py-2 text-gray-600 dark:text-gray-300 ring-1 ring-inset ring-gray-300 dark:ring-gray-700 hover:bg-purple-50 dark:hover:bg-gray-700">
              <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                <path fill-rule="evenodd" d="M12.79 5.23a.75.75 0 01-.02 1.06L8.832 10l3.938 3.71a.75.75 0 11-1.04 1.08l-4.5-4.25a.75.75 0 010-1.08l4.5-4.25a.75.75 0 011.06.02z" clip-rule="evenodd" />
              </svg>
            </a>
            @endif

            {{-- Pagination Elements --}}
            @foreach ($articles->links()->elements[0] as $page => $url)
            @if ($page == $articles->currentPage())
            <span class="relative z-10 inline-flex items-center bg-[#A72283] px-4 py-2 text-sm font-semibold text-white focus:z-20">
              {{ $page }}
            </span>
            @else
            <a href="{{ $url }}"
              class="relative inline-flex items-center px-4 py-2 text-sm font-semibold text-gray-900 dark:text-gray-300 ring-1 ring-inset ring-gray-300 dark:ring-gray-700 hover:bg-purple-50 dark:hover:bg-gray-700 focus:z-20">
              {{ $page }}
            </a>
            @endif
            @endforeach

            {{-- Next Page Link --}}
            @if ($articles->hasMorePages())
            <a href="{{ $articles->nextPageUrl() }}"
              class="relative inline-flex items-center rounded-r-md px-2 py-2 text-gray-600 dark:text-gray-300 ring-1 ring-inset ring-gray-300 dark:ring-gray-700 hover:bg-purple-50 dark:hover:bg-gray-700">
              <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                <path fill-rule="evenodd" d="M7.21 14.77a.75.75 0 01.02-1.06L11.168 10 7.23 6.29a.75.75 0 111.04-1.08l4.5 4.25a.75.75 0 010 1.08l-4.5 4.25a.75.75 0 01-1.06-.02z" clip-rule="evenodd" />
              </svg>
            </a>
            @else
            <span class="relative inline-flex items-center rounded-r-md px-2 py-2 text-gray-400 ring-1 ring-inset ring-gray-300 dark:ring-gray-700 cursor-not-allowed">
              <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                <path fill-rule="evenodd" d="M7.21 14.77a.75.75 0 01.02-1.06L11.168 10 7.23 6.29a.75.75 0 111.04-1.08l4.5 4.25a.75.75 0 010 1.08l-4.5 4.25a.75.75 0 01-1.06-.02z" clip-rule="evenodd" />
              </svg>
            </span>
            @endif
          </nav>
        </div>
      </div>
    </div>
  </div>
</main>
@endsection

@push('scripts')
<!-- AOS Animation Library -->
<script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
<script>
  AOS.init({
    duration: 800,
    easing: 'ease-in-out',
    once: true,
    mirror: false
  });
</script>
@endpush