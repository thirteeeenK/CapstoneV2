<x-error-page
    code="500"
    subtitle="Internal Server Error"
    title="Something went wrong on our end"
    message="An unexpected error occurred. Please try again in a moment. If the problem continues, contact support."
    icon="thunderstorm"
    theme="storm"
    :actions="[['reload', 'Try Again'], ['home']]"
/>
