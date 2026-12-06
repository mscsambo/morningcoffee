<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\Telegram;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class TelegramWebhookController
{
    public function __invoke(Request $request, Telegram $telegram): JsonResponse
    {
        $secret = (string) config('shop.telegram_webhook_secret');
        abort_unless($secret !== '' && hash_equals($secret, (string) $request->header('X-Telegram-Bot-Api-Secret-Token')), 403);

        $chatId = $request->input('message.chat.id');
        $text = $request->input('message.text');
        if (!is_int($chatId) || $request->input('message.chat.type') !== 'private' || !is_string($text)) {
            return response()->json(['ok' => true]);
        }

        $command = strtolower(strtok(trim($text), " \t\n") ?: '');
        $command = explode('@', $command, 2)[0];
        $url = $telegram->appUrl();
        $shopName = config('app.name');
        if (in_array($command, ['/offers', '/stopoffers'], true)) {
            $subscribe = $command === '/offers';
            DB::table('offer_subscribers')->upsert([
                ['chat_id' => $chatId, 'subscribed' => $subscribe, 'created_at' => now(), 'updated_at' => now()],
            ], ['chat_id'], ['subscribed', 'updated_at']);
            $reply = $subscribe
                ? "You're subscribed to {$shopName} offers. Send /stopoffers anytime to unsubscribe."
                : "You are unsubscribed from {$shopName} offers. Send /offers to subscribe again.";
        } elseif ($command === '/orders') {
            $orders = Order::where('customer_key', 'telegram:'.$chatId)->latest('id')->limit(5)->get();
            $reply = $orders->isEmpty() ? 'You have no orders yet.' : $orders->map(
                fn (Order $order) => sprintf('#KC-%d · %s · $%.2f', $order->id, ucfirst($order->status), $order->total_cents / 100)
            )->implode("\n");
        } elseif (in_array($command, ['/start', '/menu'], true)) {
            $reply = $url
                ? "Welcome to {$shopName}! ☕ Browse the menu and order for pickup.\nសូមស្វាគមន៍មកកាន់ {$shopName}!\nSend /offers if you would like to receive promotions."
                : 'The coffee menu is being configured. Please try again later.';
        } else {
            return response()->json(['ok' => true]);
        }

        $message = ['chat_id' => $chatId, 'text' => $reply];
        if ($url) {
            $message['reply_markup'] = ['inline_keyboard' => [[
                ['text' => 'Open coffee menu', 'web_app' => ['url' => $url]],
            ]]];
        }

        try {
            $telegram->call('sendMessage', $message);
        } catch (RuntimeException) {
            return response()->json(['ok' => false], 502);
        }

        return response()->json(['ok' => true]);
    }
}
