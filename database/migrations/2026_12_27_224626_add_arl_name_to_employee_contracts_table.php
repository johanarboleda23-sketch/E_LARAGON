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
        if (! Schema::hasColumn('employee_contracts', 'arl_name')) {
            Schema::table('employee_contracts', function (Blueprint $table) {
                $table->string('arl_name')->nullable()->after('arl_risk_class');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('employee_contracts', 'arl_name')) {
            Schema::table('employee_contracts', function (Blueprint $table) {
                $table->dropColumn('arl_name');
            });
        }
    }
};
