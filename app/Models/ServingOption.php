<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServingOption extends Model
{
    public $timestamps = false;

    protected $fillable = ['slug', 'name_en', 'name_km'];
}
