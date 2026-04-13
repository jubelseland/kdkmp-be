@php
// Data artikel default - bisa di-override dengan prop :articles
$defaultArticles = [
[
'image' => 'https://images.unsplash.com/photo-1554224155-8d04cb21cd6c?ixlib=rb-4.0.3&auto=format&fit=crop&w=3603&q=80',
'date' => '2024-11-01',
'date_display' => '1 Nov 2024',
'category' => 'Tips Koperasi',
'title' => 'Cara Mengembangkan Usaha Koperasi di Era Digital',
'excerpt' => 'Pelajari strategi efektif untuk mengembangkan koperasi Anda menggunakan teknologi digital dan platform online modern.',
'author_name' => 'Ahmad Santoso',
'author_role' => 'Manager Koperasi',
'author_image' => 'https://images.unsplash.com/photo-1519244703995-f4e0f30006d5?ixlib=rb-1.2.1&ixid=eyJhcHBfaWQiOjEyMDd9&auto=format&fit=facearea&facepad=2&w=256&h=256&q=80',
'views' => 1245,
'link' => '#'
],
[
'image' => 'https://images.unsplash.com/photo-1559526324-4b87b5e36e44?ixlib=rb-4.0.3&auto=format&fit=crop&w=3603&q=80',
'date' => '2024-10-28',
'date_display' => '28 Okt 2024',
'category' => 'Keuangan',
'title' => 'Panduan Mengelola Simpan Pinjam yang Sehat',
'excerpt' => 'Tips mengelola keuangan koperasi dengan baik, mulai dari pencatatan hingga pelaporan yang transparan untuk anggota.',
'author_name' => 'Siti Rahayu',
'author_role' => 'Bendahara Koperasi',
'author_image' => 'https://images.unsplash.com/photo-1494790108377-be9c29b29330?ixlib=rb-1.2.1&ixid=eyJhcHBfaWQiOjEyMDd9&auto=format&fit=facearea&facepad=2&w=256&h=256&q=80',
'views' => 892,
'link' => '#'
],
[
'image' => 'https://images.unsplash.com/photo-1522071820081-009f0129c71c?ixlib=rb-4.0.3&auto=format&fit=crop&w=3603&q=80',
'date' => '2024-10-20',
'date_display' => '20 Okt 2024',
'category' => 'Komunitas',
'title' => 'Membangun Solidaritas Antar Anggota Koperasi',
'excerpt' => 'Strategi membangun komunitas yang solid dan saling mendukung di lingkungan koperasi untuk kesuksesan bersama.',
'author_name' => 'Budi Prasetyo',
'author_role' => 'Ketua Koperasi',
'author_image' => 'https://images.unsplash.com/photo-1472099645785-5658abf4ff4e?ixlib=rb-1.2.1&ixid=eyJhcHBfaWQiOjEyMDd9&auto=format&fit=facearea&facepad=2&w=256&h=256&q=80',
'views' => 2341,
'link' => '#'
],
[
'image' => 'https://images.unsplash.com/photo-1556761175-b413da4baf72?ixlib=rb-4.0.3&auto=format&fit=crop&w=3603&q=80',
'date' => '2024-10-15',
'date_display' => '15 Okt 2024',
'category' => 'Teknologi',
'title' => 'Digitalisasi Layanan Koperasi untuk Masa Depan',
'excerpt' => 'Implementasi teknologi digital dalam operasional koperasi untuk meningkatkan efisiensi dan jangkauan layanan kepada anggota.',
'author_name' => 'Rina Kusuma',
'author_role' => 'IT Manager',
'author_image' => 'https://images.unsplash.com/photo-1438761681033-6461ffad8d80?ixlib=rb-1.2.1&ixid=eyJhcHBfaWQiOjEyMDd9&auto=format&fit=facearea&facepad=2&w=256&h=256&q=80',
'views' => 1567,
'link' => '#'
],
[
'image' => 'https://images.unsplash.com/photo-1573164713714-d95e436ab8d6?ixlib=rb-4.0.3&auto=format&fit=crop&w=3603&q=80',
'date' => '2024-10-10',
'date_display' => '10 Okt 2024',
'category' => 'Edukasi',
'title' => 'Workshop Keuangan untuk Anggota Koperasi',
'excerpt' => 'Program pelatihan literasi keuangan untuk meningkatkan pemahaman anggota dalam mengelola keuangan pribadi dan usaha.',
'author_name' => 'Dedi Firmansyah',
'author_role' => 'Fasilitator',
'author_image' => 'https://images.unsplash.com/photo-1507003211169-0a1dd7228f2d?ixlib=rb-1.2.1&ixid=eyJhcHBfaWQiOjEyMDd9&auto=format&fit=facearea&facepad=2&w=256&h=256&q=80',
'views' => 3102,
'link' => '#'
],
[
'image' => 'https://images.unsplash.com/photo-1542744173-8e7e53415bb0?ixlib=rb-4.0.3&auto=format&fit=crop&w=3603&q=80',
'date' => '2024-10-05',
'date_display' => '5 Okt 2024',
'category' => 'Bisnis',
'title' => 'Strategi Pengembangan Usaha Mikro Melalui Koperasi',
'excerpt' => 'Panduan praktis mengembangkan usaha mikro dengan memanfaatkan fasilitas dan jaringan koperasi untuk pertumbuhan berkelanjutan.',
'author_name' => 'Hendra Wijaya',
'author_role' => 'Business Consultant',
'author_image' => 'https://images.unsplash.com/photo-1519244703995-f4e0f30006d5?ixlib=rb-1.2.1&ixid=eyJhcHBfaWQiOjEyMDd9&auto=format&fit=facearea&facepad=2&w=256&h=256&q=80',
'views' => 1876,
'link' => '#'
],
];

