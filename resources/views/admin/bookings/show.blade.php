@extends('layouts.admin')

@section('title', 'Booking ' . $booking->booking_code . ' | SunnyTrips Admin')

@section('content')
    <x-tour name="admin.booking" context="admin" />
    @if($booking->payment_plan_version === 2)
        @include('booking._payment-summary')
        @include('admin.bookings._payment-admin')
    @endif
    @php
        $statusStyles = [
            'pending' => 'bg-amber-50 text-amber-700 border-amber-200',
            'approved' => 'bg-sky-50 text-sky-700 border-sky-200',
            'paid' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            'completed' => 'bg-teal-50 text-teal-700 border-teal-200',
            'rejected' => 'bg-rose-50 text-rose-700 border-rose-200',
            'cancelled' => 'bg-slate-100 text-slate-600 border-slate-200',
            'cancellation_requested' => 'bg-orange-50 text-orange-700 border-orange-200',
            'cancellation_denied' => 'bg-rose-50 text-rose-700 border-rose-200',
            'expired' => 'bg-slate-100 text-slate-500 border-slate-200',
        ];
    @endphp

    <div class="pb-12 font-body space-y-6">
        @if(in_array($booking->status, ['paid', 'cancellation_denied'], true) && $booking->payment_status === 'paid')
            <details class="rounded-xl border border-ocean-200 bg-white dark:bg-slate-900 p-5"><summary class="min-h-11 py-2 font-headline font-bold cursor-pointer">Trip completion &amp; fulfillment evidence</summary>
                <p class="mt-2 text-sm text-slate-500">Record actual hotel stays and activity attendance. The scheduler completes a booking only after every included service is fulfilled and its end date has passed by 24 hours. Keep no-shows pending for admin review.</p>
                <form action="{{ route('admin.bookings.trip-fulfillment', $booking->id) }}" method="POST" class="mt-4 space-y-4">@csrf @method('PATCH')
                    @foreach($booking->items->reject(fn($item) => $item->availability_status === 'unavailable') as $item)
                        <div><label for="fulfilled-{{ $item->id }}" class="block text-sm font-semibold mb-1">{{ $item->item_title }}</label><select id="fulfilled-{{ $item->id }}" name="items[{{ $item->id }}]" class="rounded-lg border-slate-300 dark:bg-slate-800"><option value="pending" @selected($item->fulfillment_status === 'pending')>Pending verification</option><option value="fulfilled" @selected($item->fulfillment_status === 'fulfilled')>Fulfilled / attendance verified</option><option value="no_show" @selected($item->fulfillment_status === 'no_show')>No-show / not fulfilled</option></select></div>
                    @endforeach
                    <div><label for="trip-extension" class="block text-sm font-semibold mb-1">Extended trip end (optional, Asia/Manila)</label><input id="trip-extension" name="trip_end_override" type="datetime-local" value="{{ $booking->trip_end_override?->timezone('Asia/Manila')->format('Y-m-d\TH:i') }}" class="rounded-lg border-slate-300 dark:bg-slate-800"></div>
                    <div><label for="fulfillment-evidence" class="block text-sm font-semibold mb-1">Evidence / operator confirmation notes</label><textarea id="fulfillment-evidence" name="evidence_note" required minlength="10" maxlength="1000" class="w-full rounded-lg border-slate-300 dark:bg-slate-800"></textarea></div>
                    <button type="submit" class="min-h-11 rounded-lg bg-ocean-700 text-white px-4 py-3 font-bold">Save fulfillment record</button>
                </form>
                <form action="{{ route('admin.bookings.mark-completed', $booking->id) }}" method="POST" class="mt-5 border-t pt-4 space-y-3">@csrf
                    <label for="completion-note" class="block text-sm font-semibold">Manual completion override reason</label><input id="completion-note" name="completion_note" required minlength="10" maxlength="1000" class="w-full rounded-lg border-slate-300 dark:bg-slate-800"><button type="submit" class="min-h-11 rounded-lg border border-ocean-700 px-4 py-2 font-bold text-ocean-700">Complete verified trip now</button>
                </form>
            </details>
        @endif

        {{-- Header --}}
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div>
                <div class="flex items-center gap-2 mb-1">
                    <a href="{{ route('admin.bookings.index') }}" class="text-xs font-bold text-slate-400 hover:text-sky-600 flex items-center gap-1">
                        <span class="material-symbols-outlined text-[14px]">arrow_back</span>
                        Bookings
                    </a>
                </div>
                <h1 class="text-xl sm:text-2xl font-bold text-slate-900 font-headline flex items-center gap-3">
                    <span class="font-mono">{{ $booking->booking_code }}</span>
                    <span class="px-2.5 py-1 rounded-lg text-[10px] font-extrabold uppercase tracking-wider border {{ $statusStyles[$booking->status] ?? $statusStyles['pending'] }}">
                        {{ $booking->status }}
                    </span>
                    <span class="px-2.5 py-1 rounded-lg text-[10px] font-extrabold uppercase tracking-wider border border-slate-200 bg-slate-50 text-slate-600">
                        payment: {{ $booking->payment_status }}
                    </span>
                </h1>
                <p class="text-xs text-slate-500 mt-1">Requested {{ $booking->created_at->format('M j, Y g:i A') }}{{ $booking->payment_deadline ? ' • Payment deadline: ' . $booking->payment_deadline->format('M j, Y g:i A') : '' }}</p>
            </div>

            <div class="flex items-center gap-2 flex-wrap">
                @if($booking->status === 'pending')
                    <form action="{{ route('admin.bookings.reject', $booking->id) }}" method="POST" data-tour="admin-booking-reject"
                          onsubmit="return confirm('Reject booking {{ $booking->booking_code }}? The customer will be notified.')">
                        @csrf
                        <input type="hidden" name="rejection_reason" value="Requested items are unavailable for the selected dates.">
                        <button type="submit" class="px-4 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold text-xs transition flex items-center gap-1.5 cursor-pointer">
                            <span class="material-symbols-outlined text-[16px]">cancel</span>
                            Reject All
                        </button>
                    </form>
                @elseif($booking->status === 'approved')
                    <form action="{{ route('admin.bookings.cancel', $booking->id) }}" method="POST"
                          onsubmit="return confirm('Cancel booking {{ $booking->booking_code }}?')">
                        @csrf
                        <button type="submit" class="px-4 py-2.5 rounded-xl bg-slate-600 hover:bg-slate-700 text-white font-bold text-xs transition flex items-center gap-1.5 cursor-pointer">
                            <span class="material-symbols-outlined text-[16px]">block</span>
                            Cancel Booking
                        </button>
                    </form>
                    @if($booking->gateway === 'gotyme' || $booking->payments->isNotEmpty())
                        <a href="#gotyme-transfers" class="min-h-11 px-4 py-2 rounded-xl bg-sky-700 hover:bg-sky-800 text-white font-bold text-xs transition flex items-center gap-1.5">
                            <span class="material-symbols-outlined text-[16px]">fact_check</span>
                            Verify GoTyme Transfer
                        </a>
                    @elseif($booking->payment_plan_version !== 2)
                        <form action="{{ route('admin.bookings.mark-paid', $booking->id) }}" method="POST" class="flex items-center gap-2 bg-emerald-50 border border-emerald-200 rounded-xl p-1.5">
                            @csrf
                            <label for="payment_reference" class="sr-only">Manual payment reference</label>
                            <input id="payment_reference" type="text" name="payment_reference" placeholder="Manual reference (optional)"
                                   class="w-44 px-3 py-1.5 rounded-lg border border-emerald-200 text-xs font-bold text-slate-900 bg-white focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20">
                            <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs transition flex items-center gap-1.5 cursor-pointer">
                                <span class="material-symbols-outlined text-[16px]">payments</span>
                                Mark as Paid
                            </button>
                        </form>
                    @endif
                @elseif($booking->status === 'paid')
                    @if(! $booking->trip_itineraries)
                    <form action="{{ route('admin.bookings.mark-completed', $booking->id) }}" method="POST">
                        @csrf
                        <button type="submit" class="px-4 py-2.5 rounded-xl bg-teal-600 hover:bg-teal-700 text-white font-bold text-xs transition flex items-center gap-1.5 cursor-pointer">
                            <span class="material-symbols-outlined text-[16px]">flag</span>
                            Mark Completed
                        </button>
                    </form>
                    @endif
                    @if($booking->payment_plan_version !== 2)
                    <form action="{{ route('admin.bookings.mark-refunded', $booking->id) }}" method="POST"
                          onsubmit="return confirm('Refund booking {{ $booking->booking_code }}? Payment status will become refunded.')">
                        @csrf
                        <button type="submit" class="px-4 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold text-xs transition flex items-center gap-1.5 cursor-pointer">
                            <span class="material-symbols-outlined text-[16px]">currency_exchange</span>
                            Mark Refunded
                        </button>
                    </form>
                    @endif
                @endif
            </div>
        </div>

        @if($booking->payment_plan_version !== 2 && $booking->status === 'cancelled' && $booking->payment_status === 'paid')
            <form action="{{ route('admin.bookings.mark-refunded', $booking->id) }}" method="POST" class="rounded-xl border border-amber-200 bg-amber-50 p-4 space-y-3">
                @csrf
                <p class="text-sm font-bold text-amber-900">This cancelled booking is still recorded as paid. Record the outcome of the refund you processed outside SunnyTrips.</p>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div><label for="v1-refund-reference" class="block text-xs font-semibold mb-1">External refund reference</label><input id="v1-refund-reference" name="refund_reference" required maxlength="100" class="w-full rounded-lg border-slate-300"></div>
                    <div><label for="v1-refund-note" class="block text-xs font-semibold mb-1">Note (amount, method, who confirmed)</label><input id="v1-refund-note" name="refund_note" required maxlength="500" class="w-full rounded-lg border-slate-300"></div>
                </div>
                <button type="submit" class="min-h-11 px-4 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold text-xs cursor-pointer">Record refund outcome</button>
            </form>
        @endif

        @if (session('success'))
            <div class="bg-emerald-50 border border-emerald-200/80 text-emerald-800 text-sm px-4 py-3 rounded-2xl flex items-center gap-2">
                <span class="material-symbols-outlined text-[20px] text-emerald-600">check_circle</span>
                <span>{{ session('success') }}</span>
            </div>
        @endif

        @if (session('new_user_account'))
            <div class="bg-emerald-50/90 border-2 border-emerald-300 rounded-3xl p-5 shadow-xs space-y-3">
                <div class="flex items-center gap-2 text-emerald-950 font-bold text-sm">
                    <span class="material-symbols-outlined text-emerald-600 text-xl">key</span>
                    <span>New Member Account Created for Guest!</span>
                </div>
                <p class="text-xs text-emerald-800">
                    A SunnyTrips account was automatically generated for <strong>{{ session('new_user_account.name') }}</strong>. Provide these login details to the customer:
                </p>
                <div class="bg-white border border-emerald-200 rounded-2xl p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
                    <div class="space-y-1.5 font-medium">
                        <div class="flex items-center gap-2">
                            <span class="text-slate-500 w-32 shrink-0">Login Email:</span>
                            <strong class="text-slate-900 font-mono text-xs">{{ session('new_user_account.email') }}</strong>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="text-slate-500 w-32 shrink-0">Temporary Password:</span>
                            <span class="font-mono font-bold text-emerald-700 bg-emerald-100/80 px-2.5 py-0.5 rounded-md text-xs">{{ session('new_user_account.password') }}</span>
                        </div>
                    </div>
                    <button type="button" onclick="navigator.clipboard.writeText('Email: {{ session('new_user_account.email') }}\nPassword: {{ session('new_user_account.password') }}'); alert('Credentials copied to clipboard!');"
                            class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs flex items-center gap-1.5 transition shrink-0 cursor-pointer shadow-xs">
                        <span class="material-symbols-outlined text-[16px]">content_copy</span>
                        <span>Copy Credentials</span>
                    </button>
                </div>
            </div>
        @endif

        @if (session('error'))
            <div class="bg-rose-50 border border-rose-200/80 text-rose-800 text-sm px-4 py-3 rounded-2xl flex items-center gap-2">
                <span class="material-symbols-outlined text-[20px] text-rose-600">error</span>
                <span>{{ session('error') }}</span>
            </div>
        @endif

        {{-- Cancellation request review (requested) --}}
        @if($booking->status === 'cancellation_requested')
            <div class="bg-orange-50 border border-orange-200 rounded-3xl p-6 space-y-4">
                <div class="flex items-start gap-3">
                    <div class="w-10 h-10 rounded-2xl bg-white text-orange-600 border border-orange-200 flex items-center justify-center shrink-0">
                        <span class="material-symbols-outlined text-xl">hourglass_top</span>
                    </div>
                    <div class="flex-1 min-w-0">
                        <h3 class="text-sm font-extrabold text-orange-900">Cancellation Requested — awaiting your decision</h3>
                        <p class="text-xs text-orange-800/70 mt-1">Requested {{ $booking->cancellation_requested_at?->format('M j, Y g:i A') }} (was {{ $booking->cancellation_requested_from }}) by {{ $booking->contact_name }} ({{ $booking->contact_email }}).</p>
                        <div class="mt-3 bg-white border border-orange-200 rounded-2xl p-4">
                            <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 mb-1">Customer reason</p>
                            <p class="text-xs text-slate-800 leading-relaxed">"{{ $booking->cancellation_request_reason }}"</p>
                            <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 mt-3 mb-1">Customer wants</p>
                            <p class="text-xs font-bold text-slate-900">{{ $booking->cancellationPreferenceLabel() ?? 'Just cancel (no rebook or refund requested)' }}</p>
                            @if($booking->cancellation_preference === 'refund')
                                <p class="text-[11px] text-slate-500 mt-1">After approving, record the refund with its reference using “Mark Refunded” on this page.</p>
                            @endif
                        </div>
                        <p class="text-[11px] text-orange-800/70 mt-2">Rooms/activities for this booking are still held (counted against availability) until you decide.</p>
                    </div>
                </div>
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                    <form action="{{ route('admin.bookings.cancel-request.approve', $booking->id) }}" method="POST" class="bg-white rounded-2xl border border-emerald-200 p-4 space-y-3" onsubmit="return confirm('Approve cancellation for {{ $booking->booking_code }}? The booking will be cancelled and the customer notified.')">
                        @csrf
                        <label class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500 block">Approve — optional message to customer</label>
                        <textarea name="admin_message" rows="3" maxlength="2000" placeholder="e.g. Approved — sorry to see you go! You may rebook anytime."
                                  class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs text-slate-900 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20">{{ old('admin_message') }}</textarea>
                        <button type="submit" class="w-full py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs flex items-center justify-center gap-1.5 cursor-pointer">
                            <span class="material-symbols-outlined text-[16px]">check_circle</span> Approve Cancellation
                        </button>
                    </form>
                    <form action="{{ route('admin.bookings.cancel-request.deny', $booking->id) }}" method="POST" class="bg-white rounded-2xl border border-rose-200 p-4 space-y-3" onsubmit="return confirm('Deny cancellation for {{ $booking->booking_code }}? The booking will remain active and the customer will be notified with your message.')">
                        @csrf
                        <label class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500 block">Deny — message to customer <span class="text-rose-600">*</span></label>
                        <textarea name="admin_message" rows="3" required minlength="10" maxlength="2000" placeholder="Explain why the request is denied (at least 10 characters)..."
                                  class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs text-slate-900 focus:border-rose-500 focus:ring-2 focus:ring-rose-500/20">{{ old('admin_message') }}</textarea>
                        @error('admin_message')<p class="text-[11px] text-rose-600">{{ $message }}</p>@enderror
                        <button type="submit" class="w-full py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold text-xs flex items-center justify-center gap-1.5 cursor-pointer">
                            <span class="material-symbols-outlined text-[16px]">block</span> Deny Cancellation
                        </button>
                    </form>
                </div>
            </div>
        @endif

        @if($booking->status === 'cancellation_denied')
            <div class="bg-rose-50 border border-rose-200 rounded-3xl p-6">
                <div class="flex items-start gap-3">
                    <div class="w-10 h-10 rounded-2xl bg-white text-rose-600 border border-rose-200 flex items-center justify-center shrink-0">
                        <span class="material-symbols-outlined text-xl">block</span>
                    </div>
                    <div class="flex-1 min-w-0">
                        <h3 class="text-sm font-extrabold text-rose-900">Cancellation denied — booking remains active</h3>
                        <p class="text-xs text-rose-800/70 mt-1">Decision recorded {{ $booking->updated_at->format('M j, Y g:i A') }}. Rooms/activities are still held.</p>
                        @if($booking->cancellation_request_reason)
                            <div class="mt-3 bg-white border border-rose-200 rounded-2xl p-4">
                                <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 mb-1">Customer's original request</p>
                                <p class="text-xs text-slate-700">"{{ $booking->cancellation_request_reason }}" (requested {{ $booking->cancellation_requested_at?->format('M j, Y g:i A') }})</p>
                            </div>
                        @endif
                        @if($booking->cancellation_reason)
                            <div class="mt-3 bg-white border border-rose-200 rounded-2xl p-4">
                                <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 mb-1">Your denial message</p>
                                <p class="text-xs text-slate-800">"{{ $booking->cancellation_reason }}"</p>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        @endif

        @if($booking->gateway === 'gotyme' || $booking->payments->isNotEmpty())
            <section id="gotyme-transfers" class="scroll-mt-6 rounded-3xl border border-sky-200 bg-sky-50/60 p-5 sm:p-6" aria-labelledby="gotyme-transfers-heading">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <h2 id="gotyme-transfers-heading" class="font-headline text-lg font-black text-slate-900">GoTyme manual transfers</h2>
                        <p class="mt-1 text-xs text-slate-600">Compare each reference and amount against the actual GoTyme account before verifying.</p>
                    </div>
                    <dl class="grid grid-cols-3 gap-3 text-right text-xs">
                        <div><dt class="text-slate-500">Due</dt><dd class="font-black text-slate-900">₱{{ number_format($paymentSummary['due_cents'] / 100, 2) }}</dd></div>
                        <div><dt class="text-slate-500">Verified</dt><dd class="font-black text-emerald-700">₱{{ number_format($paymentSummary['verified_cents'] / 100, 2) }}</dd></div>
                        <div><dt class="text-slate-500">Balance</dt><dd class="font-black text-sky-800">₱{{ number_format($paymentSummary['remaining_cents'] / 100, 2) }}</dd></div>
                    </dl>
                </div>

                @if($paymentSummary['overpayment_cents'] > 0)
                    <div role="alert" class="mt-4 rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs font-bold text-rose-900">Overpayment detected: ₱{{ number_format($paymentSummary['overpayment_cents'] / 100, 2) }}. Review refund handling with the customer.</div>
                @endif

                @if($booking->payments->isEmpty())
                    <p class="mt-5 rounded-2xl border border-dashed border-sky-300 bg-white p-4 text-sm text-slate-600">No transfer reference has been submitted yet.</p>
                @else
                    <div class="mt-5 space-y-4">
                        @foreach($booking->payments as $payment)
                            <article class="rounded-2xl border border-slate-200 bg-white p-4">
                                <div class="flex flex-wrap items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="break-all font-mono text-sm font-black text-slate-900">{{ $payment->sender_reference }}</p>
                                        <p class="mt-1 text-xs text-slate-500">User reported ₱{{ number_format((float) $payment->claimed_amount, 2) }} · {{ $payment->submitted_at->format('M j, Y g:i A') }}</p>
                                    </div>
                                    <span class="rounded-full px-2.5 py-1 text-[10px] font-black uppercase tracking-wider {{ $payment->status === 'verified' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-900' }}">{{ $payment->status }}</span>
                                </div>

                                @if($payment->status === 'submitted' && $booking->status === 'approved')
                                    <form action="{{ route('admin.bookings.mark-paid', $booking->id) }}" method="POST" class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-[minmax(0,12rem)_minmax(0,1fr)_auto] sm:items-end">
                                        @csrf
                                        <input type="hidden" name="booking_payment_id" value="{{ $payment->id }}">
                                        <div>
                                            <label for="verified_amount_{{ $payment->id }}" class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Amount actually received</label>
                                            <input id="verified_amount_{{ $payment->id }}" name="verified_amount" type="number" inputmode="decimal" required min="0.01" max="99999999.99" step="0.01" value="{{ old('booking_payment_id') == $payment->id ? old('verified_amount') : $payment->claimed_amount }}"
                                                   class="mt-1 min-h-11 w-full rounded-xl border border-slate-300 px-3 text-base focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20">
                                        </div>
                                        <div>
                                            <label for="admin_note_{{ $payment->id }}" class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Verification note (optional)</label>
                                            <input id="admin_note_{{ $payment->id }}" name="admin_note" type="text" maxlength="500" value="{{ old('booking_payment_id') == $payment->id ? old('admin_note') : '' }}" placeholder="e.g. Matched in GoTyme history"
                                                   class="mt-1 min-h-11 w-full rounded-xl border border-slate-300 px-3 text-base focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20">
                                        </div>
                                        <button type="submit" class="min-h-11 rounded-xl bg-emerald-700 px-4 py-2 text-xs font-bold text-white hover:bg-emerald-800">Verify received amount</button>
                                    </form>
                                @elseif($payment->status === 'verified')
                                    <p class="mt-3 text-xs font-semibold text-emerald-800">Verified amount: ₱{{ number_format((float) $payment->verified_amount, 2) }} by {{ $payment->verifiedByAdmin?->name ?? 'Admin' }} on {{ $payment->verified_at?->format('M j, Y g:i A') }}.</p>
                                    @if($payment->admin_note)<p class="mt-1 text-xs text-slate-600">Note: {{ $payment->admin_note }}</p>@endif
                                @endif
                            </article>
                        @endforeach
                    </div>
                @endif
            </section>
        @endif

        {{-- Contact & Manifest --}}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="bg-white rounded-3xl p-6 border border-slate-200/80 shadow-xs">
                <h3 class="text-xs font-extrabold uppercase tracking-wider text-slate-400 mb-3 flex items-center gap-1.5">
                    <span class="material-symbols-outlined text-sky-600 text-base">person</span>
                    Lead Guest & Contact
                </h3>
                <div class="space-y-1 text-xs font-semibold text-slate-900">
                    <p class="text-base font-extrabold">{{ $booking->contact_name }}</p>
                    <p class="text-slate-600 flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">mail</span>{{ $booking->contact_email }}</p>
                    <p class="text-slate-600 flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">call</span>{{ $booking->contact_phone }}</p>
                    <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                        <p class="text-slate-500">Account: {{ $booking->user ? $booking->user->name : 'Guest (no account)' }}</p>
                        @if($booking->user || \App\Models\User::where('email', $booking->contact_email)->exists())
                            <form action="{{ route('admin.bookings.send-password-reset', $booking->id) }}" method="POST" class="inline">
                                @csrf
                                <button type="submit"
                                        onclick="return confirm('Send a password reset link to {{ $booking->contact_email }}?');"
                                        title="Send a fresh password reset email to customer"
                                        class="inline-flex items-center gap-1 text-[11px] font-bold text-sky-700 hover:text-sky-900 bg-sky-50 hover:bg-sky-100 border border-sky-200/80 px-2 py-0.5 rounded-md transition cursor-pointer">
                                    <span class="material-symbols-outlined text-[14px]">lock_reset</span>
                                    <span>Send Password Reset</span>
                                </button>
                            </form>
                        @endif
                    </div>
                    @if($booking->isAgentBooked())
                        <div class="pt-2 border-t border-slate-100 mt-2">
                            <span class="inline-flex items-center gap-1 text-[11px] font-bold text-indigo-700 bg-indigo-50 border border-indigo-200 px-2 py-0.5 rounded-md">
                                <span class="material-symbols-outlined text-[14px]">support_agent</span>
                                Booked on behalf by: {{ $booking->bookedByAdmin?->name ?? 'Admin Staff' }}
                            </span>
                            <p class="text-[10px] text-slate-400 mt-0.5">Source: {{ ucwords(str_replace('_', ' ', $booking->booking_source ?? 'walk in')) }}</p>
                        </div>
                    @endif
                </div>
                @if($booking->special_requests)
                    <div class="mt-4 bg-amber-50 border border-amber-200 rounded-xl p-3 text-[11px] text-amber-900 font-medium">
                        <span class="font-bold flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">notes</span>Special Requests</span>
                        <p class="mt-1">{{ $booking->special_requests }}</p>
                    </div>
                @endif
                @if($booking->admin_notes)
                    <div class="mt-4 bg-sky-50 border border-sky-200 rounded-xl p-3 text-[11px] text-sky-900 font-medium">
                        <span class="font-bold flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">admin_panel_settings</span>Admin Notes</span>
                        <p class="mt-1">{{ $booking->admin_notes }}</p>
                    </div>
                @endif
                @if($booking->gateway_reference)
                    <p class="mt-3 text-[11px] text-slate-400 font-mono">Gateway: {{ $booking->gateway }} / {{ $booking->gateway_reference }}</p>
                @endif
                @if($booking->payment_method)
                    <p class="mt-1 text-[11px] text-slate-500">Method: <span class="font-bold text-slate-700">{{ $booking->payment_method === 'qrph' ? 'QRPH · GCash / GoTyme' : ($booking->payment_method === 'gotyme' ? 'GoTyme QR · Manual' : $booking->payment_method) }}</span></p>
                @endif
            </div>

            <div class="bg-white rounded-3xl p-6 border border-slate-200/80 shadow-xs">
                <h3 class="text-xs font-extrabold uppercase tracking-wider text-slate-400 mb-3 flex items-center gap-1.5">
                    <span class="material-symbols-outlined text-amber-500 text-base">groups</span>
                    Passenger Manifest ({{ count($booking->guest_manifest ?? []) }})
                </h3>
                @if(!empty($booking->guest_manifest) && is_array($booking->guest_manifest))
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        @foreach($booking->guest_manifest as $idx => $guest)
                            <div class="bg-slate-50 p-3 rounded-xl border border-slate-200/70 flex items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="text-xs font-bold text-slate-900 truncate">{{ $guest['full_name'] ?? 'Guest ' . ($idx + 1) }}</p>
                                    @if(!empty($guest['special_notes']))
                                        <p class="text-[10px] text-slate-500 truncate">{{ $guest['special_notes'] }}</p>
                                    @endif
                                </div>
                                <span class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-white border border-slate-200 text-slate-700 shrink-0">
                                    {{ $guest['category'] ?? 'Adult' }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="text-xs text-slate-400 font-medium">No guest manifest submitted.</p>
                @endif
            </div>
        </div>

        {{-- Items & Availability Verification --}}
        <div class="bg-white rounded-3xl p-6 border border-slate-200/80 shadow-xs">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3 mb-4">
                <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                    <span class="material-symbols-outlined text-sky-600">fact_check</span>
                    Items & Availability Verification
                </h3>
                @if($booking->status === 'pending')
                    <span class="text-[11px] font-bold text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-2.5 py-1">
                        Untick unavailable items, check the payment terms, then approve
                    </span>
                @endif
            </div>

            <form action="{{ route('admin.bookings.approve', $booking->id) }}" method="POST" x-data="{ submitting: false }" @submit="submitting = true" data-tour="admin-booking-approve">
                @if($errors->any())
                    <div role="alert" tabindex="-1" x-init="$el.focus(); $el.scrollIntoView({ block: 'center' })" class="mb-4 rounded-xl border border-rose-300 bg-rose-50 p-4 text-sm text-rose-900">
                        <p class="font-bold">Booking could not be approved. Review the following:</p>
                        <ul class="mt-2 list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                    </div>
                @endif
                @php
                    $approvalBounds = $booking->status === 'pending' ? app(\App\Services\Payment\BookingPaymentPolicy::class)->approvalBounds($booking) : null;
                @endphp
                @csrf
                <div class="divide-y divide-slate-100">
                    @foreach($booking->items as $item)
                        @php
                            $autoCheck = $roomAvailability[$item->id] ?? null;
                            $isUnavailable = $item->availability_status === 'unavailable';
                            $isPending = $item->availability_status === 'pending';
                        @endphp
                        <div class="py-4" x-data="{ included: @js((bool) old('items.'.$item->id.'.include', ! $isUnavailable)) }" :class="included ? '' : 'opacity-60'">
                            <div class="flex items-start gap-4">
                                @if($booking->status === 'pending')
                                    <input type="hidden" name="items[{{ $item->id }}][include]" value="0">
                                    <input type="checkbox"
                                           id="include-item-{{ $item->id }}"
                                           name="items[{{ $item->id }}][include]"
                                           value="1"
                                           x-model="included"
                                           aria-label="Include {{ $item->item_title }} in the approved booking"
                                           class="mt-1.5 w-4 h-4 accent-sky-600 cursor-pointer">
                                @endif

                                <div class="flex-1 min-w-0">
                                    <div class="flex items-center justify-between gap-3 flex-wrap">
                                        <div class="flex items-center gap-2.5 min-w-0">
                                            <div class="w-9 h-9 rounded-xl bg-sky-50 text-sky-600 border border-sky-200 flex items-center justify-center shrink-0">
                                                <span class="material-symbols-outlined text-lg">
                                                    {{ $item->item_type === 'room' ? 'hotel' : ($item->item_type === 'activity' ? 'explore' : ($item->item_type === 'package' ? 'card_travel' : 'extension')) }}
                                                </span>
                                            </div>
                                            <div class="min-w-0">
                                                @if($item->hotel_name)
                                                    <p class="text-[10px] font-bold text-sky-700 uppercase tracking-wider">{{ $item->hotel_name }}</p>
                                                @endif
                                                <h4 class="text-sm font-bold text-slate-900 truncate">{{ $item->item_title }}</h4>
                                                <p class="text-[11px] text-slate-500">
                                                    @if($item->check_in_date && $item->check_out_date)
                                                        {{ $item->check_in_date->format('M j, Y') }} – {{ $item->check_out_date->format('M j, Y') }} ({{ $item->nights }} nights) • {{ $item->selected_pax }} pax
                                                    @else
                                                        {{ $item->item_subtitle }} • {{ $item->selected_pax }} pax
                                                    @endif
                                                </p>
                                                {{-- Room preference for SME relay (package bookings) --}}
                                                @if($item->item_type === 'package' && ! empty($item->item_snapshot['room_option']))
                                                    <span class="mt-1 inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold border {{ ($item->item_snapshot['room_option'] ?? null) === 'separate' ? 'bg-amber-50 text-amber-800 border-amber-300' : 'bg-slate-100 text-slate-600 border-slate-300' }}">
                                                        <span class="material-symbols-outlined text-[13px]">bed</span>
                                                        {{ ($item->item_snapshot['room_option'] ?? null) === 'separate' ? 'Separate rooms — relay to partner' : 'Share 1 room' }}
                                                    </span>
                                                @endif
                                            </div>
                                        </div>

                                        <div class="text-right shrink-0">
                                            <p class="text-sm font-black text-slate-900">₱{{ number_format((float)$item->subtotal, 2) }}</p>
                                            <p class="text-[10px] text-slate-400">₱{{ number_format((float)$item->unit_price, 2) }} / unit</p>
                                        </div>
                                    </div>

                                    {{-- Auto availability check result --}}
                                    @if($autoCheck)
                                        <div class="mt-2 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[10px] font-bold border
                                            {{ $autoCheck['available'] ? 'bg-emerald-50 border-emerald-200 text-emerald-700' : 'bg-rose-50 border-rose-200 text-rose-700' }}">
                                            <span class="material-symbols-outlined text-[13px]">{{ $autoCheck['available'] ? 'check_circle' : 'error' }}</span>
                                            <span>Auto-check: {{ $autoCheck['available'] ? $autoCheck['remaining'] . ' of ' . $autoCheck['total_rooms'] . ' rooms free' : 'Sold out (' . $autoCheck['booked_count'] . ' of ' . $autoCheck['total_rooms'] . ' rooms booked)' }}</span>
                                        </div>
                                    @endif

                                    @if($booking->status === 'pending')
                                        <div class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-3">
                                            <div x-show="included">
                                                <label for="item-quantity-{{ $item->id }}" class="text-[10px] font-extrabold uppercase tracking-wider text-slate-500 block mb-1">Quantity</label>
                                                <input id="item-quantity-{{ $item->id }}" type="number" name="items[{{ $item->id }}][quantity]" min="1" max="50" value="{{ old('items.'.$item->id.'.quantity', $item->quantity) }}"
                                                       class="w-full px-3 py-1.5 rounded-xl border border-slate-200 text-xs font-bold text-slate-900 bg-white focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20">
                                            </div>
                                            <div x-show="! included" x-cloak class="sm:col-span-2">
                                                <label for="item-note-{{ $item->id }}" class="text-[10px] font-extrabold uppercase tracking-wider text-slate-500 block mb-1">Why is it unavailable? (shown to customer)</label>
                                                <input id="item-note-{{ $item->id }}" type="text" name="items[{{ $item->id }}][admin_note]" value="{{ old('items.'.$item->id.'.admin_note', $item->admin_note) }}"
                                                       placeholder="e.g. Activity sold out for this date"
                                                       class="w-full px-3 py-1.5 rounded-xl border border-slate-200 text-xs font-bold text-slate-900 bg-white focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20">
                                            </div>
                                        </div>
                                    @elseif($item->admin_note)
                                        <p class="mt-2 text-[11px] text-slate-500 font-medium">Note: {{ $item->admin_note }}</p>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                {{-- Totals + Approve --}}
                <div class="mt-4 bg-slate-50 rounded-2xl p-5 border border-slate-200/80 space-y-2 text-xs">
                    <div class="flex items-center justify-between text-slate-600 font-medium">
                        <span>Item Subtotal</span>
                        <span class="font-black text-slate-900">₱{{ number_format((float)$booking->total_amount, 2) }}</span>
                    </div>
                    @if((float)$booking->discount_amount > 0)
                        <div class="flex items-center justify-between text-emerald-700 font-semibold">
                            <span>Passenger Discounts</span>
                            <span>-₱{{ number_format((float)$booking->discount_amount, 2) }}</span>
                        </div>
                    @endif
                    @if((float)$booking->tax_amount > 0)
                        <div class="flex items-center justify-between text-amber-800 font-semibold">
                            <span>Foreign Tourist Surcharges</span>
                            <span>+₱{{ number_format((float)$booking->tax_amount, 2) }}</span>
                        </div>
                    @endif
                    @if((float)$booking->promotion_discount_amount > 0 || $booking->promotionRedemption)
                        @php
                            $redemption = $booking->promotionRedemption;
                        @endphp
                        <div class="flex items-center justify-between text-emerald-700 font-semibold">
                            <span>Lucky Discount{{ $redemption ? ' · '.($redemption->terms['name'] ?? 'Campaign').' ('.$redemption->status.')' : '' }}</span>
                            <span>-₱{{ number_format((float)$booking->promotion_discount_amount, 2) }}</span>
                        </div>
                        @if($redemption)
                            <p class="text-[11px] text-slate-500">Applies only to the Lucky itinerary items; excluding or changing one of them at approval removes it. {{ $redemption->status_reason }}</p>
                        @endif
                    @endif
                    @if((float)$booking->admin_discount_amount > 0)
                        <div class="flex items-center justify-between text-emerald-700 font-semibold">
                            <span>Admin Discount</span>
                            <span>-₱{{ number_format((float)$booking->admin_discount_amount, 2) }}</span>
                        </div>
                    @endif
                    @if((float)$booking->admin_surcharge_amount > 0)
                        <div class="flex items-center justify-between text-amber-800 font-semibold">
                            <span>Additional Amount</span>
                            <span>+₱{{ number_format((float)$booking->admin_surcharge_amount, 2) }}</span>
                        </div>
                    @endif
                    <div class="flex items-center justify-between text-sm font-black text-slate-900 pt-2 border-t border-slate-200">
                        <span>Net Amount Charged After Approval</span>
                        <span class="text-base text-sky-900">₱{{ number_format((float)$booking->net_amount, 2) }}</span>
                    </div>

                    @if($booking->status === 'pending')
                        @php
                            $adjusting = filled(old('admin_discount_amount')) || filled(old('admin_surcharge_amount')) || filled(old('price_adjustment_reason'));
                        @endphp
                        <details class="pt-3 border-t border-slate-200" @if($adjusting) open @endif>
                            <summary class="min-h-11 py-2 cursor-pointer text-xs font-bold text-sky-700 hover:text-sky-900">Adjust the price (optional)</summary>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label for="admin-discount" class="text-[10px] font-extrabold uppercase tracking-wider text-slate-500 block mb-1">Discount (−₱)</label>
                                    <input id="admin-discount" type="number" name="admin_discount_amount" min="0" step="0.01" value="{{ old('admin_discount_amount', '') }}" placeholder="0.00" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-900 bg-white focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20">
                                </div>
                                <div>
                                    <label for="admin-surcharge" class="text-[10px] font-extrabold uppercase tracking-wider text-slate-500 block mb-1">Extra charge (+₱)</label>
                                    <input id="admin-surcharge" type="number" name="admin_surcharge_amount" min="0" step="0.01" value="{{ old('admin_surcharge_amount', '') }}" placeholder="0.00" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-900 bg-white focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20">
                                </div>
                            </div>
                            <div class="mt-3">
                                <label for="price-adjustment-reason" class="text-[10px] font-extrabold uppercase tracking-wider text-slate-500 block mb-1">Reason (required with an amount, shown to customer)</label>
                                <textarea id="price-adjustment-reason" name="price_adjustment_reason" rows="2" placeholder="e.g. Applied a ₱500 courtesy discount because the room was unavailable on the first night."
                                          class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-900 bg-white focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20">{{ old('price_adjustment_reason', '') }}</textarea>
                            </div>
                        </details>
                        <div class="pt-3">
                            @include('admin.bookings._payment-approval', ['deadlineInputId' => 'approval-payment-deadline', 'approvalBounds' => $approvalBounds])
                        </div>
                        @unless($approvalBounds['blocked_reason'])
                            <div class="pt-3">
                                <label for="admin-notes" class="text-[10px] font-extrabold uppercase tracking-wider text-slate-500 block mb-1">Note to customer (optional)</label>
                                <textarea id="admin-notes" name="admin_notes" rows="2" placeholder="e.g. Room upgraded to a higher floor at no extra cost."
                                          class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-900 bg-white focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20">{{ old('admin_notes') }}</textarea>
                            </div>
                            <button type="submit" :disabled="submitting" class="mt-4 w-full py-3.5 px-6 rounded-2xl bg-gradient-to-r from-emerald-600 to-teal-700 text-white font-extrabold text-xs transition-all hover:from-emerald-500 hover:to-teal-600 cursor-pointer shadow-lg shadow-emerald-600/25 flex items-center justify-center gap-2 disabled:opacity-60">
                                <span class="material-symbols-outlined text-lg" aria-hidden="true">verified</span>
                                <span x-text="submitting ? 'Approving booking…' : 'Approve booking'">Approve booking</span>
                            </button>
                            <p class="text-[10px] text-center text-slate-500 font-medium pt-2">
                                Approving emails the customer a secure payment link with the terms above.
                            </p>
                        @endunless
                    @endif
                </div>
            </form>
        </div>

        {{-- Travel Documents (admin → customer, works in any non-terminal status) --}}
        <div class="bg-white rounded-3xl p-6 border border-slate-200/80 shadow-xs">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3 mb-4">
                <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                    <span class="material-symbols-outlined text-sky-600">folder_shared</span>
                    Travel Documents ({{ $booking->attachments->count() }})
                </h3>
                <span class="text-[11px] font-bold text-slate-500 bg-slate-100 border border-slate-200 rounded-lg px-2.5 py-1">
                    Visible to customer instantly · works after payment
                </span>
            </div>

            @foreach($booking->items->where('item_type', 'package') as $pkgItem)
                @if(!empty($flightHints[$pkgItem->id]))
                    <p class="mb-3 text-[11px] font-bold text-sky-800 bg-sky-50 border border-sky-200 rounded-xl px-3 py-2 flex items-center gap-1.5">
                        <span class="material-symbols-outlined text-[15px]">flight</span>
                        {{ $pkgItem->item_title }} includes flights — attach the e-ticket below (kind: Ticket).
                    </p>
                @endif
            @endforeach

            @if($booking->attachments->isNotEmpty())
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 mb-4">
                    @foreach($booking->attachments as $doc)
                        <div class="flex items-center gap-2.5 bg-slate-50 border border-slate-200/70 rounded-xl p-2.5">
                            @if($doc->isImage())
                                <img src="{{ asset('storage/' . $doc->path) }}" alt="{{ $doc->label }}" class="w-11 h-11 rounded-lg object-cover shrink-0 border border-slate-200">
                            @else
                                <div class="w-11 h-11 rounded-lg bg-rose-50 text-rose-600 border border-rose-200 flex items-center justify-center shrink-0">
                                    <span class="material-symbols-outlined">picture_as_pdf</span>
                                </div>
                            @endif
                            <div class="flex-1 min-w-0">
                                <p class="text-xs font-bold text-slate-900 truncate">{{ $doc->label }}</p>
                                <p class="text-[10px] text-slate-500 font-medium">
                                    {{ ucfirst($doc->kind) }}
                                    @if($doc->item) · {{ Str::limit($doc->item->item_title, 28) }} @endif
                                </p>
                            </div>
                            <a href="{{ asset('storage/' . $doc->path) }}" target="_blank" class="text-sky-600 hover:text-sky-800 shrink-0" title="View">
                                <span class="material-symbols-outlined text-lg">visibility</span>
                            </a>
                            @if(!in_array($booking->status, ['rejected', 'cancelled', 'expired'], true))
                                <form action="{{ route('admin.bookings.attachments.destroy', [$booking->id, $doc->id]) }}" method="POST" class="shrink-0" onsubmit="return confirm('Remove this document? The customer will no longer see it.')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-rose-500 hover:text-rose-700" title="Remove">
                                        <span class="material-symbols-outlined text-lg">delete</span>
                                    </button>
                                </form>
                            @endif
                        </div>
                    @endforeach
                </div>
            @else
                <p class="text-xs text-slate-400 font-medium mb-4">No documents yet. Upload tickets, vouchers, confirmations or receipts — the customer sees them immediately.</p>
            @endif

            @if(!in_array($booking->status, ['rejected', 'cancelled', 'expired'], true))
                <form action="{{ route('admin.bookings.attachments.store', $booking->id) }}" method="POST" enctype="multipart/form-data" class="grid grid-cols-1 sm:grid-cols-2 gap-3 bg-slate-50 border border-slate-200/70 rounded-2xl p-4">
                    @csrf
                    <div>
                        <label class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 block mb-1">Kind</label>
                        <select name="kind" required class="w-full px-3 py-1.5 rounded-xl border border-slate-200 text-xs font-bold text-slate-900 bg-white focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20">
                            <option value="ticket">Ticket</option>
                            <option value="voucher">Voucher</option>
                            <option value="confirmation">Confirmation</option>
                            <option value="receipt">Receipt</option>
                            <option value="other" selected>Other</option>
                        </select>
                    </div>
                    <div>
                        <label class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 block mb-1">Attach to item (optional)</label>
                        <select name="booking_item_id" class="w-full px-3 py-1.5 rounded-xl border border-slate-200 text-xs font-bold text-slate-900 bg-white focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20">
                            <option value="">Whole booking</option>
                            @foreach($booking->items as $item)
                                <option value="{{ $item->id }}">{{ Str::limit($item->item_title, 40) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 block mb-1">Label (shown to customer)</label>
                        <input type="text" name="label" required maxlength="120" placeholder="e.g. Airline e-ticket — outbound"
                               class="w-full px-3 py-1.5 rounded-xl border border-slate-200 text-xs font-bold text-slate-900 bg-white focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20">
                    </div>
                    <div>
                        <label class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 block mb-1">File (JPG/PNG/WebP/PDF, max 5MB)</label>
                        <input type="file" name="file" required accept=".jpg,.jpeg,.png,.webp,.pdf"
                               class="w-full px-3 py-1.5 rounded-xl border border-slate-200 text-xs font-bold text-slate-900 bg-white focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20">
                    </div>
                    <div class="sm:col-span-2">
                        <button type="submit" class="w-full py-2.5 px-6 rounded-xl bg-sky-600 text-white font-extrabold text-xs transition-all hover:bg-sky-500 cursor-pointer shadow-lg shadow-sky-600/25 flex items-center justify-center gap-2">
                            <span class="material-symbols-outlined text-lg">upload</span>
                            Upload & Send to Customer
                        </button>
                    </div>
                </form>
            @endif
        </div>

        {{-- Status History --}}
        @if($booking->history->isNotEmpty())
            <div class="bg-white rounded-3xl p-6 border border-slate-200/80 shadow-xs">
                <h3 class="text-base font-bold text-slate-900 flex items-center gap-2 border-b border-slate-100 pb-3 mb-4">
                    <span class="material-symbols-outlined text-sky-600">history</span>
                    Booking Status History
                </h3>
                <ol class="relative border-l border-slate-200 ml-3 space-y-4">
                    @foreach($booking->history as $event)
                        <li class="ml-5">
                            <span class="absolute -left-[7px] mt-1 w-3 h-3 rounded-full border-2 border-white bg-sky-500 shadow"></span>
                            <p class="text-xs font-bold text-slate-900">
                                {{ ucfirst(str_replace('_', ' ', $event->to_status)) }}
                                @if($event->from_status)
                                    <span class="text-slate-400 font-medium">(was {{ $event->from_status }})</span>
                                @endif
                            </p>
                            @if($event->note)
                                <p class="text-[11px] text-slate-500">{{ $event->note }}</p>
                            @endif
                            <p class="text-[10px] text-slate-400 font-semibold">{{ $event->created_at->format('M j, Y g:i A') }}</p>
                        </li>
                    @endforeach
                </ol>
            </div>
        @endif

    </div>
@endsection
