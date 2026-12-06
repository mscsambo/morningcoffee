<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('serving_options', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('name_en', 100);
            $table->string('name_km', 100);
        });

        DB::table('serving_options')->insert([
            ['slug' => 'iced', 'name_en' => 'Iced', 'name_km' => 'ត្រជាក់'],
            ['slug' => 'hot', 'name_en' => 'Hot', 'name_km' => 'ក្តៅ'],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('serving_options');
    }
};
