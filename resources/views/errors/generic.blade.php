<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta
        name="viewport"
        content="width=device-width, initial-scale=1"
    >
    <title>{{ $status }} | {{ config('app.name') }}</title>
</head>

<body style="font-family: system-ui, sans-serif; display: flex; min-height: 100vh; align-items: center; justify-content: center; margin: 0;">
    <main style="max-width: 32rem; padding: 1rem; text-align: center;">
        <h1 style="font-size: 3rem; margin: 0 0 1rem;">{{ $status }}</h1>
        <p>{{ $synapseMessage }}</p>
        <p>
            <a href="{{ url('/') }}">{{ __('Go Home') }}</a>
            &middot;
            <a href="javascript:location.reload()">{{ __('Try again') }}</a>
        </p>
    </main>
</body>

</html>
