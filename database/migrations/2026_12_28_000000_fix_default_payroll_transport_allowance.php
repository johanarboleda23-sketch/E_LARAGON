<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Corrige el auxilio de transporte: el valor por defecto usado (200.000) estaba
     * desactualizado, el vigente es 249.000 (quincenal $124.500).
     */
    public function up(): void
    {
        DB::table('companies')
            ->where('payroll_transport_allowance', 200000)
            ->update(['payroll_transport_allowance' => 249000]);
    }

    public function down(): void
    {
        DB::table('companies')
            ->where('payroll_transport_allowance', 249000)
            ->update(['payroll_transport_allowance' => 200000]);
    }
};
