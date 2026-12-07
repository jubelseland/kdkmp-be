@extends('layouts.app')

@section('title', 'Artikel & Berita - KPRI KORPRI Banten')
@section('meta_description', 'Informasi kegiatan, pengumuman, dan catatan layanan KPRI KORPRI Banten.')

@section('content')
@php
$active = request('category', 'all');
$chip = fn (bool $on) => $on
    ? 'bg-[#0b3a6e] text-white'
    : 'bg-white text-[#0b3a6e] ring-1 ring-[#b9cfea] hover:bg-[#d6e5f6]';
@endphp

<x-landing.header.page-hero
    crumb="Berita"
    title="Artikel & Berita"
    description="Informasi kegiatan, pengumuman, dan catatan layanan KPRI KORPRI Banten."
    image="assets/images/pengukuhan-penyerahan-panji.webp" />

<section class="relative isolate overflow-hidden bg-[#eaf1f9] py-14 sm:py-20">
  <img src="{{ asset('assets/images/ornamen-korpri.webp') }}" alt="" width="1000" height="989" loading="lazy"
    class="pointer-events-none absolute -z-10 max-w-none -right-28 top-10 w-[30rem] opacity-[0.13]" aria-hidden="true">

  <div class="mx-auto max-w-7xl px-6 lg:px-8">
    @if($categories->isNotEmpty())
    <nav aria-label="Kategori berita" class="flex flex-wrap gap-3">
      <a href="{{ route('news.index') }}" @class(['rounded-md px-5 py-2.5 text-base font-semibold transition', $chip($active === 'all')])>Semua</a>
      @foreach($categories as $category)
      <a href="{{ route('news.index', ['category' => $category]) }}" @class(['rounded-md px-5 py-2.5 text-base font-semibold transition', $chip($active === $category)])>{{ $category }}</a>
      @endforeach
    </nav>
    @endif

    @if($articles->isEmpty())
    <div class="mt-10 rounded-2xl bg-white px-6 py-14 text-center ring-1 ring-[#cfdced]">
      <p class="text-xl font-bold text-[#0b3a6e]">Belum ada artikel pada kategori ini</p>
      <a href="{{ route('news.index') }}" class="mt-4 inline-flex text-base font-semibold text-[#1a5fad] underline underline-offset-4">Lihat semua berita</a>
    </div>
    @else
    <div class="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
      @foreach($articles as $article)
      <article class="flex flex-col overflow-hidden rounded-2xl bg-white ring-1 ring-[#cfdced]">
        <a href="{{ $article['link'] }}" class="block bg-slate-100" tabindex="-1" aria-hidden="true">
          <img src="{{ $article['image'] }}" alt="" width="800" height="450" loading="lazy" class="aspect-[16/9] w-full object-cover">
        </a>
        <div class="flex flex-1 flex-col p-6">
          <div class="flex flex-wrap items-center gap-3 text-sm text-slate-600">
            <time datetime="{{ $article['date'] }}">{{ $article['date_display'] }}</time>
            @if($article['category'])
            <span class="rounded-md bg-[#d6e5f6] px-2.5 py-1 font-semibold text-[#0b3a6e]">{{ $article['category'] }}</span>
            @endif
          </div>
          <h2 class="mt-3 text-xl font-bold leading-7 text-[#0b3a6e]">
            <a href="{{ $article['link'] }}" class="hover:text-[#1a5fad]">{{ $article['title'] }}</a>
          </h2>
          <p class="mt-3 line-clamp-3 flex-1 text-base leading-7 text-slate-700">{{ $article['excerpt'] }}</p>
          <a href="{{ $article['link'] }}" class="mt-5 inline-flex items-center gap-1 text-base font-semibold text-[#1a5fad] hover:text-[#0b3a6e]">
            Baca selengkapnya <span aria-hidden="true">→</span>
          </a>
        </div>
      </article>
      @endforeach
    </div>

    @if($articles->hasPages())
    <nav aria-label="Halaman berita" class="mt-12 flex items-center justify-between gap-4">
      @if($articles->onFirstPage())
      <span class="rounded-md bg-white px-5 py-3 text-base font-semibold text-slate-400 ring-1 ring-[#cfdced]">Sebelumnya</span>
      @else
      <a href="{{ $articles->previousPageUrl() }}" class="rounded-md bg-white px-5 py-3 text-base font-semibold text-[#0b3a6e] ring-1 ring-[#b9cfea] hover:bg-[#d6e5f6]">Sebelumnya</a>
      @endif
      <p class="text-base text-slate-700">Halaman {{ $articles->currentPage() }} dari {{ $articles->lastPage() }}</p>
      @if($articles->hasMorePages())
      <a href="{{ $articles->nextPageUrl() }}" class="rounded-md bg-[#0b3a6e] px-5 py-3 text-base font-semibold text-white hover:bg-[#072845]">Berikutnya</a>
      @else
      <span class="rounded-md bg-white px-5 py-3 text-base font-semibold text-slate-400 ring-1 ring-[#cfdced]">Berikutnya</span>
      @endif
    </nav>
    @endif
    @endif
  </div>
</section>
@endsection
