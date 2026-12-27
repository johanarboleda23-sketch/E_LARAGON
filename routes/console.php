<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Actualiza el salario mínimo y el auxilio de transporte de cada empresa al iniciar el año.
Schedule::command('payroll:update-minimum-wage')->yearlyOn(1, 1, '00:30');
