<x-error-page
    code="400"
    subtitle="Bad Request"
    title="We couldn't process that request"
    message="Something in the request was invalid, so nothing was processed. Please go back and try again."
    icon="report"
    theme="amber"
    :actions="[['back'], ['home']]"
/>
