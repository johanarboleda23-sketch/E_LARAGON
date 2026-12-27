<?php

namespace App\Console\Commands;

use App\Models\Company;
use Illuminate\Console\Command;

class UpdatePayrollMinimumWage extends Command
{
    protected $signature = 'payroll:update-minimum-wage';

    protected $description = 'Incrementa el salario mínimo y el auxilio de transporte de cada empresa según el porcentaje configurado, una vez por año.';

    public function handle(): int
    {
        $currentYear = (int) now()->year;

        $companies = Company::query()
            ->whereNotNull('payroll_minimum_wage_increase_percent')
            ->where(function ($query) use ($currentYear) {
                $query->whereNull('payroll_minimum_wage_updated_year')
                    ->orWhere('payroll_minimum_wage_updated_year', '<', $currentYear);
            })
            ->get();

        foreach ($companies as $company) {
            $factor = 1 + ((float) $company->payroll_minimum_wage_increase_percent / 100);

            $company->update([
                'payroll_minimum_wage' => round((float) $company->payroll_minimum_wage * $factor, 2),
                'payroll_transport_allowance' => round((float) $company->payroll_transport_allowance * $factor, 2),
                'payroll_minimum_wage_updated_year' => $currentYear,
            ]);

            $this->info("Empresa #{$company->id} ({$company->name}): salario mínimo y auxilio de transporte actualizados para {$currentYear}.");
        }

        if ($companies->isEmpty()) {
            $this->info('No hay empresas pendientes de actualización de salario mínimo para '.$currentYear.'.');
        }

        return self::SUCCESS;
    }
}
