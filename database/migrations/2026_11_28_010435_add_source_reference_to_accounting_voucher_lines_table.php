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
        Schema::table('accounting_voucher_lines', function (Blueprint $table): void {
            if (! Schema::hasColumn('accounting_voucher_lines', 'source_type')) {
                $table->string('source_type', 40)->nullable();
            }
            if (! Schema::hasColumn('accounting_voucher_lines', 'source_id')) {
                $table->unsignedBigInteger('source_id')->nullable();
            }
            $table->index(['source_type', 'source_id'], 'voucher_lines_source_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('accounting_voucher_lines', function (Blueprint $table): void {
            $table->dropIndex('voucher_lines_source_index');
            $table->dropColumn(['source_type', 'source_id']);
        });
    }
};
