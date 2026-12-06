<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('offer_subscribers', function (Blueprint $table): void {
            $table->unsignedBigInteger('chat_id')->primary();
            $table->boolean('subscribed')->index();
            $table->timestamps();
        });
        Schema::create('promotions', function (Blueprint $table): void {
            $table->id();
            $table->text('message_en');
            $table->text('message_km')->nullable();
            $table->timestamp('queued_at')->nullable();
            $table->timestamps();
        });
        Schema::create('promotion_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('promotion_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('chat_id');
            $table->string('state')->default('pending');
            $table->timestamp('updated_at');
            $table->unique(['promotion_id', 'chat_id']);
            $table->index(['state', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promotion_deliveries');
        Schema::dropIfExists('promotions');
        Schema::dropIfExists('offer_subscribers');
    }
};
