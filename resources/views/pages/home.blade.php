@extends('layouts.app')

@section('title', 'Beranda - Koperasi Desa Merah Putih')

@section('content')
<!-- Main Container with Alpine.js State Management -->
<div class="bg-white dark:bg-gray-900 transition-colors">

    <!-- Top Banner -->
    <!-- <x-landing.banner.top /> -->

    <!-- Main Content -->
    <main>
        <!-- Hero Section -->
        <x-landing.hero.section />

        <!-- Logo Partner Marquee -->
        <x-landing.partner.marquee />

        <!-- Main Feature Section -->
        <x-landing.features.main-feature />

        <!-- Service Grid Section -->
        <x-landing.features.service-grid />

        <!-- Statistics Section -->
        <x-landing.statistics.cards />

        <!-- Testimonials Section -->
        <x-landing.testimonials.section />

        <!-- Blog Section -->
        <x-landing.blog.three-column :articles="$articles ?? null" :viewAllLink="route('news.index')" />

        <!-- Download CTA Section -->
        <x-landing.download.cta />
    </main>
</div>
@endsection