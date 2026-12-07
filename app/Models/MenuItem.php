<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MenuItem extends Model
{
    public const PRICE_RULE = 'regex:/^\d{1,5}(?:\.\d{1,2})?$/D';

    protected $fillable = [
        'name_en', 'name_km', 'price_cents', 'small_price_cents', 'large_price_cents',
        'category', 'temperature', 'poster', 'active',
    ];
    protected $casts = ['active' => 'boolean'];

    public function menuCategory(): BelongsTo
    {
        return $this->belongsTo(MenuCategory::class, 'category', 'slug');
    }

    public function posterUrl(): ?string
    {
        if ($this->poster) {
            return '/menu/'.$this->id.'/poster?v='.$this->updated_at->timestamp;
        }

        return $this->sample_image ? '/'.$this->sample_image : null;
    }

    public function priceForSize(?string $size = null): int
    {
        return match ($size) {
            'S' => (int) ($this->small_price_cents ?? $this->price_cents),
            'L' => (int) ($this->large_price_cents ?? ($this->price_cents + config('shop.large_surcharge'))),
            default => (int) $this->price_cents,
        };
    }

    public static function priceToCents(string $price): int
    {
        [$whole, $fraction] = array_pad(explode('.', $price, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    public function sizePrices(): array
    {
        if ($this->temperature === null) {
            return [];
        }

        $sizes = config('shop.sizes');
        return array_combine($sizes, array_map($this->priceForSize(...), $sizes));
    }

    public function shopView(): array
    {
        return [
            $this->name_en, $this->name_km, (int) $this->price_cents, $this->category,
            $this->temperature, $this->posterUrl(), $this->sizePrices(),
        ];
    }
}
