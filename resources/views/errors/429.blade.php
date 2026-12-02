@php
    $retryAfter = null;
    if (isset($exception) && method_exists($exception, 'getHeaders')) {
        $retryAfter = $exception->getHeaders()['Retry-After'] ?? null;
    }
@endphp

<x-error-page
    code="429"
    subtitle="Too Many Requests"
    title="Too many requests"
    message="You've sent too many requests in a short time. Please wait a few seconds, then try again."
    icon="timer"
    theme="ocean"
    :retry-after="$retryAfter ? (int) $retryAfter : null"
    :actions="[['countdown'], ['home']]"
/>
