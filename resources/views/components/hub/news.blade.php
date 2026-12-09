@props(['articles' => [], 'title' => 'Artikel & Berita'])
<section id="berita" class="scroll-mt-24 bg-white px-4 py-16 sm:py-20" aria-labelledby="berita-h">
  <div class="mx-auto max-w-6xl">
    <div class="flex items-end justify-between gap-4">
      <h2 id="berita-h" class="text-3xl font-extrabold text-[#1d54a0] sm:text-4xl">{{ $title }}</h2>
      <a href="{{ route('news.index') }}" class="shrink-0 text-base font-semibold text-[#2872c8] hover:underline">Lihat semua &rarr;</a>
    </div>
    @if(count($articles))
      <div class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
        @foreach(array_slice($articles, 0, 3) as $a)
          <a href="{{ $a['link'] }}" class="group overflow-hidden rounded-2xl bg-[#f3f8fe] ring-1 ring-sky-100 transition-shadow hover:shadow-lg">
            <img src="{{ $a['image'] }}" alt="" loading="lazy" class="aspect-[16/10] w-full object-cover">
            <div class="p-5">
              <p class="text-sm font-semibold text-[#2872c8]">{{ $a['category'] }} · {{ $a['date_display'] }}</p>
              <h3 class="mt-2 line-clamp-2 text-lg font-bold text-slate-900 group-hover:text-[#2872c8]">{{ $a['title'] }}</h3>
              <p class="mt-2 line-clamp-3 text-base text-slate-600">{{ $a['excerpt'] }}</p>
            </div>
          </a>
        @endforeach
      </div>
    @else
      <p class="mt-8 rounded-2xl bg-[#f3f8fe] p-8 text-center text-slate-600">Belum ada artikel yang diterbitkan.</p>
    @endif
  </div>
</section>
