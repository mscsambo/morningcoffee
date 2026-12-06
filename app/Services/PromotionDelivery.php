<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PromotionDelivery
{
    public function __construct(private Telegram $telegram) {}

    public function run(int $limit): array
    {
        $counts = ['sent' => 0, 'failed' => 0, 'skipped' => 0, 'paused' => 0];
        $lock = Cache::lock('shop:promotion-delivery', 120);
        if (!$lock->get()) {
            return $counts;
        }

        try {
            $queue = DB::table('promotion_deliveries');
            // A worker crash may leave an uncertain send. Mark it for review rather than sending it twice.
            $counts['failed'] = (clone $queue)->where('state', 'sending')
                ->where('updated_at', '<', now()->subMinutes(2))
                ->update(['state' => 'failed', 'updated_at' => now()]);
            $batch = (clone $queue)->where('state', 'pending')->orderBy('id')->limit($limit)->get();
            $deadline = microtime(true) + 40;
            foreach ($batch as $delivery) {
                if (microtime(true) >= $deadline) {
                    break;
                }

                $record = (clone $queue)->where('id', $delivery->id);
                $promotion = DB::table('promotions')->find($delivery->promotion_id);
                $subscribed = DB::table('offer_subscribers')->where('chat_id', $delivery->chat_id)
                    ->where('subscribed', true)->exists();
                if (!$subscribed) {
                    $record->update(['state' => 'skipped', 'updated_at' => now()]);
                    $counts['skipped']++;
                    continue;
                }

                $record->update(['state' => 'sending', 'updated_at' => now()]);
                $parts = array_filter([$promotion->message_en, $promotion->message_km]);
                $parts[] = 'Send /stopoffers to unsubscribe.';
                try {
                    $this->telegram->call('sendMessage', [
                        'chat_id' => (int) $delivery->chat_id,
                        'text' => implode("\n\n", $parts),
                    ]);
                    $state = 'sent';
                } catch (RuntimeException $error) {
                    if ($error->getCode() === 429) {
                        $record->update(['state' => 'pending', 'updated_at' => now()]);
                        $counts['paused']++;
                        break;
                    }
                    $state = 'failed';
                }
                $record->update(['state' => $state, 'updated_at' => now()]);
                $counts[$state]++;
            }

            return $counts;
        } finally {
            $lock->release();
        }
    }
}
