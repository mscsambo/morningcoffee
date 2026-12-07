<!doctype html>
<html lang="{{ $khmer ? 'km' : 'en' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $khmer ? 'បើកអេប' : 'Open App' }} · {{ config('app.name') }}</title>
    <style>
        body {
            margin: 0;
            min-height: 100dvh;
            display: grid;
            place-items: center;
            font-family: system-ui, sans-serif;
            background: var(--tg-theme-bg-color, #fff8ee);
        }
        a { color: var(--tg-theme-link-color, #67381f); padding: .75rem 1rem; }
    </style>
    @include('partials.khmer-font')
    <script src="https://telegram.org/js/telegram-web-app.js"></script>
</head>
<body>
    <a id="open-app" href="{{ $link }}">{{ $khmer ? 'បើកអេប' : 'Open App' }}</a>
    <script>
        const app = window.Telegram?.WebApp;
        const link = document.getElementById('open-app');

        if (app?.platform && app.platform !== 'unknown') {
            app.ready();
            // The Main Mini App launch supplies signed user data.
            app.openTelegramLink(link.href);
        }
    </script>
</body>
</html>
