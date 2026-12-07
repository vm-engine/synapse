<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta
        http-equiv="X-UA-Compatible"
        content="IE=edge"
    >
    <meta
        name="viewport"
        content="width=device-width, initial-scale=1, shrink-to-fit=no"
    >
    <title>419 - Page Expired | {{ config('app.name') }}</title>

    {{-- Theme CDN Headers (fonts etc. — declared in theme.json) --}}
    @themeHeaders('guest')

    {{-- Theme CDN Styles + Vite (base.css + guest.css via ThemeService) --}}
    @themeStyles('guest')
</head>

<body
    class="min-h-screen bg-gray-50 text-slate-900 antialiased dark:bg-neutral-900 dark:text-neutral-200"
>
    <script nonce="{{ csp_nonce() }}">
        try {
            if (JSON.parse(localStorage.getItem('darkMode')) === true) {
                document.body.classList.add('dark');
            }
        } catch (e) {}
    </script>

    <main class="relative flex min-h-screen flex-col items-center justify-center overflow-hidden bg-gray-50 px-6 dark:bg-neutral-900">
        {{-- Foreground Content --}}
        <div class="relative z-10 mx-auto max-w-lg pb-28 text-center sm:pb-40 md:pb-44">
            <h1 class="mb-3 text-4xl font-semibold tracking-tight text-slate-900 sm:text-5xl dark:text-neutral-100">
                Page expired
            </h1>
            <p class="mx-auto mb-8 max-w-md text-sm leading-relaxed text-slate-500 sm:text-base dark:text-neutral-400">
                Your session has expired. This usually happens when the page has been inactive for too long. Refresh the page and try again.
            </p>

            <div class="flex flex-col items-center justify-center gap-3 sm:flex-row">
                <button
                    type="button"
                    data-error-action="reload"
                    class="btn primary w-full sm:w-auto"
                >
                    <i class="ph ph-arrow-clockwise"></i>
                    Refresh Page
                </button>

                <a
                    href="{{ url('/') }}"
                    class="btn secondary w-full sm:w-auto dark:text-white"
                >
                    <i class="ph ph-house"></i>
                    Go Home
                </a>
            </div>
        </div>

        {{-- Giant Watermark 419 --}}
        <div
            aria-hidden="true"
            class="pointer-events-none absolute inset-x-0 -bottom-6 flex justify-center select-none sm:-bottom-10 md:-bottom-24"
        >
            <span class="text-[11rem] font-bold leading-[0.82] tracking-tight text-slate-200/80 sm:text-[17rem] md:text-[23rem] lg:text-[36rem] dark:text-neutral-800/80">
                419
            </span>
        </div>
    </main>

    <script nonce="{{ csp_nonce() }}">
        document.querySelectorAll('[data-error-action]').forEach(function (button) {
            button.addEventListener('click', function () {
                if (button.dataset.errorAction === 'back') {
                    window.history.back();
                } else {
                    window.location.reload();
                }
            });
        });
    </script>
</body>

</html>
