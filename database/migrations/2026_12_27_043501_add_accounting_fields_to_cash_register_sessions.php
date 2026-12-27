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
        if (Schema::hasColumn('cash_register_sessions', 'accounting_voucher_id')) {
            return;
        }

        Schema::table('cash_register_sessions', function (Blueprint $table) {
            $table->foreignId('accounting_voucher_id')->nullable()->after('closed_by')->constrained('accounting_vouchers')->nullOnDelete();
            $table->timestamp('legalized_at')->nullable()->after('accounting_voucher_id');
            $table->foreignId('legalized_by')->nullable()->after('legalized_at')->constrained('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('cash_register_sessions', 'accounting_voucher_id')) {
            return;
        }

        Schema::table('cash_register_sessions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('accounting_voucher_id');
            $table->dropConstrainedForeignId('legalized_by');
            $table->dropColumn('legalized_at');
        });
    }
};
