<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MenuCategory extends Model
{
    public $timestamps = false;

    protected $fillable = ['slug', 'name_en', 'name_km', 'is_drink'];
    protected $casts = ['is_drink' => 'boolean'];
}
