<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class TelegramStaff
{
    public function __construct(
        private Telegram $telegram,
        private OrderWorkflow $orders,
        private PromotionQueue $promotions,
    ) {}

    public function message(Request $request): void
    {
        $chat = $request->input('message.chat.id');
        $user = $request->input('message.from.id');
        $text = $request->input('message.text');
        if (!is_int($chat) || $chat >= 0 || !is_int($user) || !is_string($text)
            || $request->input('message.sender_chat') !== null
            || !preg_match('/^\/(staffid|promotion|broadcast)(?:@(\w+))?(?:\s+([\s\S]*))?$/iD', trim($text), $parts)) {
            return;
        }
        $command = strtolower($parts[1]);
        if (($command !== 'staffid' && $chat !== $this->telegram->staffChatId()) || !$this->isAdmin($chat, $user)) {
            return;
        }
        if (!empty($parts[2]) && strcasecmp($parts[2], $this->telegram->call('getMe')['result']['username'] ?? '') !== 0) {
            return;
        }
        if ($command === 'staffid') {
            $this->telegram->call('sendMessage', ['chat_id' => $chat, 'text' => 'Staff group ID: '.$chat]);
            return;
        }
        $draft = trim($parts[3] ?? '');
        if ($draft === '' || mb_strlen($draft) > 1600) {
            $this->telegram->call('sendMessage', ['chat_id' => $chat, 'text' => 'Use /promotion followed by your message (up to 1,600 characters).']);
            return;
        }
        $update = $request->input('update_id');
        if (!is_int($update)) {
            return;
        }
        DB::table('promotions')->insertOrIgnore([
            'telegram_update_id' => $update, 'message_en' => $draft, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $id = DB::table('promotions')->where('telegram_update_id', $update)->value('id');
        if ($id !== null) {
            $this->telegram->call('sendMessage', [
                'chat_id' => $chat,
                'text' => "Promotion preview · #{$id}\n\n{$draft}\n\nQueue this for customers who opted in?",
                'reply_markup' => ['inline_keyboard' => [[[
                    'text' => 'Queue promotion', 'callback_data' => 'promotion:queue:'.$id,
                ]]]],
            ]);
        }
    }

    public function callback(Request $request): void
    {
        $chat = $request->input('callback_query.message.chat.id');
        $user = $request->input('callback_query.from.id');
        $id = $request->input('callback_query.id');
        $data = $request->input('callback_query.data');
        if (!is_string($id)) {
            return;
        }
        if (!is_int($chat) || $chat !== $this->telegram->staffChatId() || !is_int($user) || !$this->isAdmin($chat, $user)) {
            $this->answer($id, 'Only admins in the configured staff group can do this.');
            return;
        }
        if (!is_string($data) || !preg_match('/^(order:(accepted|ready|delivered)|promotion:queue):(\d+)$/D', $data, $parts)) {
            $this->answer($id, 'This action is unavailable.');
            return;
        }
        if ($parts[1] === 'promotion:queue') {
            $queued = $this->promotions->queue((int) $parts[3]);
            $this->answer($id, $queued ? 'Promotion queued for opted-in customers.' : 'Already queued or no customers are subscribed.');
            if ($queued) {
                $this->clearButtons($request, $chat);
            }
            return;
        }

        $order = Order::find((int) $parts[3]);
        if ($parts[2] === 'delivered' && $order?->nextStaffStatus() === 'ready') {
            $this->answer($id, 'Mark the order Ready for pickup first.');
            if ($this->orders->announce($order)) {
                $this->clearButtons($request, $chat);
            }
            return;
        }
        try {
            $changed = $order && $this->orders->change($order, $parts[2]);
        } catch (ValidationException) {
            $this->answer($id, 'This action is no longer available for the order.');
            return;
        }
        $this->answer($id, $changed ? 'Order marked '.$order->status.'.' : 'Order already updated or unavailable.');
        $this->clearButtons($request, $chat);
        if ($changed) {
            $this->orders->notify($order);
        }
    }

    private function isAdmin(int $chat, int $user): bool
    {
        try {
            $member = $this->telegram->call('getChatMember', ['chat_id' => $chat, 'user_id' => $user])['result'];
            return in_array($member['status'] ?? null, ['creator', 'administrator'], true);
        } catch (RuntimeException) {
            return false;
        }
    }

    private function answer(string $id, string $text): void
    {
        try {
            $this->telegram->call('answerCallbackQuery', ['callback_query_id' => $id, 'text' => $text]);
        } catch (RuntimeException) {
            // Telegram may have expired the button tap while the action was being processed.
        }
    }

    private function clearButtons(Request $request, int $chat): void
    {
        $message = $request->input('callback_query.message.message_id');
        if (!is_int($message)) {
            return;
        }
        try {
            $this->telegram->call('editMessageReplyMarkup', [
                'chat_id' => $chat, 'message_id' => $message, 'reply_markup' => ['inline_keyboard' => []],
            ]);
        } catch (RuntimeException) {
            // The stored order and queue states still prevent repeated actions.
        }
    }
}
