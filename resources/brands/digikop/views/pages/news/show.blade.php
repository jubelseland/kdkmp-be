@extends('layouts.app')

@section('title', $article->title . ' - KPRI KORPRI Banten')
@section('meta_description', \Illuminate\Support\Str::limit($article->excerpt, 160))
@section('og_type', 'article')
@if($article->featured_image)
@section('og_image', $article->featured_image_url)
@endif

@push('meta')
<meta property="article:published_time" content="{{ $article->published_at?->toAtomString() }}">
<meta property="article:section" content="{{ $article->category }}">
<script type="application/ld+json">{!! json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'NewsArticle',
    'headline' => $article->title,
    'datePublished' => $article->published_at?->toAtomString(),
    'dateModified' => $article->updated_at?->toAtomString(),
    'image' => [$article->featured_image ? $article->featured_image_url : asset('assets/images/og-kpri.jpg')],
    'author' => ['@type' => 'Person', 'name' => $article->author->name],
    'publisher' => ['@type' => 'Organization', 'name' => 'KPRI KORPRI Banten', 'logo' => ['@type' => 'ImageObject', 'url' => asset('assets/logos/logo-digikop-512.png')]],
    'mainEntityOfPage' => route('news.show', $article->slug),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
@endpush

@section('content')
@php
$shareUrl = route('news.show', $article->slug);
$share = [
    'wa' => 'https://wa.me/?text='.urlencode($article->title.' - '.$shareUrl),
    'fb' => 'https://www.facebook.com/sharer/sharer.php?u='.urlencode($shareUrl),
];
$cover = $article->featured_image ? $article->featured_image_url : asset('assets/images/pengukuhan-penyerahan-panji.webp');
@endphp

<article class="bg-white pb-16 pt-28 sm:pb-24 sm:pt-32">
  {{-- Lebar isi (72rem) sama dengan pill navbar saat di-scroll --}}
  <div class="mx-auto max-w-[75rem] px-6">
    <nav aria-label="Jejak halaman" data-reveal>
      <ol class="flex flex-wrap items-center gap-2 text-base font-medium text-slate-700">
        <li><a href="{{ route('home') }}" class="underline-offset-4 hover:text-[#0b3a6e] hover:underline">Beranda</a></li>
        <li aria-hidden="true">/</li>
        <li><a href="{{ route('news.index') }}" class="underline-offset-4 hover:text-[#0b3a6e] hover:underline">Berita</a></li>
      </ol>
    </nav>

    <header data-reveal data-reveal-delay="80" class="mt-6">
      <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-base text-slate-700">
        @if($article->category)
        <span class="rounded-md bg-[#d6e5f6] px-3 py-1 text-sm font-semibold text-[#0b3a6e]">{{ $article->category }}</span>
        @endif
        <time datetime="{{ $article->published_at?->format('Y-m-d') }}">{{ $article->formatted_published_date }}</time>
        <span aria-hidden="true">·</span>
        <span>{{ $article->reading_time }} menit baca</span>
      </div>
      <h1 class="mt-5 max-w-4xl text-balance text-4xl font-bold tracking-tight text-[#0b3a6e] sm:text-5xl sm:leading-[1.12]">{{ $article->title }}</h1>
      <p class="mt-4 text-lg text-slate-700">Ditulis oleh {{ $article->author->name }}</p>
    </header>

    <img data-reveal src="{{ $cover }}" alt="" width="1200" height="675" class="mt-10 aspect-[16/9] max-h-[28rem] w-full rounded-2xl object-cover lg:aspect-[21/9]">

    {{-- Isi artikel dari panel admin; gaya heading, daftar, dan kutipan dipasang lewat kelas anak --}}
    <div class="mt-10 max-w-4xl text-xl leading-9 text-slate-800
      [&_p]:mt-5 [&_h2]:mt-12 [&_h2]:text-3xl [&_h2]:font-bold [&_h2]:leading-9 [&_h2]:text-[#0b3a6e]
      [&_h3]:mt-8 [&_h3]:text-2xl [&_h3]:font-bold [&_h3]:text-[#0b3a6e]
      [&_ul]:mt-5 [&_ul]:list-disc [&_ul]:pl-6 [&_ol]:mt-5 [&_ol]:list-decimal [&_ol]:pl-6 [&_li]:mt-2
      [&_blockquote]:mt-8 [&_blockquote]:rounded-xl [&_blockquote]:border-l-4 [&_blockquote]:border-[#0b3a6e] [&_blockquote]:bg-[#eaf1f9] [&_blockquote]:px-6 [&_blockquote]:py-5 [&_blockquote]:font-medium
      [&_a]:font-semibold [&_a]:text-[#1a5fad] [&_a]:underline [&_img]:mt-8 [&_img]:rounded-2xl [&_>:first-child]:mt-0">
      {!! $article->content !!}
    </div>

    <div class="mt-12 flex max-w-4xl items-center gap-3 border-t border-[#cfdced] pt-6">
      <p class="mr-1 flex items-center gap-2 text-lg font-bold text-[#0b3a6e]">
        <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/>
          <path d="m8.6 13.5 6.8 4M15.4 6.5l-6.8 4"/>
        </svg>
        Bagikan
      </p>
      <a href="{{ $share['wa'] }}" target="_blank" rel="noopener noreferrer" aria-label="Bagikan lewat WhatsApp"
        class="flex size-12 items-center justify-center rounded-full bg-[#25D366] text-white shadow-md transition hover:scale-110 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#25D366]">
        <svg class="size-7" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981zm11.387-5.464c-.074-.124-.272-.198-.57-.347-.297-.149-1.758-.868-2.031-.967-.272-.099-.47-.149-.669.149-.198.297-.768.967-.941 1.165-.173.198-.347.223-.644.074-.297-.149-1.255-.462-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.297-.347.446-.521.151-.172.2-.296.3-.495.099-.198.05-.372-.025-.521-.075-.148-.669-1.611-.916-2.206-.242-.579-.487-.501-.669-.51l-.57-.01c-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.095 3.2 5.076 4.487.709.306 1.263.489 1.694.626.712.226 1.36.194 1.872.118.571-.085 1.758-.719 2.006-1.413.248-.695.248-1.29.173-1.414z"/></svg>
      </a>
      <a href="{{ $share['fb'] }}" target="_blank" rel="noopener noreferrer" aria-label="Bagikan lewat Facebook"
        class="flex size-12 items-center justify-center rounded-full bg-[#1877F2] text-white shadow-md transition hover:scale-110 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#1877F2]">
        <svg class="size-7" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg>
      </a>
    </div>
  </div>
</article>

@if($relatedArticles->isNotEmpty())
<section class="relative isolate overflow-hidden bg-white py-16 sm:py-24" aria-labelledby="lainnya">
  <img src="{{ asset('assets/images/ornamen-korpri.webp') }}" alt="" width="1000" height="989" loading="lazy"
    class="pointer-events-none absolute -z-10 max-w-none -right-28 top-6 w-[30rem] opacity-[0.13]" aria-hidden="true">

  <div class="mx-auto max-w-[75rem] px-6">
    <div class="mx-auto max-w-2xl text-center">
      <h2 id="lainnya" class="text-3xl font-bold tracking-tight text-[#0b3a6e] sm:text-4xl">Berita lainnya</h2>
      <p class="mt-3 text-lg leading-8 text-slate-700">Informasi kegiatan dan catatan layanan KPRI KORPRI Banten.</p>
    </div>

    <div class="mt-12 grid gap-8 md:grid-cols-3">
      @foreach($relatedArticles as $related)
      <a href="{{ $related['link'] }}" class="group block">
        <img src="{{ $related['image'] }}" alt="" width="800" height="450" loading="lazy" class="aspect-[4/3] w-full rounded-2xl object-cover">
        <p class="mt-4 text-sm font-semibold text-[#8a6d10]">{{ $related['category'] }}</p>
        <h3 class="mt-1 text-xl font-bold leading-7 text-[#0b3a6e] group-hover:text-[#1a5fad]">{{ $related['title'] }}</h3>
        <time class="mt-2 block text-base text-slate-700" datetime="{{ $related['date'] }}">{{ $related['date_display'] }}</time>
      </a>
      @endforeach
    </div>

    <div class="mt-12 text-center">
      <a href="{{ route('news.index') }}" class="inline-flex h-12 items-center rounded-md bg-[#0b3a6e] px-6 text-base font-semibold text-white transition hover:bg-[#072845]">Lihat semua berita</a>
    </div>
  </div>
</section>
@endif
@endsection
