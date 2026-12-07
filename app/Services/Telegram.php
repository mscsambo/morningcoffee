<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class Telegram
{
    private const OPEN_APP = ['en' => 'Open App', 'km' => 'បើកអេប'];

    public function isOpenAppKey(string $text): bool
    {
        return in_array(trim($text), self::OPEN_APP, true);
    }

    public function mainAppLink(): ?string
    {
        $username = config('shop.telegram_bot_username');
        return is_string($username) && preg_match('/\A[A-Za-z0-9_]{5,32}\z/', $username)
            ? 'https://t.me/'.$username.'?startapp'
            : null;
    }

    public function openAppReply(string $language): array
    {
        $button = $this->openAppButton($language);
        return $button === null ? [] : ['reply_markup' => ['inline_keyboard' => [[$button]]]];
    }

    public function sendWelcome(int $chat, string $language): void
    {
        $shop = config('app.name');
        $text = $this->appUrl() === null
            ? 'The coffee menu is being configured. Please try again later.'
            : "Welcome to {$shop}! ☕ Browse the menu and order for pickup.\nសូមស្វាគមន៍មកកាន់ {$shop}!\nSend /offers if you would like to receive promotions.";
        $this->call('sendMessage', ['chat_id' => $chat, 'text' => $text] + $this->openAppKeyboard($language));
        $this->syncStartMenu($chat, $language);
    }

    public function refreshOpenAppKeyboard(int $chat, string $language): void
    {
        $keyboard = $this->openAppKeyboard($language);
        if ($keyboard === []) {
            return;
        }
        try {
            $this->call('sendMessage', [
                'chat_id' => $chat,
                'text' => $language === 'km' ? 'ចុច បើកអេប ដើម្បីមើលម៉ឺនុយ។' : 'Use Open App to browse the menu.',
            ] + $keyboard);
        } catch (RuntimeException) {
            // A chat that the bot cannot message can install its keyboard later with /start.
        }
    }

    public function syncStartMenu(int $chat, string $language): void
    {
        $url = $this->appUrl();
        if ($url === null) {
            return;
        }
        $button = [
            'type' => 'web_app',
            'text' => $language === 'km' ? 'ចាប់ផ្តើម' : 'Start',
            'web_app' => ['url' => $url.'/telegram/start?lang='.$language],
        ];
        $cacheKey = 'shop:telegram-menu:'.$chat;
        if (Cache::get($cacheKey) === $button) {
            return;
        }
        try {
            $this->call('setChatMenuButton', ['chat_id' => $chat, 'menu_button' => $button]);
            Cache::put($cacheKey, $button, now()->addDay());
        } catch (RuntimeException) {
            // The inline launch button still works if Telegram cannot update the chat menu.
        }
    }

    private function openAppKeyboard(string $language): array
    {
        $url = $this->appUrl();
        if ($url === null || $this->mainAppLink() === null) {
            return [];
        }
        $button = [
            'text' => self::OPEN_APP[$language],
            'web_app' => ['url' => $url.'/telegram/open?lang='.$language],
        ];

        return ['reply_markup' => [
            'keyboard' => [[$button]],
            'is_persistent' => true,
            'resize_keyboard' => true,
        ]];
    }

    private function openAppButton(string $language): ?array
    {
        $url = $this->appUrl();
        return $url === null ? null : [
            'text' => self::OPEN_APP[$language],
            'web_app' => ['url' => $url],
        ];
    }

    public function staffChatId(): ?int
    {
        $id = filter_var(config('shop.telegram_admin_chat_id'), FILTER_VALIDATE_INT);
        return $id !== false && $id < 0 ? $id : null;
    }

    public function userId(string $initData): ?int
    {
        return $this->user($initData)['id'] ?? null;
    }

    public function user(string $initData): ?array
    {
        $token = config('shop.telegram_token');
        if (!$token || $initData === '' || strlen($initData) > 8192) {
            return null;
        }

        $fields = [];
        foreach (explode('&', $initData) as $part) {
            $pair = explode('=', $part, 2);
            $key = urldecode($pair[0]);
            if (count($pair) !== 2 || !preg_match('/^[a-z_]+$/D', $key) || array_key_exists($key, $fields)) {
                return null;
            }
            $fields[$key] = urldecode($pair[1]);
        }

        $hash = $fields['hash'] ?? '';
        unset($fields['hash']);
        ksort($fields, SORT_STRING);
        $lines = [];
        foreach ($fields as $key => $value) {
            $lines[] = $key.'='.$value;
        }
        $secret = hash_hmac('sha256', $token, 'WebAppData', true);
        $expected = hash_hmac('sha256', implode("\n", $lines), $secret);
        if (!hash_equals($expected, $hash)) {
            return null;
        }

        $authDate = $fields['auth_date'] ?? '';
        $age = time() - (int) $authDate;
        if (!ctype_digit($authDate) || $age < -60 || $age > 3600) {
            return null;
        }

        $user = json_decode($fields['user'] ?? '', true);
        $id = $user['id'] ?? null;

        return is_int($id) && $id > 0 ? $user : null;
    }

    public function call(string $method, array $body = []): array
    {
        $token = config('shop.telegram_token');
        if (!is_string($token) || !preg_match('/^\d+:[A-Za-z0-9_-]+$/D', $token)) {
            throw new RuntimeException('Configure TELEGRAM_BOT_TOKEN first.');
        }

        try {
            $response = Http::connectTimeout(3)->timeout(6)
                ->post('https://api.telegram.org/bot'.$token.'/'.$method, $body);
        } catch (\Illuminate\Http\Client\ConnectionException) {
            throw new RuntimeException('Could not connect to the Telegram Bot API.');
        }

        $data = $response->json();
        if (!$response->successful() || !is_array($data) || ($data['ok'] ?? false) !== true) {
            throw new RuntimeException('Telegram rejected '.$method.' (HTTP '.$response->status().'). Check the bot token and configuration.', $response->status());
        }

        return $data;
    }

    public function appUrl(): ?string
    {
        $url = config('shop.telegram_app_url');
        if (!is_string($url) || !filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            return null;
        }

        return rtrim($url, '/');
    }
}
