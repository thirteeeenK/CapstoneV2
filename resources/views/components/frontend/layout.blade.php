<!DOCTYPE html>
<html class="scroll-smooth" lang="en">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <meta name="csrf-token" content="{{ csrf_token() }}"/>
    {{-- Theme init: runs before first paint to avoid light/dark flash --}}
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('sunnytrips-theme');
                var dark = saved
                    ? saved === 'dark'
                    : window.matchMedia('(prefers-color-scheme: dark)').matches;
                document.documentElement.classList.toggle('dark', dark);
            } catch (e) { /* storage unavailable: stay light */ }
        })();
    </script>
    <title>{{ $title ?? 'SunnyTrips | Travel Made Easy' }}</title>

    {{-- Fonts & Icons --}}
    <link href="https://fonts.googleapis.com/css2?family=Sora:wght@300;400;500;600;700;800&family=DM+Sans:ital,opsz,wght@0,9..40,300;0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,300;1,9..40,400;1,9..40,500&display=swap" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet"/>
    <link rel="icon" type="image/png" href="{{ asset('images/favicon-sun.png') }}">
    
    {{-- Vite for Tailwind/Local CSS --}}
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')

    {{-- Flatpickr Date Picker CDN --}}
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.css" integrity="sha384-RkASv+6KfBMW9eknReJIJ6b3UnjKOKC5bOUaNgIY778NFbQ8MtWq9Lr/khUgqtTt" crossorigin="anonymous" referrerpolicy="no-referrer"/>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.js" integrity="sha384-5JqMv4L/Xa0hfvtF06qboNdhvuYXUku9ZrhZh3bSk8VXF0A/RuSLHpLsSV9Zqhl6" crossorigin="anonymous" referrerpolicy="no-referrer"></script>

    {{-- Custom inline styles for material icons --}}
    <style>
        [x-cloak] {
            display: none !important;
        }
        .material-symbols-outlined {
            font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24;
            vertical-align: middle;
        }
        .glass-nav {
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
        }
        .nav-active {
            background: linear-gradient(135deg, #0ea5e9 0%, #0369a1 100%) !important;
            color: #ffffff !important;
            font-weight: 700 !important;
            box-shadow: 0 4px 14px rgba(14, 165, 233, 0.35) !important;
            border: 1px solid rgba(56, 189, 248, 0.5) !important;
        }
        .signature-gradient {
            background: linear-gradient(135deg, #005f99 0%, #5eb1fc 100%);
        }
        .soft-lift {
            box-shadow: 0 8px 24px rgba(44, 47, 48, 0.04);
        }
        .reveal-on-scroll {
            opacity: 0;
            transform: translateY(30px);
            transition: opacity 0.8s cubic-bezier(0.5, 0, 0, 1), transform 0.8s cubic-bezier(0.5, 0, 0, 1);
        }
        .reveal-on-scroll.is-visible {
            opacity: 1;
            transform: translateY(0);
        }
    </style>
</head>
<body class="bg-sand-50/70 dark:bg-slate-950 font-body text-slate-900 dark:text-slate-100 antialiased">
    @unless($hideNavFooter ?? false)
        @auth
            @include('layouts.user-sidebar')
        @else
            <x-frontend.navbar />
        @endauth
    @endunless
    @php(\Illuminate\Support\Facades\View::share('tourPage', null))

    <main class="{{ (!($hideNavFooter ?? false) && Auth::check()) ? 'md:ms-64 transition-all duration-300' : '' }}">
        {{ $slot }}
    </main>

    {{-- Deletion is confirmed to a signed-out visitor, since ProfileController@destroy
         logs them out before redirecting here — so this one is not gated on auth. --}}
    @if(session()->pull('account_deletion_requested', false))
        @php($permanentlyDeleted = session()->pull('account_permanently_deleted', false))
        <dialog x-data x-init="$el.showModal()" x-on:click="if ($event.target === $el) $el.close()"
            aria-labelledby="account-deletion-title" aria-describedby="account-deletion-description"
            class="m-auto w-full max-w-md rounded-2xl bg-white p-6 text-ink-900 shadow-2xl backdrop:bg-ink-900/60 dark:bg-slate-900 dark:text-slate-100">
            <h2 id="account-deletion-title" class="font-headline text-lg font-bold">{{ $permanentlyDeleted ? __('Account permanently deleted') : __('Account scheduled for deletion') }}</h2>
            <p id="account-deletion-description" class="mt-3 font-body text-sm leading-relaxed">
                {{ $permanentlyDeleted ? __('Your account has been permanently deleted. It can no longer be recovered.') : __('Your account is scheduled for permanent deletion in :days days. Log in before the deadline to cancel deletion and recover your account.', ['days' => \App\Services\AccountDeletionService::GRACE_DAYS]) }}
            </p>
            <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                <form method="dialog" class="contents">
                    <button class="rounded-lg border border-sand-200 px-5 py-3 font-body text-sm font-semibold text-ink-600 hover:bg-sand-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ocean-600 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">{{ __('Close') }}</button>
                </form>
                @unless($permanentlyDeleted)
                <a href="{{ route('login') }}" autofocus
                    class="rounded-lg bg-ocean-600 px-5 py-3 text-center font-body text-sm font-bold text-white hover:bg-ocean-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ocean-600">{{ __('Log in to cancel') }}</a>
                @endunless
            </div>
        </dialog>
    @endif

    @if(Auth::check() && session()->pull('account_recovered', false))
        <dialog x-data x-init="$el.showModal()" x-on:click="if ($event.target === $el) $el.close()"
            aria-labelledby="account-recovered-title" aria-describedby="account-recovered-description"
            class="m-auto w-full max-w-md rounded-2xl bg-white p-6 text-ink-900 shadow-2xl backdrop:bg-ink-900/60 dark:bg-slate-900 dark:text-slate-100">
            <h2 id="account-recovered-title" class="font-headline text-lg font-bold">{{ __('Account recovered') }}</h2>
            <p id="account-recovered-description" class="mt-3 font-body text-sm leading-relaxed">{{ __('Welcome back! Your account has been recovered and your deletion request has been cancelled.') }}</p>
            <form method="dialog" class="mt-6 flex justify-end">
                <button autofocus class="rounded-lg bg-ocean-600 px-5 py-3 font-body text-sm font-bold text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ocean-600">{{ __('Continue') }}</button>
            </form>
        </dialog>
    @endif

    @unless(($hideNavFooter ?? false) || Auth::check())
        <x-frontend.footer />
        <x-frontend.mobile-nav />
    @endunless

    {{-- Scroll Reveal Animation Script --}}
    <script>
        document.addEventListener("DOMContentLoaded", function() {
            const observer = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('is-visible');
                        observer.unobserve(entry.target);
                    }
                });
            }, {
                root: null,
                rootMargin: "0px 0px -50px 0px",
                threshold: 0.1
            });

            document.querySelectorAll('.reveal-on-scroll').forEach((el) => {
                observer.observe(el);
            });
        });

        window.addToCart = async function(itemType, itemId, options = {}) {
            try {
                const bodyData = {
                    item_type: itemType,
                    item_id: Number(itemId),
                    quantity: options.quantity || 1,
                    selected_pax: options.selected_pax || 1,
                    check_in_date: options.check_in_date || null,
                    check_out_date: options.check_out_date || null,
                    notes: options.notes || null,
                };

                const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}';

                const res = await fetch('/cart/add', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify(bodyData)
                });

                const data = await res.json();
                if (data.success) {
                    window.dispatchEvent(new CustomEvent('cart-updated'));
                    window.dispatchEvent(new CustomEvent('show-cart-modal', {
                        detail: {
                            itemData: data.cart_item,
                            alreadyInCart: data.already_in_cart || false,
                            message: data.already_in_cart ? data.message : null
                        }
                    }));
                } else {
                    alert(data.message || 'Could not add item to basket.');
                }
            } catch (err) {
                console.error('Error adding to cart:', err);
                alert('Could not add item to your basket. Please try again.');
            }
        };
    </script>
    
    <x-frontend.cart-drawer />
    <x-frontend.cart-success-modal />
    <x-frontend.trip-plan-success-modal />
    @unless($hideChatWidget ?? false)
        <x-frontend.chat-widget />
    @endunless
    <x-frontend.room-preview-modal />
    <x-frontend.activity-preview-modal />
    <x-frontend.package-preview-modal />
</body>
</html>
