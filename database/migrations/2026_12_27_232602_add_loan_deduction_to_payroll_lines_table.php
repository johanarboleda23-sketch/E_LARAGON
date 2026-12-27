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
        if (! Schema::hasColumn('payroll_lines', 'loan_deduction')) {
            Schema::table('payroll_lines', function (Blueprint $table) {
                $table->decimal('loan_deduction', 14, 2)->default(0)->after('other_deductions');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('payroll_lines', 'loan_deduction')) {
            Schema::table('payroll_lines', function (Blueprint $table) {
                $table->dropColumn('loan_deduction');
            });
        }
    }
};
