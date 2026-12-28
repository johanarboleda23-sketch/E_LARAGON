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
        if (! Schema::hasColumn('payroll_runs', 'period_start')) {
            Schema::table('payroll_runs', fn (Blueprint $table) => $table->date('period_start')->nullable()->after('payment_date'));
        }
        if (! Schema::hasColumn('payroll_runs', 'period_end')) {
            Schema::table('payroll_runs', fn (Blueprint $table) => $table->date('period_end')->nullable()->after('period_start'));
        }
        if (! Schema::hasColumn('payroll_runs', 'worked_days')) {
            Schema::table('payroll_runs', fn (Blueprint $table) => $table->decimal('worked_days', 5, 2)->default(30));
        }
        if (! Schema::hasColumn('payroll_runs', 'liquidation_settings')) {
            Schema::table('payroll_runs', fn (Blueprint $table) => $table->json('liquidation_settings')->nullable());
        }

        if (! Schema::hasColumn('payroll_lines', 'worked_days')) {
            Schema::table('payroll_lines', fn (Blueprint $table) => $table->decimal('worked_days', 5, 2)->default(30)->after('salary'));
        }
        foreach ([
            'ordinary_salary' => 'decimal(15,2)',
            'overtime_total' => 'decimal(15,2)',
            'allowances_total' => 'decimal(15,2)',
            'prima_provision' => 'decimal(15,2)',
            'vacation_paid' => 'decimal(15,2)',
            'other_earnings' => 'decimal(15,2)',
            'other_deductions' => 'decimal(15,2)',
        ] as $column => $type) {
            if (! Schema::hasColumn('payroll_lines', $column)) {
                Schema::table('payroll_lines', function (Blueprint $table) use ($column) {
                    $table->decimal($column, 15, 2)->default(0);
                });
            }
        }
        if (! Schema::hasColumn('payroll_lines', 'liquidation_concepts')) {
            Schema::table('payroll_lines', fn (Blueprint $table) => $table->json('liquidation_concepts')->nullable());
        }

        if (! Schema::hasColumn('companies', 'payroll_minimum_wage')) {
            Schema::table('companies', fn (Blueprint $table) => $table->decimal('payroll_minimum_wage', 15, 2)->default(1750905)->after('name'));
        }
        if (! Schema::hasColumn('companies', 'payroll_transport_allowance')) {
            Schema::table('companies', fn (Blueprint $table) => $table->decimal('payroll_transport_allowance', 15, 2)->default(249000)->after('payroll_minimum_wage'));
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Intentionally non-destructive. These columns may have been created by
        // a previous payroll version and are shared by existing liquidations.
    }
};
