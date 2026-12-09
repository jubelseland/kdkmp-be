@extends('layouts.hub')

@section('title', 'Artikel & Berita – Koperasi Hub')
@section('meta_description', 'Kabar, pengumuman, dan catatan kegiatan koperasi dari Koperasi Hub.')

@section('content')
@php
$active = request('category', 'all');
$chip = fn (bool $on) => $on
    ? 'bg-[#2872c8] text-white'
    : 'bg-white text-[#1d54a0] ring-1 ring-sky-200 hover:bg-sky-50';
@endphp
<main>
  <x-hub.page-hero crumb="Berita" title="Artikel & Berita" lead="Kabar, pengumuman, dan catatan kegiatan koperasi di Koperasi Hub." />

  <section class="bg-white px-4 pb-20 pt-4">
    <div class="mx-auto max-w-6xl">
      @if($categories->isNotEmpty())
      <nav aria-label="Kategori berita" class="flex flex-wrap gap-2">
        <a href="{{ route('news.index') }}" @class(['inline-flex min-h-11 items-center rounded-full px-5 text-base font-semibold transition', $chip($active === 'all')])>Semua</a>
        @foreach($categories as $category)
        <a href="{{ route('news.index', ['category' => $category]) }}" @class(['inline-flex min-h-11 items-center rounded-full px-5 text-base font-semibold transition', $chip($active === $category)])>{{ $category }}</a>
        @endforeach
      </nav>
      @endif

      @if($articles->isEmpty())
      <div class="mt-10 rounded-2xl bg-[#f3f8fe] px-6 py-14 text-center ring-1 ring-sky-100">
        <p class="text-xl font-bold text-[#1d54a0]">Belum ada artikel pada kategori ini</p>
        <a href="{{ route('news.index') }}" class="mt-4 inline-flex min-h-11 items-center text-base font-semibold text-[#2872c8] underline underline-offset-4">Lihat semua berita</a>
      </div>
      @else
      <div class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
        @foreach($articles as $article)
        <a href="{{ $article['link'] }}" class="group flex flex-col overflow-hidden rounded-2xl bg-[#f3f8fe] ring-1 ring-sky-100 transition-shadow hover:shadow-lg hover:shadow-sky-900/10">
          <img src="{{ $article['image'] }}" alt="" width="800" height="450" loading="lazy" class="aspect-[16/10] w-full object-cover">
          <div class="flex flex-1 flex-col p-5">
            <p class="text-sm font-semibold text-[#2872c8]">@if($article['category']){{ $article['category'] }} &middot; @endif<time datetime="{{ $article['date'] }}">{{ $article['date_display'] }}</time></p>
            <h2 class="mt-2 text-lg font-bold leading-snug text-slate-900 group-hover:text-[#2872c8]">{{ $article['title'] }}</h2>
            <p class="mt-2 line-clamp-3 flex-1 text-base leading-7 text-slate-600">{{ $article['excerpt'] }}</p>
            <span class="mt-4 text-base font-semibold text-[#2872c8]">Baca selengkapnya &rarr;</span>
          </div>
        </a>
        @endforeach
      </div>

      @if($articles->hasPages())
      <nav aria-label="Halaman berita" class="mt-12 flex items-center justify-between gap-3">
        @if($articles->onFirstPage())
        <span class="inline-flex min-h-11 items-center rounded-full bg-white px-5 text-base font-semibold text-slate-400 ring-1 ring-sky-100">Sebelumnya</span>
        @else
        <a href="{{ $articles->previousPageUrl() }}" class="inline-flex min-h-11 items-center rounded-full bg-white px-5 text-base font-semibold text-[#1d54a0] ring-1 ring-sky-200 hover:bg-sky-50">Sebelumnya</a>
        @endif
        <p class="text-sm text-slate-600 sm:text-base">Halaman {{ $articles->currentPage() }} dari {{ $articles->lastPage() }}</p>
        @if($articles->hasMorePages())
        <a href="{{ $articles->nextPageUrl() }}" class="inline-flex min-h-11 items-center rounded-full bg-[#2872c8] px-5 text-base font-semibold text-white hover:bg-[#1f62b4]">Berikutnya</a>
        @else
        <span class="inline-flex min-h-11 items-center rounded-full bg-white px-5 text-base font-semibold text-slate-400 ring-1 ring-sky-100">Berikutnya</span>
        @endif
      </nav>
      @endif
      @endif
    </div>
  </section>
  <x-hub.cta bg="bg-white" />
</main>
@endsection
