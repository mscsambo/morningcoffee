<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('telegram_customers', function (Blueprint $table): void {
            $table->string('language', 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('telegram_customers', function (Blueprint $table): void {
            $table->dropColumn('language');
        });
    }
};
