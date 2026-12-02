<x-error-page
    code="419"
    subtitle="Page Expired"
    title="Your session expired"
    message="This page was open too long, so your session expired for security. Refresh the page and try again. You may need to re-enter any form details."
    icon="hourglass_bottom"
    theme="amber"
    :actions="[['reload'], ['home']]"
/>
