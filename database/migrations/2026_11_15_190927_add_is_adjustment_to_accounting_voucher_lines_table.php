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
        Schema::table('accounting_voucher_lines', function (Blueprint $table) {
            $table->boolean('is_adjustment')->default(false);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('accounting_voucher_lines', function (Blueprint $table) {
            $table->dropColumn('is_adjustment');
        });
    }
};
