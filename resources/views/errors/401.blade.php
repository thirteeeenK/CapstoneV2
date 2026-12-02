<x-error-page
    code="401"
    subtitle="Unauthorized"
    title="Sign in to continue"
    message="You need to sign in to view this page. After you sign in, we'll bring you back here."
    icon="lock"
    theme="sky"
    :actions="[['signin'], ['home']]"
/>
