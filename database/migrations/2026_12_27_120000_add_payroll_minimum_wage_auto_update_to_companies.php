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
        if (! Schema::hasColumn('companies', 'payroll_minimum_wage_increase_percent')) {
            Schema::table('companies', function (Blueprint $table) {
                $table->decimal('payroll_minimum_wage_increase_percent', 5, 2)->nullable()->after('payroll_transport_allowance');
                $table->unsignedSmallInteger('payroll_minimum_wage_updated_year')->nullable()->after('payroll_minimum_wage_increase_percent');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('companies', 'payroll_minimum_wage_increase_percent')) {
            Schema::table('companies', function (Blueprint $table) {
                $table->dropColumn(['payroll_minimum_wage_increase_percent', 'payroll_minimum_wage_updated_year']);
            });
        }
    }
};
