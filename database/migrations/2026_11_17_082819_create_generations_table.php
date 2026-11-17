<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('client_request_id')->nullable();
            $table->uuid('idempotency_key')->unique();
            $table->string('provider_id')->nullable()->unique();
            $table->string('status', 32);

            $table->text('prompt');
            $table->string('size', 16);
            $table->string('quality', 16);
            $table->jsonb('reference_images');

            $table->jsonb('rates');
            $table->string('markup', 16);

            $table->bigInteger('estimated_cost_picos');
            $table->bigInteger('estimated_charge_picos');
            $table->bigInteger('max_charge_picos');
            $table->bigInteger('provider_cost_picos')->nullable();
            $table->bigInteger('charge_picos')->nullable();
            $table->jsonb('usage')->nullable();

            $table->text('image_url')->nullable();
            $table->timestamp('image_url_expires_at')->nullable();
            $table->string('error_code', 64)->nullable();
            $table->text('error_message')->nullable();

            $table->unsignedSmallInteger('submit_attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('last_polled_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'client_request_id']);
            $table->index(['user_id', 'created_at']);
            $table->index(['user_id', 'status']);
            $table->index(['status', 'next_attempt_at']);
            $table->index('completed_at');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE generations
                ADD CONSTRAINT generations_status_known CHECK (
                    status IN ('pending_submission', 'queued', 'processing', 'succeeded', 'failed', 'rejected')
                ),
                ADD CONSTRAINT generations_charged_iff_succeeded CHECK (
                    (status = 'succeeded') = (charge_picos IS NOT NULL AND provider_cost_picos IS NOT NULL)
                ),
                ADD CONSTRAINT generations_money_non_negative CHECK (
                    estimated_cost_picos >= 0 AND estimated_charge_picos >= 0 AND max_charge_picos >= 0
                    AND COALESCE(provider_cost_picos, 0) >= 0 AND COALESCE(charge_picos, 0) >= 0
                )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('generations');
    }
};
