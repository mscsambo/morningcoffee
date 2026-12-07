<?php

use App\Models\Order;
use App\Services\Telegram;
use Illuminate\Support\Facades\Artisan;

Artisan::command('telegram:webhook', function (Telegram $telegram) {
    $url = $telegram->appUrl();
    $secret = (string) config('shop.telegram_webhook_secret');
    if (!$url || !preg_match('/^[A-Za-z0-9_-]{1,256}$/D', $secret)) {
        $this->error('Set TELEGRAM_MINI_APP_URL to the HTTPS app root and configure TELEGRAM_WEBHOOK_SECRET.');
        return 1;
    }
    try {
        $telegram->call('setWebhook', [
            'url' => $url.'/telegram/webhook',
            'secret_token' => $secret,
            'allowed_updates' => ['message', 'callback_query'],
        ]);
    } catch (RuntimeException $error) {
        $this->error($error->getMessage());
        return 1;
    }
    $this->info('Telegram webhook registered.');
    return 0;
})->purpose('Register the HTTPS webhook for this Telegram bot');

Artisan::command('telegram:webhook-info', function (Telegram $telegram) {
    try {
        $info = $telegram->call('getWebhookInfo')['result'];
    } catch (RuntimeException $error) {
        $this->error($error->getMessage());
        return 1;
    }
    $this->line('URL: '.($info['url'] ?: '(not registered)'));
    $this->line('Pending updates: '.($info['pending_update_count'] ?? 0));
    if (!empty($info['last_error_message'])) {
        $this->line('Last error: '.$info['last_error_message']);
    }
    return 0;
})->purpose('Inspect Telegram webhook delivery');

Artisan::command('orders:list {--limit=20}', function () {
    $orders = Order::latest('id')->limit(max(1, min(100, (int) $this->option('limit'))))->get();
    $this->table(['Order', 'Items', 'Total', 'Pickup (Phnom Penh)', 'Status'], $orders->map(fn (Order $order) => [
        $order->number(),
        collect($order->items)->map(fn (array $item) => $item['qty'].' × '.$item['name_en']
            .($item['size'] ? " ({$item['size']}, {$item['sugar']}%)" : ''))->implode(', '),
        '$'.number_format($order->total_cents / 100, 2),
        $order->pickup_at->setTimezone('Asia/Phnom_Penh')->format('Y-m-d H:i'),
        $order->status,
    ]));
})->purpose('List recent pickup orders');

Artisan::command('orders:status {order} {status}', function () {
    $reference = strtoupper($this->argument('order'));
    $publicNumber = preg_match('/^ORD-\d{8}-(\d+)$/D', $reference, $parts) === 1;
    $id = $publicNumber ? $parts[1] : preg_replace('/^KC-/', '', $reference);
    $status = $this->argument('status');
    if (!ctype_digit($id) || !in_array($status, Order::STATUSES, true)) {
        $this->error('Use an order number such as ORD-20261206-0001 and one of: '.implode(', ', Order::STATUSES));
        return 1;
    }
    $order = Order::find($id);
    if (!$order || ($publicNumber && $order->number() !== $reference)) {
        $this->error('Order not found.');
        return 1;
    }
    $order->update(['status' => $status]);
    $this->info($order->number().' updated to '.$status.'.');
    return 0;
})->purpose('Update a pickup order’s status');

Artisan::command('shop:admin {email}', function () {
    $email = strtolower($this->argument('email'));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) {
        $this->error('Enter a valid email address.');
        return 1;
    }
    if (\Illuminate\Support\Facades\DB::table('shop_admins')->where('email', $email)->exists()) {
        $this->error('That administrator already exists. Use shop:admin-password to reset the password.');
        return 1;
    }
    $password = $this->secret('Password (12 to 72 bytes)');
    if (!is_string($password) || strlen($password) < 12 || strlen($password) > 72 || $password !== $this->secret('Confirm password')) {
        $this->error('Use a password of 12 to 72 bytes and confirm it exactly.');
        return 1;
    }
    \Illuminate\Support\Facades\DB::table('shop_admins')->insert([
        'email' => $email, 'password' => \Illuminate\Support\Facades\Hash::make($password), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->info('Admin account created. Open /admin to sign in.');
    return 0;
})->purpose('Create an administrator account');

Artisan::command('shop:admin-password {email}', function () {
    $email = strtolower($this->argument('email'));
    $admin = \Illuminate\Support\Facades\DB::table('shop_admins')->where('email', $email)->first();
    if (!$admin) {
        $this->error('No administrator has that email.');
        return 1;
    }
    $password = $this->secret('New password (12 to 72 bytes)');
    if (!is_string($password) || strlen($password) < 12 || strlen($password) > 72 || $password !== $this->secret('Confirm password')) {
        $this->error('Use a password of 12 to 72 bytes and confirm it exactly.');
        return 1;
    }
    \Illuminate\Support\Facades\DB::table('shop_admins')->where('id', $admin->id)->update([
        'password' => \Illuminate\Support\Facades\Hash::make($password), 'updated_at' => now(),
    ]);
    $this->info('Admin password updated.');
    return 0;
})->purpose('Reset an administrator password');

Artisan::command('promotions:deliver {--limit=20}', function (\App\Services\PromotionDelivery $worker) {
    if (!config('shop.telegram_token')) {
        $this->error('Configure the Telegram bot before sending promotions.');
        return 1;
    }
    $counts = $worker->run(max(1, min(25, (int) $this->option('limit'))));
    foreach ($counts as $state => $count) {
        $this->line(ucfirst($state).': '.$count);
    }
    return 0;
})->purpose('Send a batch of queued promotions to opted-in Telegram users');

\Illuminate\Support\Facades\Schedule::command('promotions:deliver')
    ->everyMinute()->when(fn () => (bool) config('shop.telegram_token'));
