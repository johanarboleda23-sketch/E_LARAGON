<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * El auxilio de transporte vigente es $249.095, no $249.000. Corrige los datos
     * ya existentes que quedaron con el valor anterior (el nuevo valor por defecto
     * para empresas nuevas se corrigió directamente en el código de la aplicación).
     */
    public function up(): void
    {
        DB::table('companies')
            ->where('payroll_transport_allowance', 249000)
            ->update(['payroll_transport_allowance' => 249095]);
    }

    public function down(): void
    {
        DB::table('companies')
            ->where('payroll_transport_allowance', 249095)
            ->update(['payroll_transport_allowance' => 249000]);
    }
};
