<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_events', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('type', 64);
            $table->string('provider_generation_id')->nullable()->index();
            $table->jsonb('payload');
            $table->timestamp('received_at')->useCurrent();
            $table->unsignedInteger('delivery_count')->default(1);
            $table->timestamp('last_delivered_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
    }
};
