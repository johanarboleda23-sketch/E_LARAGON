<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('cash_register_movements', 'is_included')) {
            Schema::table('cash_register_movements', function (Blueprint $table): void {
                $table->boolean('is_included')->default(true)->after('movement_type');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('cash_register_movements', 'is_included')) {
            Schema::table('cash_register_movements', function (Blueprint $table): void {
                $table->dropColumn('is_included');
            });
        }
    }
};
