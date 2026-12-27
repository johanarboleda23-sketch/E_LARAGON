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
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->date('period_start')->nullable()->after('payment_date');
            $table->date('period_end')->nullable()->after('period_start');
        });

        Schema::table('payroll_lines', function (Blueprint $table) {
            $table->decimal('worked_days', 5, 2)->default(30)->after('salary');
            $table->decimal('basic_salary', 15, 2)->default(0)->after('worked_days');
            $table->decimal('overtime_earnings', 15, 2)->default(0)->after('basic_salary');
            $table->decimal('bonus_earnings', 15, 2)->default(0)->after('overtime_earnings');
            $table->decimal('vacation_earnings', 15, 2)->default(0)->after('bonus_earnings');
            $table->decimal('other_earnings', 15, 2)->default(0)->after('vacation_earnings');
            $table->decimal('other_deductions', 15, 2)->default(0)->after('other_earnings');
            $table->json('earnings_breakdown')->nullable()->after('other_deductions');
            $table->json('deductions_breakdown')->nullable()->after('earnings_breakdown');
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->decimal('payroll_minimum_wage', 15, 2)->default(1750905)->after('name');
            $table->decimal('payroll_transport_allowance', 15, 2)->default(200000)->after('payroll_minimum_wage');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->dropColumn(['period_start', 'period_end']);
        });

        Schema::table('payroll_lines', function (Blueprint $table) {
            $table->dropColumn([
                'worked_days', 'basic_salary', 'overtime_earnings', 'bonus_earnings',
                'vacation_earnings', 'other_earnings', 'other_deductions',
                'earnings_breakdown', 'deductions_breakdown',
            ]);
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['payroll_minimum_wage', 'payroll_transport_allowance']);
        });
    }
};