$articles = $articles ?? $defaultArticles;
$viewAllLink = $viewAllLink ?? '#';
@endphp

<div class="bg-white dark:bg-gray-900 py-12 sm:py-16 transition-colors">
  <div class="mx-auto max-w-7xl px-6 lg:px-8">
    <!-- Header -->
    <div class="mx-auto max-w-2xl lg:max-w-none">
      <div class="flex items-center justify-between">
        <div class="max-w-2xl">
          <h2 class="text-3xl font-bold tracking-tight text-gray-900 dark:text-white sm:text-4xl">
            Artikel & Berita
          </h2>
          <p class="mt-2 text-lg leading-8 text-gray-600 dark:text-gray-300">
            Pelajari tips dan informasi terbaru seputar pengelolaan koperasi dan kesejahteraan anggota.
          </p>
        </div>
        <div class="hidden lg:block">
          <a href="{{ $viewAllLink }}"
            class="flex items-center gap-x-2 px-5 py-2.5 text-sm font-semibold text-[#A72283] dark:text-purple-300 bg-purple-50 dark:bg-gray-800 rounded-lg shadow-sm hover:bg-purple-100 dark:hover:bg-gray-700 hover:shadow-md transition-all duration-300 group">
            <span>Lihat Semua</span>
            <svg class="h-4 w-4 transition-transform group-hover:translate-x-1"
              fill="none"
              viewBox="0 0 24 24"
              stroke-width="2"
              stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
            </svg>
          </a>
        </div>
      </div>
    </div>

    <!-- Articles Carousel -->
    <div class="relative mt-16" x-data="{
      currentSlide: 0,
      totalSlides: {{ count($articles) }},
      itemsPerView: 3,
      autoplayInterval: null,
      isDragging: false,
      startPos: 0,
      currentTranslate: 0,
      prevTranslate: 0,
      
      init() {
        this.updateItemsPerView();
        window.addEventListener('resize', () => this.updateItemsPerView());
        this.startAutoplay();
      },
      
      updateItemsPerView() {
        if (window.innerWidth >= 1024) {
          this.itemsPerView = 3;
        } else if (window.innerWidth >= 768) {
          this.itemsPerView = 2;
        } else {
          this.itemsPerView = 1;
        }
      },
      
      get maxSlide() {
        return Math.max(0, this.totalSlides - this.itemsPerView);
      },
      
      next() {
        this.currentSlide = this.currentSlide >= this.maxSlide ? 0 : this.currentSlide + 1;
      },
      
      prev() {
        this.currentSlide = this.currentSlide <= 0 ? this.maxSlide : this.currentSlide - 1;
      },
      
      // Autoplay
      startAutoplay() {
        this.autoplayInterval = setInterval(() => {
          if (!this.isDragging) {
            this.next();
          }
        }, 5000); // 5 detik
      },
      
      stopAutoplay() {
        if (this.autoplayInterval) {
          clearInterval(this.autoplayInterval);
        }
      },
      
      resetAutoplay() {
        this.stopAutoplay();
        this.startAutoplay();
      },
      
      // Touch/Drag events
      handleTouchStart(e) {
        this.isDragging = true;
        this.startPos = e.type.includes('mouse') ? e.pageX : e.touches[0].clientX;
        this.stopAutoplay();
      },
      
      handleTouchMove(e) {
        if (!this.isDragging) return;
        const currentPosition = e.type.includes('mouse') ? e.pageX : e.touches[0].clientX;
        this.currentTranslate = this.prevTranslate + currentPosition - this.startPos;
      },
      
      handleTouchEnd() {
        if (!this.isDragging) return;
        this.isDragging = false;
        const movedBy = this.currentTranslate - this.prevTranslate;
        
        // Threshold untuk slide (50px)
        if (movedBy < -50 && this.currentSlide < this.maxSlide) {
          this.next();
        } else if (movedBy > 50 && this.currentSlide > 0) {
          this.prev();
        }
        
        this.currentTranslate = 0;
        this.prevTranslate = 0;
        this.resetAutoplay();
      }
    }"
      @mouseenter="stopAutoplay()"
      @mouseleave="resetAutoplay()">

      <!-- Slider Container -->
      <div class="overflow-hidden cursor-grab active:cursor-grabbing"
        @mousedown="handleTouchStart($event)"
        @mousemove="handleTouchMove($event)"
        @mouseup="handleTouchEnd()"
        @mouseleave="handleTouchEnd()"
        @touchstart="handleTouchStart($event)"
        @touchmove="handleTouchMove($event)"
        @touchend="handleTouchEnd()">
        <div class="flex transition-transform duration-500 ease-out select-none"
          :style="`transform: translateX(-${currentSlide * (100 / itemsPerView)}%)`"
          :class="isDragging ? 'transition-none' : ''">
          @foreach($articles as $index => $article)
          <article class="flex-shrink-0 flex flex-col items-start justify-between px-4"
            :style="`width: ${100 / itemsPerView}%`">
            <!-- Image -->
            <div class="relative w-full">
              <img src="{{ $article['image'] }}"
                alt="{{ $article['title'] }}"
                loading="lazy"
                class="aspect-[16/9] w-full rounded-2xl bg-gray-100 dark:bg-gray-800 object-cover sm:aspect-[2/1] lg:aspect-[3/2]">
              <div class="absolute inset-0 rounded-2xl ring-1 ring-inset ring-gray-900/10 dark:ring-white/10"></div>
            </div>

            <!-- Content -->
            <div class="max-w-xl">
              <!-- Meta -->
              <div class="mt-8 flex items-center justify-between text-xs">
                <div class="flex items-center gap-x-4">
                  <time datetime="{{ $article['date'] }}"
                    class="text-gray-500 dark:text-gray-400">
                    {{ $article['date_display'] }}
                  </time>
                  <a href="{{ $article['link'] }}"
                    class="relative z-10 rounded-full bg-gray-50 dark:bg-gray-800 px-3 py-1.5 font-medium text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors">
                    {{ $article['category'] }}
                  </a>
                </div>
                <div class="flex items-center gap-x-1.5 text-gray-500 dark:text-gray-400">
                  <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                  </svg>
                  <span class="font-medium">{{ number_format($article['views']) }}</span>
                </div>
              </div>

              <!-- Title & Excerpt -->
              <div class="group relative">
                <h3 class="mt-3 text-lg font-semibold leading-6 text-gray-900 dark:text-white group-hover:text-[#A72283] dark:group-hover:text-purple-300 transition-colors">
                  <a href="{{ $article['link'] }}">
                    <span class="absolute inset-0"></span>
                    {{ $article['title'] }}
                  </a>
                </h3>
                <p class="mt-5 line-clamp-3 text-sm leading-6 text-gray-600 dark:text-gray-300">
                  {{ $article['excerpt'] }}
                </p>
              </div>

              <!-- Author & CTA -->
              <div class="relative mt-8 flex items-center justify-between gap-x-4">
                <!-- Author Info -->
                <div class="flex items-center gap-x-4">
                  <img src="{{ $article['author_image'] }}"
                    alt="{{ $article['author_name'] }}"
                    loading="lazy"
                    class="h-10 w-10 rounded-full bg-gray-100 dark:bg-gray-800">
                  <div class="text-sm leading-6">
                    <p class="font-semibold text-gray-900 dark:text-white">
                      {{ $article['author_name'] }}
                    </p>
                    <p class="text-gray-600 dark:text-gray-400">
                      {{ $article['author_role'] }}
                    </p>
                  </div>
                </div>

                <!-- Read More CTA -->
                <a href="{{ $article['link'] }}"
                  class="relative z-10 flex items-center gap-x-2 px-4 py-2 text-sm font-semibold text-[#A72283] dark:text-purple-300 bg-purple-50 dark:bg-gray-800 rounded-lg shadow-sm hover:bg-purple-100 dark:hover:bg-gray-700 hover:shadow-md hover:scale-105 transition-all duration-300 group/cta">
                  <span>Baca</span>
                  <svg class="h-4 w-4 transition-transform group-hover/cta:translate-x-1"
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
      </div>

      <!-- Dots Pagination -->
      <div class="flex justify-center gap-x-2 mt-8">
        <template x-for="(dot, index) in (maxSlide + 1)" :key="index">
          <button @click="currentSlide = index; resetAutoplay()"
            class="h-2 w-2 rounded-full transition-all duration-300"
            :class="currentSlide === index ? 'bg-[#A72283] dark:bg-purple-300 w-8' : 'bg-gray-300 dark:bg-gray-600 hover:bg-gray-400 dark:hover:bg-gray-500'"
            :aria-label="'Go to slide ' + (index + 1)">
          </button>
        </template>
      </div>
    </div>

    <!-- Mobile View All Button -->
    <div class="mt-12 flex justify-center lg:hidden">
      <a href="{{ $viewAllLink }}"
        class="flex items-center gap-x-2 px-6 py-3 text-sm font-semibold text-[#A72283] dark:text-purple-300 bg-purple-50 dark:bg-gray-800 rounded-lg shadow-sm hover:bg-purple-100 dark:hover:bg-gray-700 hover:shadow-md transition-all duration-300 group">
        <span>Lihat Semua Artikel</span>
        <svg class="h-4 w-4 transition-transform group-hover:translate-x-1"
          fill="none"
          viewBox="0 0 24 24"
          stroke-width="2"
          stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
        </svg>
      </a>
    </div>
  </div>
</div>