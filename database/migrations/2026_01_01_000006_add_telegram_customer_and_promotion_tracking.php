<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('telegram_customers', function (Blueprint $table): void {
            $table->unsignedBigInteger('telegram_user_id')->primary();
            $table->timestamp('joined_at');
        });

        Schema::table('promotions', function (Blueprint $table): void {
            $table->unsignedBigInteger('telegram_update_id')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('promotions', function (Blueprint $table): void {
            $table->dropUnique(['telegram_update_id']);
            $table->dropColumn('telegram_update_id');
        });
        Schema::dropIfExists('telegram_customers');
    }
};
