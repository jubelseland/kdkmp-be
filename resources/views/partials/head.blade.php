<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

@unless ($withoutTitle ?? false)
    <title>{{ filled($title ?? null) ? $title.' – '.config('app.name') : config('app.name') }}</title>
@endunless

@if ($hubIcons ?? false)
    {{-- Koperasi Hub memakai lambang K bulir padi sebagai ikon tab --}}
    <link rel="icon" href="{{ asset('favicon-hub.ico') }}" sizes="48x48">
    <link rel="icon" href="{{ asset('assets/icons/favicon-hub-32.png') }}" type="image/png" sizes="32x32">
    <link rel="icon" href="{{ asset('assets/icons/favicon-hub-192.png') }}" type="image/png" sizes="192x192">
    <link rel="apple-touch-icon" href="{{ asset('assets/icons/apple-touch-icon-hub.png') }}">
@elseif ($korpriIcons ?? false)
    {{-- Situs publik KPRI KORPRI memakai logo KORPRI sebagai ikon tab --}}
    <link rel="icon" href="{{ asset('assets/icons/favicon-korpri-32.png') }}" type="image/png" sizes="32x32">
    <link rel="icon" href="{{ asset('assets/icons/favicon-korpri-192.png') }}" type="image/png" sizes="192x192">
    <link rel="apple-touch-icon" href="{{ asset('assets/icons/apple-touch-icon-korpri.png') }}">
@else
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
    <link rel="icon" href="{{ asset('assets/icons/favicon-maskot-32.png') }}" type="image/png" sizes="32x32">
    <link rel="icon" href="{{ asset('assets/icons/favicon-maskot-192.png') }}" type="image/png" sizes="192x192">
    <link rel="apple-touch-icon" href="{{ asset('assets/icons/apple-touch-icon-maskot.png') }}">
@endif

<link rel="preload" href="{{ asset('fonts/instrument-sans/instrument-sans-latin-400.woff2') }}" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="{{ asset('fonts/instrument-sans/instrument-sans-latin-600.woff2') }}" as="font" type="font/woff2" crossorigin>

@vite(['resources/css/app.css', 'resources/js/app.js'])
@if ($forceLightMode ?? false)
    {{-- Halaman ini didesain terang saja; preferensi tampilan pengguna tidak diubah --}}
    <script>
        window.Flux = { applyAppearance: () => document.documentElement.classList.remove('dark') };
    </script>
@else
    @fluxAppearance
@endif