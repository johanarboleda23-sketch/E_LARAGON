<?php

namespace Tests\Feature;

use App\Support\ColombianPayrollRates;
use Tests\TestCase;

class PayrollLiquidationTest extends TestCase
{
    public function test_calculates_colombian_overtime_recharges(): void
    {
        $hourValue = ColombianPayrollRates::hourValue(1500000, 30);

        $this->assertEqualsWithDelta($hourValue * 1.25, ColombianPayrollRates::overtimeValue('hed', $hourValue), 0.01);
        $this->assertEqualsWithDelta($hourValue * 1.75, ColombianPayrollRates::overtimeValue('hen', $hourValue), 0.01);
        $this->assertEqualsWithDelta($hourValue * 2.00, ColombianPayrollRates::overtimeValue('hedf', $hourValue), 0.01);
        $this->assertEqualsWithDelta($hourValue * 2.50, ColombianPayrollRates::overtimeValue('henf', $hourValue), 0.01);
    }

    public function test_calculates_service_bonus_and_vacation_from_salary_and_days(): void
    {
        $this->assertEqualsWithDelta(416666.67, ColombianPayrollRates::serviceBonus(1500000, 100), 0.01);
        $this->assertEqualsWithDelta(208333.33, ColombianPayrollRates::vacationValue(1500000, 100), 0.01);
    }

    public function test_calculates_enjoyed_vacation_at_the_ordinary_daily_rate(): void
    {
        // Vacaciones disfrutadas se pagan al salario diario ordinario (Art. 192 CST), no al divisor 720.
        $this->assertEqualsWithDelta(750000.00, ColombianPayrollRates::vacationEnjoyedValue(1500000, 15), 0.01);
    }
}
