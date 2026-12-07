<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\MenuItem;
use App\Services\OrderWorkflow;
use App\Services\Telegram;
use App\Services\TelegramCustomers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class OrderController
{
    public static function allowsLocalCheckout(Request $request): bool
    {
        return app()->environment('local')
            && config('shop.local_checkout')
            && in_array($request->getHost(), ['localhost', '127.0.0.1'], true)
            && in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true);
    }

    public function index(Request $request, Telegram $telegram, TelegramCustomers $customers): JsonResponse
    {
        $customer = $this->customer($request, $telegram, $customers);
        $data = $request->validate(['before' => 'sometimes|required|integer|min:1']);
        $pageSize = 50;
        $query = Order::where('customer_key', $customer)->latest('id');
        if (isset($data['before'])) {
            $query->where('id', '<', $data['before']);
        }
        $orders = $query->limit($pageSize + 1)->get();
        $page = $orders->take($pageSize);
        $response = response()->json($page->map->customerView())->header('Cache-Control', 'no-store');
        if ($orders->count() > $pageSize) {
            $response->header('X-Next-Order-Cursor', (string) $page->last()->id);
        }

        return $response;
    }

    public function profile(Request $request, Telegram $telegram, TelegramCustomers $customers): JsonResponse
    {
        $user = $telegram->user((string) $request->header('X-Telegram-Init-Data', ''));
        abort_if($user === null, 401, 'Reopen the Mini App from Telegram to see your profile.');

        $profile = [];
        foreach (['first_name', 'last_name', 'username'] as $field) {
            $profile[$field] = is_string($user[$field] ?? null) ? trim($user[$field]) : '';
        }
        $profile['joined_at'] = $customers->joinedAt($user['id'])->utc()->toIso8601String();
        $profile['can_message'] = ($user['allows_write_to_pm'] ?? false) === true;
        $locale = $user['language_code'] ?? null;
        $profile['language'] = $customers->language($user['id'], is_string($locale) ? $locale : null);
        if ($profile['can_message']) {
            $telegram->syncStartMenu($user['id'], $profile['language']);
        }

        return response()->json($profile)->header('Cache-Control', 'no-store');
    }

    public function language(Request $request, Telegram $telegram, TelegramCustomers $customers): JsonResponse
    {
        $id = $telegram->userId((string) $request->header('X-Telegram-Init-Data', ''));
        abort_if($id === null, 401, 'Reopen the Mini App from Telegram and try again.');
        $data = $request->validate(['language' => ['required', Rule::in(['en', 'km'])]]);
        $customers->saveLanguage($id, $data['language']);
        $telegram->syncStartMenu($id, $data['language']);
        $telegram->refreshOpenAppKeyboard($id, $data['language']);

        return response()->json(['language' => $data['language']])->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, Telegram $telegram, TelegramCustomers $customers, OrderWorkflow $workflow): JsonResponse
    {
        $customer = $this->customer($request, $telegram, $customers);
        $data = $request->validate([
            'request_key' => ['required', 'uuid'],
            'pickup' => ['required', 'integer', Rule::in(config('shop.pickup_minutes'))],
            'items' => ['required', 'array', 'list', 'min:1', 'max:30'],
            'items.*' => ['required', 'array:id,size,sugar,qty'],
            'items.*.id' => ['required', 'integer', 'min:1'],
            'items.*.size' => ['nullable', 'string', Rule::in(config('shop.sizes'))],
            'items.*.sugar' => ['nullable', 'string', Rule::in(config('shop.sweetness'))],
            'items.*.qty' => ['required', 'integer', 'between:1,20'],
        ]);

        $key = strtolower($data['request_key']);
        $existing = Order::where('customer_key', $customer)->where('request_key', $key)->first();
        if ($existing) {
            return response()->json($existing->customerView());
        }

        $menu = MenuItem::where('active', true)->whereIn('id', array_column($data['items'], 'id'))->get()->keyBy('id');
        $items = [];
        $total = 0;
        foreach ($data['items'] as $index => $item) {
            $product = $menu->get((int) $item['id']);
            if (!$product) {
                throw ValidationException::withMessages(['items.'.$index => 'A menu item is unavailable. Refresh the menu and try again.']);
            }
            $drink = $product->temperature !== null;
            $size = $item['size'] ?? null;
            $sugar = $item['sugar'] ?? null;
            if ($drink && ($size === null || $sugar === null)) {
                throw ValidationException::withMessages(['items.'.$index => 'Choose a drink size and sweetness.']);
            }
            if (!$drink && ($size !== null || $sugar !== null)) {
                throw ValidationException::withMessages(['items.'.$index => 'Food items do not have drink options.']);
            }
            $unit = $product->priceForSize($size);
            $qty = (int) $item['qty'];
            $total += $unit * $qty;
            $items[] = [
                'id' => (int) $item['id'], 'name_en' => $product->name_en, 'name_km' => $product->name_km,
                'size' => $size, 'sugar' => $sugar, 'qty' => $qty, 'unit_cents' => $unit,
            ];
        }

        $order = Order::firstOrCreate(
            ['customer_key' => $customer, 'request_key' => $key],
            [
                'items' => $items, 'total_cents' => $total, 'pickup_minutes' => (int) $data['pickup'],
                'pickup_at' => now()->addMinutes((int) $data['pickup']), 'status' => 'placed',
            ],
        );

        if ($order->wasRecentlyCreated && str_starts_with($customer, 'telegram:')) {
            $chat = (int) substr($customer, 9);
            try {
                $telegram->call('sendMessage', [
                    'chat_id' => $chat,
                    'text' => sprintf("%s order #%s received.\nTotal: $%.2f. Pay at pickup.\nPickup: in %d minutes.",
                        config('app.name'), $order->number(), $order->total_cents / 100, $order->pickup_minutes),
                ] + $telegram->openAppReply($customers->language($chat)));
            } catch (RuntimeException) {
                logger()->warning('Telegram order confirmation could not be delivered.', ['order_id' => $order->id]);
            }
        }
        if ($order->wasRecentlyCreated) {
            $workflow->announce($order);
        }

        return response()->json($order->customerView(), $order->wasRecentlyCreated ? 201 : 200);
    }

    private function customer(Request $request, Telegram $telegram, TelegramCustomers $customers): string
    {
        $initData = (string) $request->header('X-Telegram-Init-Data', '');
        if ($initData !== '') {
            $id = $telegram->userId($initData);
            abort_if($id === null, 401, 'Reopen the Mini App from Telegram and try again.');
            $customers->joinedAt($id);
            return 'telegram:'.$id;
        }

        abort_unless(self::allowsLocalCheckout($request), 401, 'Open the Mini App from Telegram to order.');
        $id = $request->session()->get('shop_customer');
        if (!$id) {
            $id = (string) Str::uuid();
            $request->session()->put('shop_customer', $id);
        }

        return 'local:'.$id;
    }
}
