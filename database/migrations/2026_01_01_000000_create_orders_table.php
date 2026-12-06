<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->string('customer_key', 100);
            $table->uuid('request_key');
            $table->json('items');
            $table->unsignedInteger('total_cents');
            $table->unsignedSmallInteger('pickup_minutes');
            $table->dateTime('pickup_at');
            $table->string('status')->default('placed');
            $table->timestamps();
            $table->unique(['customer_key', 'request_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
