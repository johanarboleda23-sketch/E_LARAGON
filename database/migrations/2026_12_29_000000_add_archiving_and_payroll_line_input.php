<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('third_parties', function (Blueprint $table): void {
            $table->timestamp('archived_at')->nullable()->after('active');
        });

        Schema::table('items', function (Blueprint $table): void {
            $table->timestamp('archived_at')->nullable()->after('min_stock');
        });

        Schema::table('payroll_runs', function (Blueprint $table): void {
            $table->timestamp('archived_at')->nullable()->after('status');
        });

        Schema::table('payroll_lines', function (Blueprint $table): void {
            // Guarda el input bruto (salario, días, conceptos) usado para liquidar esta línea,
            // de modo que pueda recargarse y recalcularse al editarla.
            $table->json('concepts_input')->nullable()->after('liquidation_concepts');
        });
    }

    public function down(): void
    {
        Schema::table('third_parties', function (Blueprint $table): void {
            $table->dropColumn('archived_at');
        });

        Schema::table('items', function (Blueprint $table): void {
            $table->dropColumn('archived_at');
        });

        Schema::table('payroll_runs', function (Blueprint $table): void {
            $table->dropColumn('archived_at');
        });

        Schema::table('payroll_lines', function (Blueprint $table): void {
            $table->dropColumn('concepts_input');
        });
    }
};
