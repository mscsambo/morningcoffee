@php
    $khmer = request()->query('lang') === 'km';
    $messages = $khmer
        ? ['openInChat' => 'សូមចុច ចាប់ផ្តើម ក្នុងការជជែកជាមួយបត។', 'success' => 'បានធ្វើបច្ចុប្បន្នភាពបត។', 'error' => 'មិនអាចធ្វើបច្ចុប្បន្នភាពបានទេ។ សូមចុច ចាប់ផ្តើម ម្តងទៀត។']
        : ['openInChat' => 'Open Start from your Telegram bot chat.', 'success' => 'Bot updated.', 'error' => 'Could not refresh the bot. Please tap Start again.'];
@endphp
<!doctype html>
<html lang="{{ $khmer ? 'km' : 'en' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $khmer ? 'ចាប់ផ្តើម' : 'Start' }} · {{ config('app.name') }}</title>
    <style>
        body {
            margin: 0;
            min-height: 100dvh;
            display: grid;
            place-items: center;
            font-family: system-ui, sans-serif;
            color: var(--tg-theme-text-color, #352318);
            background: var(--tg-theme-bg-color, #fff8ee);
        }
        p { margin: 1.25rem; text-align: center; }
    </style>
    @include('partials.khmer-font')
    <script src="https://telegram.org/js/telegram-web-app.js"></script>
</head>
<body>
    <p id="status" role="status">{{ $khmer ? 'កំពុងធ្វើបច្ចុប្បន្នភាពបត…' : 'Refreshing the bot…' }}</p>
    <script>
        const messages = {{ Illuminate\Support\Js::from($messages) }};
        const app = window.Telegram?.WebApp;
        const statusMessage = document.getElementById('status');

        async function refreshBot() {
            app?.ready();
            if (!app?.initData) {
                statusMessage.textContent = messages.openInChat;
                return;
            }

            try {
                const response = await fetch('/telegram/start', {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'X-Telegram-Init-Data': app.initData,
                    },
                });
                if (!response.ok || !(await response.json()).ok) {
                    throw new Error('Bot refresh failed');
                }
                statusMessage.textContent = messages.success;
                app.close();
            } catch {
                statusMessage.textContent = messages.error;
            }
        }

        refreshBot();
    </script>
</body>
</html>
