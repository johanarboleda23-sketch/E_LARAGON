<?php

namespace App\Support;

class ColombianPayrollRates
{
    /**
     * Tarifas de ARL por clase de riesgo (Decreto 1772 de 1994), a cargo del empleador.
     *
     * @var array<int, float>
     */
    public const ARL_RATES = [
        1 => 0.00522,
        2 => 0.01044,
        3 => 0.02436,
        4 => 0.0435,
        5 => 0.0696,
    ];

    public const SENA_RATE = 0.02;

    public const ICBF_RATE = 0.03;

    public const COMPENSATION_FUND_RATE = 0.04;

    public static function arlRate(int $riskClass): float
    {
        return self::ARL_RATES[$riskClass] ?? self::ARL_RATES[1];
    }

    public static function hourValue(float $monthlySalary, float $workedDays = 30): float
    {
        $effectiveWorkedDays = max($workedDays, 1);

        return round(($monthlySalary / 30 * ($effectiveWorkedDays / 30)) / 8, 2);
    }

    public static function overtimeValue(string $kind, float $hourValue): float
    {
        return round($hourValue * self::overtimeFactor($kind), 2);
    }

    public static function overtimeFactor(string $kind): float
    {
        return match ($kind) {
            'hed' => 1.25,
            'hen' => 1.75,
            'hedf' => 2.00,
            'henf' => 2.50,
            'rn' => 1.35,
            'rd' => 1.75,
            'rnfd' => 2.50,
            default => 1.25,
        };
    }

    public static function serviceBonus(float $monthlySalary, float $days): float
    {
        return round($monthlySalary * max($days, 0) / 360, 2);
    }

    public static function vacationValue(float $monthlySalary, float $days): float
    {
        return round($monthlySalary * max($days, 0) / 720, 2);
    }

    /**
     * Vacaciones disfrutadas: se pagan al salario diario ordinario (Art. 192 CST),
     * a diferencia de las compensadas en dinero que usan el divisor 720.
     */
    public static function vacationEnjoyedValue(float $monthlySalary, float $days): float
    {
        return round($monthlySalary / 30 * max($days, 0), 2);
    }

    public static function partialSalary(float $monthlySalary, float $workedDays): float
    {
        return round($monthlySalary / 30 * max($workedDays, 0), 2);
    }
}
