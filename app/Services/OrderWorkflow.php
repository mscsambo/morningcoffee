<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class OrderWorkflow
{
    public function __construct(private Telegram $telegram, private TelegramCustomers $customers) {}

    public function change(Order $order, string $status): bool
    {
        if ($order->status === $status) {
            return false;
        }
        $next = $order->nextStaffStatus();
        if ($next === null || ($status !== $next && $status !== 'cancelled')) {
            throw ValidationException::withMessages(['status' => 'This action is unavailable for the current order status.']);
        }
        if (!Order::whereKey($order->id)->where('status', $order->status)->update(['status' => $status])) {
            throw ValidationException::withMessages(['status' => 'This order changed. Check the latest status and try again.']);
        }

        $order->status = $status;
        return true;
    }

    public function notify(Order $order): array
    {
        $customer = null;
        $message = match ($order->status) {
            'accepted' => "Seller accept order\nកាម្មង់របស់អ្នក ត្រូវបានលក់ទទួល បាននឹងកំពុងរៀបចំ",
            'ready' => "Order ready\nកាម្មង់របស់អ្នក ត្រូវបានរៀបចំរួចរាល់អ្នកអាចទៅយកបាន",
            'delivered' => "Order delivered\nអរគុណការកម្មង់របស់អ្នកបានទទួលរួចរាល់ អរគុណសម្រាប់ការគាំទ្រ Morning Cafe",
            default => null,
        };
        if ($message !== null && str_starts_with($order->customer_key, 'telegram:')) {
            $chat = (int) substr($order->customer_key, 9);
            $customer = $this->send($order, 'customer', [
                'chat_id' => $chat,
                'text' => config('app.name').' · #'.$order->number()."\n".$message,
            ] + $this->telegram->openAppReply($this->customers->language($chat)));
        }

        return ['customer' => $customer, 'staff group' => $this->announce($order, $customer)];
    }

    public function announce(Order $order, ?bool $customerNotified = null): ?bool
    {
        $chat = $this->telegram->staffChatId();
        if ($chat === null) {
            return null;
        }
        $status = match ($order->status) {
            'placed' => '🛒 New order',
            'accepted' => '✅ Accepted',
            'ready' => '☕ Ready for pickup',
            'delivered' => '📦 Delivered · Picked up',
            default => ucfirst($order->status),
        };
        $pickup = $order->pickup_at->setTimezone('Asia/Phnom_Penh')->format('d M, H:i');
        $items = collect($order->items)->map(fn ($item) => $item['qty'].' × '.$item['name_en']
            .($item['size'] ? ' ('.$item['size'].', '.$item['sugar'].'% sweetness)' : ''))->implode("\n");
        $body = [
            'chat_id' => $chat,
            'text' => Str::limit(sprintf("%s · #%s\nPickup %s · $%.2f\n%s",
                $status, $order->number(), $pickup, $order->total_cents / 100, $items), 3900, '…'),
        ];
        if ($customerNotified === false) {
            $body['text'] .= "\nCustomer notification could not be sent in Telegram.";
        }
        if ($next = $order->nextStaffStatus()) {
            $body['reply_markup'] = ['inline_keyboard' => [[[
                'text' => implode(' · ', Order::STAFF_ACTIONS[$next]),
                'callback_data' => 'order:'.$next.':'.$order->id,
            ]]]];
        }

        return $this->send($order, 'staff group', $body);
    }

    private function send(Order $order, string $recipient, array $body): bool
    {
        try {
            $this->telegram->call('sendMessage', $body);
            return true;
        } catch (RuntimeException) {
            logger()->warning('Telegram order notification failed.', [
                'order_id' => $order->id, 'status' => $order->status, 'recipient' => $recipient,
            ]);
            return false;
        }
    }
}
