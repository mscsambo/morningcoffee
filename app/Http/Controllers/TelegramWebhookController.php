<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\Telegram;
use App\Services\TelegramCustomers;
use App\Services\TelegramStaff;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class TelegramWebhookController
{
    public function __invoke(Request $request, Telegram $telegram, TelegramStaff $staff, TelegramCustomers $customers): JsonResponse
    {
        $secret = (string) config('shop.telegram_webhook_secret');
        abort_unless($secret !== '' && hash_equals($secret, (string) $request->header('X-Telegram-Bot-Api-Secret-Token')), 403);

        if ($request->has('callback_query') || in_array($request->input('message.chat.type'), ['group', 'supergroup'], true)) {
            try {
                if ($request->has('callback_query')) {
                    $staff->callback($request);
                } else {
                    $staff->message($request);
                }
            } catch (RuntimeException) {
                return response()->json(['ok' => false], 502);
            }
            return response()->json(['ok' => true]);
        }

        $chatId = $request->input('message.chat.id');
        $text = $request->input('message.text');
        if (!is_int($chatId) || $request->input('message.chat.type') !== 'private' || !is_string($text)) {
            return response()->json(['ok' => true]);
        }

        $command = strtolower(strtok(trim($text), " \t\n") ?: '');
        $command = explode('@', $command, 2)[0];
        $locale = $request->input('message.from.language_code');
        $language = $customers->language($chatId, is_string($locale) ? $locale : null);
        $shopName = config('app.name');
        if (in_array($command, ['/start', '/menu'], true) || $telegram->isOpenAppKey($text)) {
            $customers->joinedAt($chatId);
            return $this->welcome($telegram, $chatId, $language);
        }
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
                fn (Order $order) => sprintf('#%s · %s · $%.2f', $order->number(), match ($order->status) {
                    'ready' => 'Ready for pickup',
                    'delivered' => 'Picked up',
                    default => ucfirst($order->status),
                }, $order->total_cents / 100)
            )->implode("\n");
        } else {
            return response()->json(['ok' => true]);
        }

        $message = ['chat_id' => $chatId, 'text' => $reply] + $telegram->openAppReply($language);

        try {
            $telegram->call('sendMessage', $message);
        } catch (RuntimeException) {
            return response()->json(['ok' => false], 502);
        }
        return response()->json(['ok' => true]);
    }

    public function refresh(Request $request, Telegram $telegram, TelegramCustomers $customers): JsonResponse
    {
        $user = $telegram->user((string) $request->header('X-Telegram-Init-Data', ''));
        abort_if($user === null, 401, 'Open Start from your Telegram bot chat.');
        $locale = $user['language_code'] ?? null;
        $customers->joinedAt($user['id']);

        return $this->welcome($telegram, $user['id'], $customers->language($user['id'], is_string($locale) ? $locale : null));
    }

    private function welcome(Telegram $telegram, int $chat, string $language): JsonResponse
    {
        try {
            $telegram->sendWelcome($chat, $language);
        } catch (RuntimeException) {
            return response()->json(['ok' => false], 502);
        }

        return response()->json(['ok' => true]);
    }
}
