@props(['name', 'context' => 'traveler'])

@php
    // Page content renders before its layout, so sharing the tour name lets the traveler
    // sidebar (signed in) or top navbar (guest) render the single "Take a tour" button.
    \Illuminate\Support\Facades\View::share('tourPage', $name);
@endphp

<div data-tour-page="{{ $name }}" hidden></div>

@if ($context === 'admin')
    {{-- The admin layout has no traveler nav, so admin pages keep a floating replay button. --}}
    <button type="button"
        data-tour-trigger
        onclick="window.SunnyTour && window.SunnyTour.start(@js($name))"
        aria-label="Take a guided tour of this page"
        class="fixed right-4 bottom-4 sm:right-6 sm:bottom-6 z-30 print:hidden inline-flex min-h-11 items-center gap-1.5 rounded-full border border-ocean-200 bg-white/95 px-4 py-2 font-label text-xs font-bold text-ocean-700 shadow-lg shadow-ocean-900/10 backdrop-blur transition hover:bg-ocean-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ocean-600 dark:border-ocean-800 dark:bg-slate-900/95 dark:text-ocean-200 dark:hover:bg-slate-800">
        <span class="material-symbols-outlined text-[18px]" aria-hidden="true">help</span>
        <span>Take a tour</span>
    </button>
@endif
