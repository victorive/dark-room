<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('generation_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('type', 16);
            $table->bigInteger('amount_picos');
            $table->string('idempotency_key')->nullable()->unique();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['generation_id', 'type']);
            $table->index(['user_id', 'id']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_type_sign CHECK (
                (type = 'top_up' AND amount_picos > 0 AND generation_id IS NULL)
                OR (type = 'hold' AND amount_picos <= 0 AND generation_id IS NOT NULL)
                OR (type = 'hold_release' AND amount_picos >= 0 AND generation_id IS NOT NULL)
                OR (type = 'charge' AND amount_picos <= 0 AND generation_id IS NOT NULL)
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_entries');
    }
};
