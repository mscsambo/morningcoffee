<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    protected $fillable = ['customer_key', 'request_key', 'items', 'total_cents', 'pickup_minutes', 'pickup_at', 'status'];
    protected $casts = ['items' => 'array', 'pickup_at' => 'immutable_datetime'];

    public const STATUSES = ['placed', 'accepted', 'delivered', 'preparing', 'ready', 'completed', 'cancelled'];
    public const STAFF_ACTIONS = [
        'accepted' => ['Accept order', 'ទទួលការកម្មង់'],
        'ready' => ['Ready for pickup', 'រួចរាល់សម្រាប់មកយក'],
        'delivered' => ['Delivered', 'បានប្រគល់ជូន'],
    ];

    public function nextStaffStatus(): ?string
    {
        return match ($this->status) {
            'placed' => 'accepted',
            'accepted', 'preparing' => 'ready',
            'ready' => 'delivered',
            default => null,
        };
    }

    public function number(): string
    {
        $placedAt = $this->created_at ?? $this->pickup_at->subMinutes($this->pickup_minutes);
        return sprintf('ORD-%s-%04d', $placedAt->toImmutable()->setTimezone('Asia/Phnom_Penh')->format('Ymd'), $this->id);
    }

    public function customerView(): array
    {
        return [
            'id' => $this->number(),
            'items' => $this->items,
            'total' => (int) $this->total_cents,
            'pickup' => (int) $this->pickup_minutes,
            'pickup_at' => $this->pickup_at->utc()->toIso8601String(),
            'status' => $this->status,
        ];
    }
}
