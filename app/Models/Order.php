<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    protected $fillable = ['customer_key', 'request_key', 'items', 'total_cents', 'pickup_minutes', 'pickup_at', 'status'];
    protected $casts = ['items' => 'array', 'pickup_at' => 'immutable_datetime'];

    public const STATUSES = ['placed', 'preparing', 'ready', 'completed', 'cancelled'];

    public function customerView(): array
    {
        return [
            'id' => 'KC-'.$this->id,
            'items' => $this->items,
            'total' => (int) $this->total_cents,
            'pickup' => (int) $this->pickup_minutes,
            'pickup_at' => $this->pickup_at->utc()->toIso8601String(),
            'status' => $this->status,
        ];
    }
}
