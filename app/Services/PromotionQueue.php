<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class PromotionQueue
{
    public function queue(int $promotion): bool
    {
        return DB::transaction(function () use ($promotion) {
            $marked = DB::table('promotions')->where('id', $promotion)
                ->whereNull('queued_at')->update(['queued_at' => now(), 'updated_at' => now()]);
            if (!$marked) {
                return false;
            }

            $recipients = DB::table('offer_subscribers')->where('subscribed', true)
                ->selectRaw('? as promotion_id, chat_id, ? as state, ? as updated_at', [$promotion, 'pending', now()->toDateTimeString()]);
            $count = DB::table('promotion_deliveries')->insertUsing(['promotion_id', 'chat_id', 'state', 'updated_at'], $recipients);
            if ($count === 0) {
                DB::table('promotions')->where('id', $promotion)->update(['queued_at' => null]);
            }

            return $count > 0;
        });
    }
}
