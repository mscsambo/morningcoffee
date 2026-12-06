<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('menu_items', function (Blueprint $table): void {
            $table->id();
            $table->string('name_en', 100);
            $table->string('name_km', 100);
            $table->unsignedInteger('price_cents');
            $table->string('category');
            $table->string('temperature')->nullable();
            $table->string('poster')->nullable();
            $table->string('sample_image')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        foreach (config('shop.menu') as $index => $item) {
            DB::table('menu_items')->insert([
                'name_en' => $item[0], 'name_km' => $item[1], 'price_cents' => $item[2],
                'category' => $item[3], 'temperature' => $item[4] ?? null,
                'sample_image' => 'coffee-'.$index.'.webp', 'active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        Schema::create('shop_admins', function (Blueprint $table): void {
            $table->id();
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_admins');
        Schema::dropIfExists('menu_items');
    }
};
