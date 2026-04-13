@extends('layouts.app')

@section('title', $article->title . ' - Portal Koperasi Umum Kabupaten Tangerang')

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
        <a href="{{ route('news.index') }}" class="flex items-center gap-x-2 text-gray-500 dark:text-gray-400 hover:text-[#A72283] dark:hover:text-purple-300 transition-colors">
          <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 7.5h1.5m-1.5 3h1.5m-7.5 3h7.5m-7.5 3h7.5m3-9h3.375c.621 0 1.125.504 1.125 1.125V18a2.25 2.25 0 01-2.25 2.25M16.5 7.5V18a2.25 2.25 0 002.25 2.25M16.5 7.5V4.875c0-.621-.504-1.125-1.125-1.125H4.125C3.504 3.75 3 4.254 3 4.875V18a2.25 2.25 0 002.25 2.25h13.5M6 7.5h3v3H6v-3z" />
          </svg>
          <span>Berita</span>
        </a>
        <svg class="h-4 w-4 text-gray-400" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
        </svg>
      </li>
      <li class="flex items-center gap-x-2">
        <span class="text-[#A72283] dark:text-purple-300 font-medium line-clamp-1">{{ Str::limit($article->title, 50) }}</span>
      </li>
    </ol>
  </div>
</nav>
@endsection

@section('content')

