@props(['name', 'context' => 'traveler'])

@php
    // Traveler pages keep the chat bubble bottom-right, so the tour button sits bottom-left,
    // clear of the signed-in sidebar (md:w-64) and the guest mobile bottom nav.
    $position = $context === 'admin'
        ? 'right-4 bottom-4 sm:right-6 sm:bottom-6'
        : 'left-4 bottom-20 md:bottom-6 '.(auth()->check() ? 'md:left-[17rem]' : 'md:left-6');
@endphp

<div data-tour-page="{{ $name }}" hidden></div>

<button type="button"
    data-tour-trigger
    onclick="window.SunnyTour && window.SunnyTour.start(@js($name))"
    aria-label="Take a guided tour of this page"
    class="fixed {{ $position }} z-30 print:hidden inline-flex min-h-11 items-center gap-1.5 rounded-full border border-ocean-200 bg-white/95 px-4 py-2 font-label text-xs font-bold text-ocean-700 shadow-lg shadow-ocean-900/10 backdrop-blur transition hover:bg-ocean-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ocean-600 dark:border-ocean-800 dark:bg-slate-900/95 dark:text-ocean-200 dark:hover:bg-slate-800">
    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">help</span>
    <span>Take a tour</span>
</button>
