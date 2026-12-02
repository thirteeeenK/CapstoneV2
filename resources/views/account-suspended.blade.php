@php
    $suspended = session('suspended');
    $message = 'This account is currently restricted from accessing the SunnyTrips booking platform. Please contact our support team if you believe this is a mistake.';

    if ($suspended) {
        if ($suspended['level'] === 'temporary') {
            $message = 'Your account is temporarily suspended. Access is restored on '
                . ($suspended['expires_at'] ?? 'a later date') . '.';

            if (!empty($suspended['reason'])) {
                $message .= ' Reason: ' . rtrim($suspended['reason'], " .") . '.';
            }
        } else {
            $message = 'Your account has been permanently banned.';

            if (!empty($suspended['banned_at'])) {
                $message .= ' Banned on ' . $suspended['banned_at'] . '.';
            }

            if (!empty($suspended['reason'])) {
                $message .= ' Reason: ' . rtrim($suspended['reason'], " .") . '.';
            }
        }
    }
@endphp

<x-error-page
    code="403"
    subtitle="Account Restricted"
    :title="! $suspended ? 'Your account is restricted' : ($suspended['level'] === 'temporary' ? 'Your account is suspended' : 'Your account has been banned')"
    :message="$message"
    icon="block"
    theme="coral"
    :actions="[['home'], ['support', 'Contact Support']]"
/>