<!-- Article Content -->
<div class="bg-gray-50 dark:bg-gray-900 py-12">
  <div class="mx-auto max-w-7xl px-6 lg:px-8">
    <div class="max-w-4xl mx-auto">
      <!-- Article Header -->
      <article class="bg-white dark:bg-gray-800 rounded-2xl shadow-lg overflow-hidden" data-aos="fade-up">
        <!-- Category & Meta Info -->
        <div class="px-6 sm:px-8 pt-8">
          <div class="flex items-center justify-between mb-4">
            <span class="inline-flex items-center gap-x-1.5 px-3 py-1 rounded-full text-xs font-semibold 
                          bg-purple-50 text-[#A72283] dark:bg-purple-900/30 dark:text-purple-300 border border-purple-100 dark:border-purple-800">
              <svg class="h-3.5 w-3.5 text-[#A72283] dark:text-purple-300" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 5.25h15m-15 4.5h15m-15 4.5H12" />
              </svg>
              <span>{{ $article->category }}</span>
            </span>
            <div class="flex items-center text-sm text-gray-500 dark:text-gray-400">
              <svg class="w-5 h-5 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
              </svg>
              {{ number_format($article->views) }} views
            </div>
          </div>

          <!-- Title -->
          <h1 class="text-3xl sm:text-4xl font-bold text-gray-900 dark:text-white mb-4">
            {{ $article->title }}
          </h1>

          <!-- Author & Date -->
          <div class="flex items-center space-x-4 pb-6 border-b border-gray-200 dark:border-gray-700">
            <img src="https://images.unsplash.com/photo-1519244703995-f4e0f30006d5?ixlib=rb-1.2.1&ixid=eyJhcHBfaWQiOjEyMDd9&auto=format&fit=facearea&facepad=2&w=256&h=256&q=80"
              alt="{{ $article->author->name }}"
              class="w-12 h-12 rounded-full">
            <div>
              <p class="text-sm font-medium text-gray-900 dark:text-white">{{ $article->author->name }}</p>
              <div class="flex items-center text-sm text-gray-500 dark:text-gray-400">
                <time datetime="{{ $article->published_at?->format('Y-m-d') }}">
                  {{ $article->formatted_published_date }}
                </time>
                <span class="mx-2">•</span>
                <span>{{ $article->reading_time }} menit baca</span>
              </div>
            </div>
          </div>
        </div>

        <!-- Featured Image -->
        @if($article->featured_image)
        <div class="px-6 sm:px-8 py-8">
          <img src="{{ url('storage/' . $article->featured_image) }}"
            alt="{{ $article->title }}"
            class="w-full h-auto rounded-xl">
        </div>
        @endif

        <!-- Article Content -->
        <div class="px-6 sm:px-8 pb-8">
          <div class="prose prose-lg dark:prose-invert max-w-none">
            {!! $article->content !!}
          </div>
        </div>

        <!-- Share Buttons -->
        <div class="px-6 sm:px-8 pb-8 border-t border-gray-200 dark:border-gray-700 pt-6">
          <div class="flex items-center justify-between">
            <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Bagikan Artikel</h3>
            <div class="flex space-x-3">
              <!-- Facebook -->
              <a href="https://www.facebook.com/sharer/sharer.php?u={{ urlencode(route('news.show', $article->slug)) }}"
                target="_blank"
                class="inline-flex items-center justify-center w-10 h-10 rounded-full bg-blue-600 text-white hover:bg-blue-700 transition-colors">
                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24">
                  <path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z" />
                </svg>
              </a>
              <!-- Twitter -->
              <a href="https://twitter.com/intent/tweet?url={{ urlencode(route('news.show', $article->slug)) }}&text={{ urlencode($article->title) }}"
                target="_blank"
                class="inline-flex items-center justify-center w-10 h-10 rounded-full bg-sky-500 text-white hover:bg-sky-600 transition-colors">
                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24">
                  <path d="M23.953 4.57a10 10 0 01-2.825.775 4.958 4.958 0 002.163-2.723c-.951.555-2.005.959-3.127 1.184a4.92 4.92 0 00-8.384 4.482C7.69 8.095 4.067 6.13 1.64 3.162a4.822 4.822 0 00-.666 2.475c0 1.71.87 3.213 2.188 4.096a4.904 4.904 0 01-2.228-.616v.06a4.923 4.923 0 003.946 4.827 4.996 4.996 0 01-2.212.085 4.936 4.936 0 004.604 3.417 9.867 9.867 0 01-6.102 2.105c-.39 0-.779-.023-1.17-.067a13.995 13.995 0 007.557 2.209c9.053 0 13.998-7.496 13.998-13.985 0-.21 0-.42-.015-.63A9.935 9.935 0 0024 4.59z" />
                </svg>
              </a>
              <!-- WhatsApp -->
              <a href="https://wa.me/?text={{ urlencode($article->title . ' - ' . route('news.show', $article->slug)) }}"
                target="_blank"
                class="inline-flex items-center justify-center w-10 h-10 rounded-full bg-green-600 text-white hover:bg-green-700 transition-colors">
                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24">
                  <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z" />
                </svg>
              </a>
            </div>
          </div>
        </div>
      </article>

      <!-- Related Articles -->
      @if($relatedArticles->count() > 0)
      <div class="mt-12" data-aos="fade-up" data-aos-delay="100">
        <h2 class="text-2xl font-bold text-gray-900 dark:text-white mb-6">Artikel Terkait</h2>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
          @foreach($relatedArticles as $related)
          <article class="group bg-white dark:bg-gray-800 rounded-xl shadow-md overflow-hidden hover:shadow-xl transition-shadow">
            <a href="{{ $related['link'] }}" class="block">
              <div class="aspect-w-16 aspect-h-9 bg-gray-200 dark:bg-gray-700">
                <img src="{{ $related['image'] }}"
                  alt="{{ $related['title'] }}"
                  class="w-full h-48 object-cover group-hover:scale-105 transition-transform duration-300">
              </div>
              <div class="p-4">
                <div class="flex items-center justify-between mb-2">
                  <span class="text-xs font-medium text-primary-600 dark:text-primary-400">
                    {{ $related['category'] }}
                  </span>
                  <time class="text-xs text-gray-500 dark:text-gray-400">
                    {{ $related['date_display'] }}
                  </time>
                </div>
                <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-2 group-hover:text-primary-600 dark:group-hover:text-primary-400 transition-colors line-clamp-2">
                  {{ $related['title'] }}
                </h3>
                <p class="text-sm text-gray-600 dark:text-gray-300 line-clamp-2">
                  {{ $related['excerpt'] }}
                </p>
              </div>
            </a>
          </article>
          @endforeach
        </div>
      </div>
      @endif
    </div>
  </div>
</div>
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