<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('menu_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 150)->unique();
            $table->string('name_en', 100);
            $table->string('name_km', 100);
            $table->boolean('is_drink');
        });

        DB::table('menu_categories')->insert([
            ['slug' => 'coffee', 'name_en' => 'Coffee', 'name_km' => 'កាហ្វេ', 'is_drink' => true],
            ['slug' => 'tea', 'name_en' => 'Tea', 'name_km' => 'តែ', 'is_drink' => true],
            ['slug' => 'bakes', 'name_en' => 'Bakery', 'name_km' => 'នំ', 'is_drink' => false],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_categories');
    }
};
