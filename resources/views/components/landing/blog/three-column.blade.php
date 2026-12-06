@props([
    'articles' => [],
    'viewAllLink' => null,
])

@php
$viewAllLink = $viewAllLink ?? route('news.index');
$articles = is_array($articles) ? $articles : [];
@endphp

<section class="bg-white py-16 sm:py-20" id="berita">
  <div class="mx-auto max-w-7xl px-6 lg:px-8">
    <div data-reveal class="flex flex-col gap-6 sm:flex-row sm:items-end sm:justify-between">
      <div class="max-w-2xl">
        <h2 class="text-3xl font-bold tracking-tight text-[#0b3a6e] sm:text-4xl">
          Artikel & Berita
        </h2>
        <p class="mt-2 text-lg leading-8 text-slate-600">
          Informasi kegiatan, pengumuman, dan catatan layanan KPRI KORPRI Banten.
        </p>
      </div>
      <a href="{{ $viewAllLink }}"
        class="inline-flex items-center gap-2 text-base font-semibold text-[#1a5fad] hover:text-[#0b3a6e]">
        Lihat semua
        <span aria-hidden="true">→</span>
      </a>
    </div>

    @if(count($articles) === 0)
      <div data-reveal class="mt-12 border border-dashed border-slate-300 bg-slate-50 px-6 py-12 text-center">
        <p class="text-base font-semibold text-[#0b3a6e]">Belum ada artikel yang dipublikasikan</p>
        <p class="mt-2 text-sm text-slate-600">
          Pengurus dapat menambahkan berita dari panel admin. Sementara itu, lanjutkan ke pendaftaran anggota.
        </p>
        <a href="{{ route('register') }}"
          class="mt-6 inline-flex rounded-md bg-[#c9a227] px-5 py-2.5 text-sm font-semibold text-[#072845] hover:bg-[#e8d48b]">
          Daftar Anggota
        </a>
      </div>
    @else
      <div class="mt-12 grid gap-8 sm:grid-cols-2 lg:grid-cols-3">
        @foreach(array_slice($articles, 0, 6) as $article)
          <article data-reveal data-reveal-delay="{{ ($loop->index % 3) * 120 }}" class="flex flex-col">
            <div class="relative overflow-hidden bg-slate-100">
              <img
                src="{{ $article['image'] }}"
                alt="{{ $article['title'] }}"
                width="800"
                height="450"
                loading="lazy"
                class="aspect-[16/9] w-full object-cover">
            </div>
            <div class="mt-5 flex flex-1 flex-col">
              <div class="flex flex-wrap items-center gap-3 text-sm text-slate-600">
                @if(!empty($article['date_display']))
                  <time datetime="{{ $article['date'] ?? '' }}">{{ $article['date_display'] }}</time>
                @endif
                @if(!empty($article['category']))
                  <span class="rounded-md bg-[#d6e5f6] px-2.5 py-1 font-semibold text-[#0b3a6e]">{{ $article['category'] }}</span>
                @endif
              </div>
              <h3 class="mt-3 text-xl font-bold leading-7 text-[#0b3a6e]">
                <a href="{{ $article['link'] }}" class="hover:text-[#1a5fad]">
                  {{ $article['title'] }}
                </a>
              </h3>
              @if(!empty($article['excerpt']))
                <p class="mt-3 line-clamp-3 flex-1 text-base leading-7 text-slate-700">
                  {{ $article['excerpt'] }}
                </p>
              @endif
              <a href="{{ $article['link'] }}"
                class="mt-5 inline-flex items-center gap-1 text-base font-semibold text-[#1a5fad] hover:text-[#0b3a6e]">
                Baca
                <span aria-hidden="true">→</span>
              </a>
            </div>
          </article>
        @endforeach
      </div>
    @endif
  </div>
</section>
