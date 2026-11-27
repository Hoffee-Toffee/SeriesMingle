<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Not Found | SeriesMingle</title>
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#0a2553">
    <link rel="stylesheet" href="{{ asset('react-mapped/styles/app.css') }}">
    <link rel="stylesheet" href="{{ asset('react-mapped/styles/theme.css') }}">
    <script src="https://kit.fontawesome.com/251912c541.js" crossorigin="anonymous"></script>
</head>
<body>
    @include('components.react-mapped.loading')
    <div id="app">
        <div id="not-found">
            @include('components.react-mapped.nav-project')
            <main style="color: var(--textSec)">
                <h1>404</h1>
                <h2>Page not found</h2>
                <p>The page you are looking for does not exist.</p>
            </main>
        </div>
    </div>
</body>
</html>
