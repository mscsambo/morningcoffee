<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class Telegram
{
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
