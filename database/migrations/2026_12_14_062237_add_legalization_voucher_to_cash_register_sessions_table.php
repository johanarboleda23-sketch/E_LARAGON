<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('cash_register_sessions', function (Blueprint $table) {
            $table->foreignId('accounting_voucher_id')->nullable()->after('closed_by')
                ->constrained()->nullOnDelete();
        });

        Schema::table('delivery_stops', function (Blueprint $table) {
            $table->foreignId('payment_method_id')->nullable()->after('payment_method')
                ->constrained()->nullOnDelete();
        });

        Schema::table('cash_register_movements', function (Blueprint $table) {
            $table->foreignId('payment_method_id')->nullable()->after('payment_id')
                ->constrained()->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cash_register_sessions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('accounting_voucher_id');
        });

        Schema::table('delivery_stops', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payment_method_id');
        });

        Schema::table('cash_register_movements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payment_method_id');
        });
    }
};
