@props([
'images' => [], // Array of images: [['image' => 'path', 'link' => 'url', 'alt' => 'text'], ...]
'autoplayInterval' => 5000, // milliseconds
'dismissible' => true,
'height' => 'h-32', // h-24, h-32, h-40 untuk hero section
])

@php
// Default images jika tidak ada yang dikirim
$defaultImages = [
[
'image' => asset('assets/images/banner-landing.png'),
'link' => '#layanan',
'alt' => 'Promosi Koperasi',
],
];
$slides = !empty($images) ? $images : $defaultImages;
@endphp

<div x-data="{
    currentSlide: 0,
    totalSlides: {{ count($slides) }},
    autoplayInterval: null,
    isDragging: false,
    startPos: 0,
    currentTranslate: 0,
    prevTranslate: 0,
    show: true,
    
    init() {
        // Autoplay sementara dinonaktifkan
        // this.startAutoplay();
    },
    
    next() {
        this.currentSlide = (this.currentSlide + 1) % this.totalSlides;
    },
    
    prev() {
        this.currentSlide = (this.currentSlide - 1 + this.totalSlides) % this.totalSlides;
    },
    
    goToSlide(index) {
        this.currentSlide = index;
    },
    
    startAutoplay() {
        // Autoplay sementara dinonaktifkan
        // this.autoplayInterval = setInterval(() => {
        //     if (!this.isDragging) {
        //         this.next();
        //     }
        // }, {{ $autoplayInterval }});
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
        
        if (movedBy < -50) {
            this.next();
        } else if (movedBy > 50) {
            this.prev();
        }
        
        this.currentTranslate = 0;
        this.prevTranslate = 0;
        this.resetAutoplay();
    }
}"
  x-show="show"
  x-transition:enter="transition ease-out duration-300"
  x-transition:enter-start="opacity-0"
  x-transition:enter-end="opacity-100"
  x-transition:leave="transition ease-in duration-200"
  x-transition:leave-start="opacity-100"
  x-transition:leave-end="opacity-0"
  class="relative isolate overflow-hidden rounded-xl {{ $height }}"
  @mouseenter="stopAutoplay()"
  @mouseleave="resetAutoplay()">

  <!-- Gradient Blur Effects (matching hero section - evenly distributed) -->
  <!-- Left side blur -->
  <!-- <div class="absolute inset-x-0 top-1/2 -z-10 -translate-y-1/2 transform-gpu overflow-hidden opacity-30 blur-3xl" aria-hidden="true">
    <div class="ml-[-10rem] aspect-[1313/771] w-[50rem] bg-gradient-to-tr from-red-400 to-red-600"
      style="clip-path: polygon(74.1% 44.1%, 100% 61.6%, 97.5% 26.9%, 85.5% 0.1%, 80.7% 2%, 72.5% 32.5%, 60.2% 62.4%, 52.4% 68.1%, 47.5% 58.3%, 45.2% 34.5%, 27.5% 76.7%, 0.1% 64.9%, 17.9% 100%, 27.6% 76.8%, 76.1% 97.7%, 74.1% 44.1%)">
    </div>
  </div> -->
  <!-- Right side blur -->
  <!-- <div class="absolute inset-x-0 top-1/2 -z-10 -translate-y-1/2 transform-gpu overflow-hidden opacity-30 blur-3xl flex justify-end" aria-hidden="true">
    <div class="mr-[-10rem] aspect-[1313/771] w-[50rem] bg-gradient-to-tr from-red-400 to-red-600"
      style="clip-path: polygon(74.1% 44.1%, 100% 61.6%, 97.5% 26.9%, 85.5% 0.1%, 80.7% 2%, 72.5% 32.5%, 60.2% 62.4%, 52.4% 68.1%, 47.5% 58.3%, 45.2% 34.5%, 27.5% 76.7%, 0.1% 64.9%, 17.9% 100%, 27.6% 76.8%, 76.1% 97.7%, 74.1% 44.1%)">
    </div>
  </div> -->
  <!-- Center blur -->
  <!-- <div class="absolute inset-x-0 top-0 -z-10 flex transform-gpu overflow-hidden pt-2 opacity-25 blur-3xl justify-center" aria-hidden="true">
    <div class="aspect-[1313/771] w-[40rem] flex-none origin-center rotate-[30deg] bg-gradient-to-tr from-red-400 to-red-600"
      style="clip-path: polygon(74.1% 44.1%, 100% 61.6%, 97.5% 26.9%, 85.5% 0.1%, 80.7% 2%, 72.5% 32.5%, 60.2% 62.4%, 52.4% 68.1%, 47.5% 58.3%, 45.2% 34.5%, 27.5% 76.7%, 0.1% 64.9%, 17.9% 100%, 27.6% 76.8%, 76.1% 97.7%, 74.1% 44.1%)">
    </div>
  </div> -->

  <!-- Carousel Container -->
  <div class="relative h-full w-full overflow-hidden rounded-xl"
    @mousedown="handleTouchStart($event)"
    @mousemove="handleTouchMove($event)"
    @mouseup="handleTouchEnd()"
    @mouseleave="handleTouchEnd()"
    @touchstart="handleTouchStart($event)"
    @touchmove="handleTouchMove($event)"
    @touchend="handleTouchEnd()">

    <!-- Slides -->
    <div class="flex h-full transition-transform duration-500 ease-out"
      :style="`transform: translateX(-${currentSlide * 100}%)`"
      :class="isDragging ? 'transition-none' : ''">
      @foreach($slides as $index => $slide)
      <div class="relative h-full w-full flex-shrink-0">
        <a href="{{ $slide['link'] ?? '#' }}"
          class="block h-full w-full">
          <img src="{{ $slide['image'] }}"
            alt="{{ $slide['alt'] ?? 'Promosi' }}"
            class="h-full w-full rounded-xl object-contain transition-transform duration-300 hover:scale-105"
            loading="{{ $index === 0 ? 'eager' : 'lazy' }}">
        </a>
      </div>
      @endforeach
    </div>
  </div>

  {{-- Navigation arrows & indicators sementara dinonaktifkan --}}
  {{--
  @if(count($slides) > 1)
      <button type="button"
              @click="prev(); resetAutoplay();"
              class="absolute left-2 top-1/2 -translate-y-1/2 rounded-full bg-gray-900/50 dark:bg-white/20 p-1.5 text-white backdrop-blur-sm transition-all hover:bg-gray-900/70 dark:hover:bg-white/30 focus:outline-none focus:ring-2 focus:ring-gray-900/50 dark:focus:ring-white/50"
              aria-label="Slide sebelumnya">
          <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5" />
          </svg>
      </button>

      <button type="button"
              @click="next(); resetAutoplay();"
              class="absolute right-2 top-1/2 -translate-y-1/2 rounded-full bg-gray-900/50 dark:bg-white/20 p-1.5 text-white backdrop-blur-sm transition-all hover:bg-gray-900/70 dark:hover:bg-white/30 focus:outline-none focus:ring-2 focus:ring-gray-900/50 dark:focus:ring-white/50"
              aria-label="Slide berikutnya">
          <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
          </svg>
      </button>

      <div class="absolute bottom-2 left-1/2 -translate-x-1/2 flex gap-1.5">
          @foreach($slides as $index => $slide)
              <button type="button"
                      @click="goToSlide({{ $index }}); resetAutoplay();"
  class="rounded-full transition-all focus:outline-none focus:ring-2 focus:ring-gray-900/50 dark:focus:ring-white/50"
  :class="currentSlide === {{ $index }} ? 'h-1.5 w-6 bg-gray-900 dark:bg-white' : 'h-1.5 w-1.5 bg-gray-900/50 dark:bg-white/50 hover:bg-gray-900/75 dark:hover:bg-white/75'"
  aria-label="Go to slide {{ $index + 1 }}">
  </button>
  @endforeach
</div>
@endif
--}}

<!-- Close Button (Smaller) -->
@if($dismissible)
<button type="button"
  @click="show = false"
  class="absolute right-2 top-2 rounded-md bg-gray-900/50 dark:bg-black/30 p-1.5 text-white backdrop-blur-sm transition-all hover:bg-gray-900/70 dark:hover:bg-black/50 focus:outline-none focus:ring-2 focus:ring-gray-900/50 dark:focus:ring-white/50"
  aria-label="Tutup banner">
  <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
  </svg>
</button>
@endif
</div>