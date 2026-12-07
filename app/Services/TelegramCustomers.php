<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class TelegramCustomers
{
    public function language(int $id, ?string $default = null): string
    {
        $saved = DB::table('telegram_customers')->where('telegram_user_id', $id)->value('language');
        return $saved ?? (str_starts_with(strtolower($default ?? ''), 'km') ? 'km' : 'en');
    }

    public function saveLanguage(int $id, string $language): void
    {
        $this->joinedAt($id);
        DB::table('telegram_customers')->where('telegram_user_id', $id)->update(['language' => $language]);
    }

    public function joinedAt(int $id): Carbon
    {
        $customer = DB::table('telegram_customers')->where('telegram_user_id', $id);
        $joined = $customer->value('joined_at');
        if ($joined === null) {
            $firstOrder = Order::where('customer_key', 'telegram:'.$id)->min('created_at');
            $firstSubscription = DB::table('offer_subscribers')->where('chat_id', $id)->value('created_at');
            $firstActivity = array_filter([$firstOrder, $firstSubscription]);
            DB::table('telegram_customers')->insertOrIgnore([
                'telegram_user_id' => $id,
                'joined_at' => $firstActivity ? min($firstActivity) : now(),
            ]);
            $joined = $customer->value('joined_at');
        }

        return Carbon::parse($joined);
    }
}
