<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->bigInteger('balance_picos')->default(0);
            $table->string('role', 16)->default('member');
        });

        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_known CHECK (role IN ('member', 'admin'))");
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['balance_picos', 'role']);
        });
    }
};
