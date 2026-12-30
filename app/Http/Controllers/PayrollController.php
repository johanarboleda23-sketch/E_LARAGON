<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\EmployeeContract;
use App\Models\EmployeeLoan;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\PayrollSocialSecurityError;
use App\Models\ThirdParty;
use App\Services\AccountingEntryService;
use App\Services\FactusService;
use App\Support\ColombianPayrollRates;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class PayrollController extends Controller
{
    public function __construct(
        private readonly AccountingEntryService $accountingEntryService,
        private readonly FactusService $factusService,
    ) {}

    public function index(Request $request)
    {
        $employees = ThirdParty::where('is_employee', true)
            ->where('active', true)
            ->with(['contracts' => fn ($query) => $query->where('active', true)->latest('start_date')])
            ->whereHas('contracts', fn ($query) => $query->where('active', true)->where(function ($query) {
                $query->whereNull('end_date')->orWhereDate('end_date', '>=', now()->toDateString());
            }))
            ->orderBy('name')
            ->get();
        $runs = PayrollRun::with('lines.employee')
            ->when($request->boolean('archived'), fn ($query) => $query->whereNotNull('archived_at'), fn ($query) => $query->whereNull('archived_at'))
            ->latest()
            ->take(12)
            ->get();
        $showArchived = $request->boolean('archived');
        $selectedRunId = $request->integer('preview') ?: $request->session()->get('preview_payroll_run_id');
        $selectedRun = $selectedRunId
            ? PayrollRun::with(['lines.employee', 'accountingVoucher'])->findOrFail($selectedRunId)
            : null;
        $socialSecurityErrors = PayrollSocialSecurityError::with('employee')
            ->where('resolved', false)
            ->latest()
            ->take(20)
            ->get();
        $socialSecurityOperator = Company::find(session('company_id'));
        $minimumWage = (float) ($socialSecurityOperator?->payroll_minimum_wage ?? 1750905);
        $transportAllowance = (float) ($socialSecurityOperator?->payroll_transport_allowance ?? 249095);

        return view('payroll.index', compact('employees', 'runs', 'socialSecurityErrors', 'socialSecurityOperator', 'selectedRun', 'minimumWage', 'transportAllowance', 'showArchived'));
    }

    public function calculate(Request $request)
    {
        $data = $request->validate([
            'period' => 'required|date_format:Y-m',
            'period_start' => 'nullable|date',
            'period_end' => 'nullable|date|after_or_equal:period_start',
            'payment_date' => 'required|date',
            'employees' => 'required|array|min:1',
            'employees.*.third_party_id' => 'required|exists:third_parties,id',
            'employees.*.salary' => 'required|numeric|min:0',
            'employees.*.worked_days' => 'nullable|numeric|min:0|max:31',
            'employees.*.concepts' => 'nullable|array',
            'employees.*.concepts.*.type' => 'required_with:employees.*.concepts|string',
            'employees.*.concepts.*.hours' => 'nullable|numeric|min:0',
            'employees.*.concepts.*.days' => 'nullable|numeric|min:0',
            'employees.*.concepts.*.amount' => 'nullable|numeric',
            'employees.*.concepts.*.loan_id' => 'nullable|exists:employee_loans,id',
        ]);
        $totals = ['gross' => 0, 'deductions' => 0, 'net' => 0, 'cost' => 0];
        $company = Company::find(session('company_id'));
        $minimumWage = (float) ($company?->payroll_minimum_wage ?? 1750905);
        $transportAllowance = (float) ($company?->payroll_transport_allowance ?? 249095);
        $run = DB::transaction(function () use ($data, &$totals, $minimumWage, $transportAllowance) {
            $periodStart = $data['period_start'] ?? $data['period'].'-01';
            $periodEnd = $data['period_end'] ?? now()->parse($periodStart)->endOfMonth()->toDateString();
            $run = PayrollRun::create([
                'period' => $data['period'],
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'payment_date' => $data['payment_date'],
                'status' => 'calculated',
                'created_by' => auth()->id(),
            ]);
            foreach ($data['employees'] as $employee) {
                $built = $this->buildPayrollLineData($employee, $minimumWage, $transportAllowance);
                PayrollLine::create([
                    'payroll_run_id' => $run->id,
                    'concepts_input' => $employee,
                    ...$built['attributes'],
                ]);
                $totals['gross'] += $built['contribution']['gross'];
                $totals['deductions'] += $built['contribution']['deductions'];
                $totals['net'] += $built['contribution']['net'];
                $totals['cost'] += $built['contribution']['cost'];
            }
            $run->update(['total_gross' => $totals['gross'], 'total_deductions' => $totals['deductions'], 'total_net' => $totals['net'], 'total_employer_cost' => $totals['cost']]);

            return $run;
        });

        $skipReason = null;
        $accountingVoucher = $this->accountingEntryService->postPayroll($run, $skipReason);

        $run->loadMissing('lines.employee');
        $factusSent = 0;
        $factusSkipReason = null;
        foreach ($run->lines as $line) {
            if ($this->factusService->sendPayrollInvoice($line, session('company_id'), $factusSkipReason)) {
                $factusSent++;
            }
        }

        $message = $accountingVoucher
            ? 'Nómina calculada y contabilizada automáticamente.'
            : 'Nómina calculada automáticamente. No se contabilizó automáticamente: '.($skipReason ?? 'configura las cuentas PUC necesarias.');
        $message .= $factusSent === $run->lines->count()
            ? ' Enviada a la DIAN a través de Factus.'
            : " No se envió a la DIAN ({$factusSent}/{$run->lines->count()} empleados enviados): ".($factusSkipReason ?? 'revisa la configuración de Factus.');

        return back()->with('success', $message)->with('preview_payroll_run_id', $run->id);
    }

    public function email(Request $request, PayrollLine $line)
    {
        $line->load(['employee', 'payrollRun']);
        abort_unless($line->employee?->email, 422, 'El empleado no tiene un correo registrado.');

        if (! $this->hasDeliveryMailer()) {
            return back()->with('error', 'El correo no está configurado para realizar envíos reales. Configura el servicio de correo en Laravel Cloud.');
        }

        $run = $line->payrollRun;
        $concepts = $line->liquidation_concepts ?? [];
        $earningsDetail = collect($concepts['earnings'] ?? [])
            ->map(fn ($item) => "  - {$item['concept']}: {$item['amount']}")
            ->implode("\n");
        $deductionsDetail = collect($concepts['deductions'] ?? [])
            ->map(fn ($item) => "  - {$item['concept']}: {$item['amount']}")
            ->implode("\n");

        $body = "Desprendible de nómina\n\n"
            ."Empleado: {$line->employee->name}\n"
            ."Período: {$run->period}\n"
            ."Fecha de pago: {$run->payment_date->format('Y-m-d')}\n\n"
            ."Salario: {$line->salary}\n"
            ."Días trabajados: {$line->worked_days}\n\n"
            ."Devengados\n{$earningsDetail}\n\n"
            ."Deducciones del empleado\n{$deductionsDetail}\n"
            ."Salud empleado: {$line->health_employee}\n"
            ."Pensión empleado: {$line->pension_employee}\n"
            ."Fondo de solidaridad: {$line->solidarity_employee}\n"
            ."Retención: {$line->withholding}\n"
            ."Neto a pagar: {$line->net_pay}\n\n"
            ."Aportes empleador\n"
            ."Salud: {$line->health_employer}\n"
            ."Pensión: {$line->pension_employer}\n"
            ."ARL (clase {$line->arl_risk_class}): {$line->arl_employer}\n"
            ."SENA: {$line->sena}\n"
            ."ICBF: {$line->icbf}\n"
            ."Caja de compensación: {$line->compensation_fund}\n"
            ."Provisión cesantías: {$line->severance_provision}\n"
            ."Provisión prima: {$line->service_bonus_provision}\n"
            ."Provisión vacaciones: {$line->vacation_provision}\n"
            ."Costo total empresa: {$line->employer_cost}";

        try {
            Mail::raw($body, function ($message) use ($line, $run) {
                $message->to($line->employee->email)
                    ->subject('Desprendible de nómina '.$run->period);
            });
        } catch (\Throwable $exception) {
            report($exception);

            return back()->with('error', 'No se pudo enviar el desprendible. El correo sigue pendiente.');
        }

        return back()->with('success', 'Desprendible entregado al servicio de correo para '.$line->employee->email.'.');
    }

    private function hasDeliveryMailer(): bool
    {
        $mailer = config('mail.default');
        $transport = config('mail.mailers.'.$mailer.'.transport');

        if ($transport === 'array') {
            return app()->environment('testing');
        }

        return ! in_array($transport, ['log', null], true);
    }

    public function show(PayrollRun $run)
    {
        $run->load('lines.employee', 'accountingVoucher');

        return view('payroll.show', compact('run'));
    }

    public function archive(PayrollRun $run)
    {
        $run->update(['archived_at' => now()]);

        return back()->with('success', 'Nómina archivada. Puedes consultarla en la pestaña "Archivadas".');
    }

    public function unarchive(PayrollRun $run)
    {
        $run->update(['archived_at' => null]);

        return back()->with('success', 'Nómina restaurada.');
    }

    public function editLine(PayrollLine $line)
    {
        $line->load('employee', 'payrollRun');
        $input = $line->concepts_input ?? ['salary' => $line->salary, 'worked_days' => $line->worked_days, 'concepts' => []];
        $loans = EmployeeLoan::where('third_party_id', $line->third_party_id)->where('balance', '>', 0)->get();

        return view('payroll.edit-line', compact('line', 'input', 'loans'));
    }

    public function updateLine(Request $request, PayrollLine $line)
    {
        $data = $request->validate([
            'salary' => 'required|numeric|min:0',
            'worked_days' => 'nullable|numeric|min:0|max:31',
            'concepts' => 'nullable|array',
            'concepts.*.type' => 'required_with:concepts|string',
            'concepts.*.hours' => 'nullable|numeric|min:0',
            'concepts.*.days' => 'nullable|numeric|min:0',
            'concepts.*.amount' => 'nullable|numeric',
            'concepts.*.loan_id' => 'nullable|exists:employee_loans,id',
        ]);
        $line->load('payrollRun');
        $run = $line->payrollRun;
        $company = Company::find(session('company_id'));
        $minimumWage = (float) ($company?->payroll_minimum_wage ?? 1750905);
        $transportAllowance = (float) ($company?->payroll_transport_allowance ?? 249000);
        $employeeInput = [...$data, 'third_party_id' => $line->third_party_id];

        DB::transaction(function () use ($line, $run, $employeeInput, $minimumWage, $transportAllowance): void {
            // Si la liquidación anterior ya había descontado un préstamo, se restituye el saldo
            // antes de recalcular para no descontarlo dos veces.
            foreach (($line->concepts_input['concepts'] ?? []) as $previousConcept) {
                if (($previousConcept['type'] ?? null) === 'loan_deduction' && ! empty($previousConcept['loan_id']) && (float) $line->loan_deduction > 0) {
                    EmployeeLoan::where('id', $previousConcept['loan_id'])->increment('balance', $line->loan_deduction);
                }
            }

            $oldContribution = $this->lineContribution($line);
            $built = $this->buildPayrollLineData($employeeInput, $minimumWage, $transportAllowance);
            $line->update(['concepts_input' => $employeeInput, ...$built['attributes']]);

            $run->update([
                'total_gross' => $run->total_gross - $oldContribution['gross'] + $built['contribution']['gross'],
                'total_deductions' => $run->total_deductions - $oldContribution['deductions'] + $built['contribution']['deductions'],
                'total_net' => $run->total_net - $oldContribution['net'] + $built['contribution']['net'],
                'total_employer_cost' => $run->total_employer_cost - $oldContribution['cost'] + $built['contribution']['cost'],
            ]);
        });

        $warning = $run->accounting_voucher_id ? ' Esta nómina ya estaba contabilizada; revisa y ajusta el comprobante contable si es necesario.' : '';

        return redirect()->route('payroll.show', $run)->with('success', 'Línea de nómina actualizada.'.$warning);
    }

    /**
     * @return array<string, float>
     */
    private function lineContribution(PayrollLine $line): array
    {
        return [
            'gross' => (float) $line->ordinary_salary + (float) $line->overtime_total + (float) $line->prima_provision + (float) $line->vacation_paid + (float) $line->other_earnings + (float) $line->allowances_total,
            'deductions' => (float) $line->health_employee + (float) $line->pension_employee + (float) $line->solidarity_employee + (float) $line->withholding + (float) $line->other_deductions,
            'net' => (float) $line->net_pay,
            'cost' => (float) $line->employer_cost,
        ];
    }

    /**
     * @param  array<string, mixed>  $employee
     * @return array{attributes: array<string, mixed>, contribution: array<string, float>}
     */
    private function buildPayrollLineData(array $employee, float $minimumWage, float $transportAllowance): array
    {
        $salary = (float) $employee['salary'];
        $workedDays = (float) ($employee['worked_days'] ?? 30);
        // Los días de vacaciones disfrutadas ya se pagan como tal; se restan de los días
        // ordinarios para no duplicar el pago (el total sigue siendo salario/30 × workedDays).
        $vacationEnjoyedDays = collect($employee['concepts'] ?? [])
            ->where('type', 'vacation_enjoyed')
            ->sum(fn ($concept) => (float) ($concept['days'] ?? 0));
        $ordinaryWorkedDays = max($workedDays - $vacationEnjoyedDays, 0);
        $basicSalary = ColombianPayrollRates::partialSalary($salary, $ordinaryWorkedDays);
        $earningsBreakdown = [['concept' => 'Salario devengado (días trabajados)', 'amount' => $basicSalary]];
        $deductionsBreakdown = [];
        $overtimeEarnings = 0.0;
        $bonusEarnings = 0.0;
        $vacationEarnings = 0.0;
        $transportEarnings = 0.0;
        $otherEarnings = 0.0;
        $otherDeductions = 0.0;
        $loanDeduction = 0.0;
        $hourValue = ColombianPayrollRates::hourValue($salary, $workedDays);

        foreach ($employee['concepts'] ?? [] as $concept) {
            $type = $concept['type'];
            $amount = 0.0;
            $label = $type;
            if (in_array($type, ['hed', 'hen', 'hedf', 'henf', 'rn', 'rd', 'rnfd'], true)) {
                $factor = ColombianPayrollRates::overtimeFactor($type);
                $amount = round($hourValue * $factor * (float) ($concept['hours'] ?? 0), 2);
                $label = match ($type) {
                    'hed' => 'Hora extra diurna', 'hen' => 'Hora extra nocturna',
                    'hedf' => 'Hora extra dominical/festiva diurna', 'henf' => 'Hora extra dominical/festiva nocturna',
                    'rn' => 'Recargo nocturno', 'rd' => 'Recargo dominical/festivo diurno',
                    'rnfd' => 'Recargo nocturno dominical/festivo', default => $type,
                };
                $label .= ' ('.number_format($factor * 100, 0).'% del valor hora)';
                $overtimeEarnings += $amount;
            } elseif ($type === 'service_bonus') {
                $amount = ColombianPayrollRates::serviceBonus($salary, (float) ($concept['days'] ?? 0));
                $label = 'Prima de servicios (salario × días ÷ 360)';
                $bonusEarnings += $amount;
            } elseif (in_array($type, ['vacation_enjoyed', 'vacation_compensated'], true)) {
                $days = (float) ($concept['days'] ?? 0);
                if ($type === 'vacation_enjoyed') {
                    $amount = ColombianPayrollRates::vacationEnjoyedValue($salary, $days);
                    $label = 'Vacaciones disfrutadas (salario ÷ 30 × días, Art. 192 CST)';
                } else {
                    $amount = ColombianPayrollRates::vacationValue($salary, $days);
                    $label = 'Vacaciones compensadas (salario × días ÷ 720)';
                }
                $vacationEarnings += $amount;
            } elseif ($type === 'transport') {
                // Auxilio de transporte se prorratea solo por días ordinarios trabajados (no se paga
                // durante las vacaciones disfrutadas) y no hace parte del IBC.
                $amount = $salary <= 2 * $minimumWage ? round($transportAllowance / 30 * $ordinaryWorkedDays, 2) : 0;
                $label = 'Auxilio de transporte (no constitutivo de salario)';
                $transportEarnings += $amount;
            } elseif ($type === 'other_earning') {
                $amount = (float) ($concept['amount'] ?? 0);
                $label = 'Otro devengo';
                $otherEarnings += $amount;
            } elseif ($type === 'other_deduction') {
                $amount = (float) ($concept['amount'] ?? 0);
                $label = 'Otra deducción';
                $otherDeductions += $amount;
                $deductionsBreakdown[] = ['concept' => $label, 'amount' => $amount];
            } elseif ($type === 'loan_deduction') {
                $loan = EmployeeLoan::where('third_party_id', $employee['third_party_id'])->find($concept['loan_id'] ?? null);
                $amount = min((float) ($concept['amount'] ?? 0), (float) ($loan?->balance ?? 0));
                if ($loan && $amount > 0) {
                    $loan->decrement('balance', $amount);
                    $loanDeduction += $amount;
                    $label = 'Abono a préstamo'.($loan->description ? ' ('.$loan->description.')' : '');
                    $otherDeductions += $amount;
                    $deductionsBreakdown[] = ['concept' => $label, 'amount' => $amount];
                }
            }
            if ($amount != 0 && ! in_array($type, ['other_deduction', 'loan_deduction'], true)) {
                $earningsBreakdown[] = ['concept' => $label, 'amount' => $amount];
            }
        }

        // Base de cotización (IBC): excluye el auxilio de transporte, que no es constitutivo de salario.
        $contributionBase = $basicSalary + $overtimeEarnings + $bonusEarnings + $vacationEarnings + $otherEarnings;
        $grossSalary = $contributionBase + $transportEarnings;
        $contract = EmployeeContract::where('third_party_id', $employee['third_party_id'])->where('active', true)->latest('start_date')->first();
        $riskClass = $contract?->arl_risk_class ?? 1;
        $healthEmployee = round($contributionBase * 0.04, 2);
        $pensionEmployee = round($contributionBase * 0.04, 2);
        $solidarity = $contributionBase >= 4 * $minimumWage ? round($contributionBase * 0.01, 2) : 0;
        $withholding = 0;
        $healthEmployer = round($contributionBase * 0.085, 2);
        $pensionEmployer = round($contributionBase * 0.12, 2);
        $arlEmployer = round($contributionBase * ColombianPayrollRates::arlRate($riskClass), 2);
        $sena = round($contributionBase * ColombianPayrollRates::SENA_RATE, 2);
        $icbf = round($contributionBase * ColombianPayrollRates::ICBF_RATE, 2);
        $compensationFund = round($contributionBase * ColombianPayrollRates::COMPENSATION_FUND_RATE, 2);
        $parafiscals = $sena + $icbf + $compensationFund;
        $severance = round($contributionBase / 12, 2);
        $bonusProvision = round($contributionBase / 12, 2);
        $vacationProvision = round($basicSalary * 0.0417, 2);
        $deductions = $healthEmployee + $pensionEmployee + $solidarity + $withholding + $otherDeductions;
        $net = $grossSalary - $deductions;
        $employerCost = $grossSalary + $healthEmployer + $pensionEmployer + $arlEmployer + $parafiscals + $severance + $bonusProvision + $vacationProvision;

        $deductionsBreakdown = array_merge([
            ['concept' => 'Salud empleado (4%)', 'amount' => $healthEmployee],
            ['concept' => 'Pensión empleado (4%)', 'amount' => $pensionEmployee],
            ['concept' => 'Fondo de solidaridad pensional (1%, aplica desde 4 SMLV)', 'amount' => $solidarity],
        ], $deductionsBreakdown);

        $employerContributionsBreakdown = [
            ['concept' => 'Salud empleador (8.5%)', 'amount' => $healthEmployer],
            ['concept' => 'Pensión empleador (12%)', 'amount' => $pensionEmployer],
            ['concept' => 'ARL clase '.$riskClass.' ('.number_format(ColombianPayrollRates::arlRate($riskClass) * 100, 3).'%)', 'amount' => $arlEmployer],
            ['concept' => 'SENA (2%)', 'amount' => $sena],
            ['concept' => 'ICBF (3%)', 'amount' => $icbf],
            ['concept' => 'Caja de compensación (4%)', 'amount' => $compensationFund],
        ];

        $provisionsBreakdown = [
            ['concept' => 'Provisión cesantías (8.33%, 1/12 del salario)', 'amount' => $severance],
            ['concept' => 'Provisión prima de servicios (8.33%, 1/12 del salario)', 'amount' => $bonusProvision],
            ['concept' => 'Provisión vacaciones (4.17%)', 'amount' => $vacationProvision],
        ];

        return [
            'attributes' => [
                'third_party_id' => $employee['third_party_id'],
                'salary' => $salary,
                'worked_days' => $workedDays,
                'ordinary_salary' => $basicSalary,
                'overtime_total' => $overtimeEarnings,
                'allowances_total' => $transportEarnings,
                'prima_provision' => $bonusEarnings,
                'vacation_paid' => $vacationEarnings,
                'other_earnings' => $otherEarnings,
                'other_deductions' => $otherDeductions,
                'loan_deduction' => $loanDeduction,
                'liquidation_concepts' => [
                    'earnings' => $earningsBreakdown,
                    'deductions' => $deductionsBreakdown,
                    'employer_contributions' => $employerContributionsBreakdown,
                    'provisions' => $provisionsBreakdown,
                ],
                'health_employee' => $healthEmployee,
                'pension_employee' => $pensionEmployee,
                'solidarity_employee' => $solidarity,
                'withholding' => $withholding,
                'net_pay' => $net,
                'health_employer' => $healthEmployer,
                'pension_employer' => $pensionEmployer,
                'arl_employer' => $arlEmployer,
                'arl_risk_class' => $riskClass,
                'sena' => $sena,
                'icbf' => $icbf,
                'compensation_fund' => $compensationFund,
                'eps_name' => $contract?->eps_name,
                'afp_name' => $contract?->afp_name,
                'compensation_fund_name' => $contract?->compensation_fund_name,
                'parafiscals' => $parafiscals,
                'severance_provision' => $severance,
                'service_bonus_provision' => $bonusProvision,
                'vacation_provision' => $vacationProvision,
                'employer_cost' => $employerCost,
            ],
            'contribution' => [
                'gross' => $grossSalary,
                'deductions' => $deductions,
                'net' => $net,
                'cost' => $employerCost,
            ],
        ];
    }

    public function account(PayrollRun $run)
    {
        if ($run->accounting_voucher_id) {
            return back()->with('success', 'Esta nómina ya estaba contabilizada.');
        }

        $skipReason = null;
        $voucher = $this->accountingEntryService->postPayroll($run, $skipReason);

        return redirect()->route('payroll.index', ['preview' => $run->id])->with('success', $voucher
            ? '¡Nómina contabilizada correctamente!'
            : 'No se pudo contabilizar: '.($skipReason ?? 'configura las cuentas PUC necesarias.'));
    }

    public function socialSecurityFile(PayrollRun $run): Response
    {
        $run->load('lines.employee');
        $rows = [[
            'Tipo documento', 'Documento', 'Empleado', 'Periodo', 'Tipo cotizante',
            'EPS', 'AFP', 'Caja de compensación', 'Clase de riesgo ARL',
            'Salario básico', 'IBC salud', 'IBC pensión', 'IBC ARL', 'Salud empleado',
            'Pensión empleado', 'Salud empleador', 'Pensión empleador', 'ARL',
            'SENA', 'ICBF', 'Caja de compensación (aporte)', 'Observación',
        ]];

        foreach ($run->lines as $line) {
            $missing = array_keys(array_filter([
                'EPS' => ! $line->eps_name,
                'AFP' => ! $line->afp_name,
                'caja de compensación' => ! $line->compensation_fund_name,
            ]));

            $rows[] = [
                $line->employee?->type === 'juridica' ? 'NI' : 'CC',
                $line->employee?->document,
                $line->employee?->name,
                $run->period,
                'Dependiente',
                $line->eps_name,
                $line->afp_name,
                $line->compensation_fund_name,
                $line->arl_risk_class,
                $line->salary,
                $line->salary,
                $line->salary,
                $line->salary,
                $line->health_employee,
                $line->pension_employee,
                $line->health_employer,
                $line->pension_employer,
                $line->arl_employer,
                $line->sena,
                $line->icbf,
                $line->compensation_fund,
                $missing === [] ? 'Completa' : 'Falta registrar: '.implode(', ', $missing).' en el contrato del empleado.',
            ];
        }

        $content = collect($rows)
            ->map(fn (array $row): string => collect($row)->map(fn (mixed $value): string => $this->csvCell($value))->implode(';'))
            ->implode("\r\n");

        return response("\xEF\xBB\xBF".$content, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"preparacion-ss-{$run->period}.csv\"",
        ]);
    }

    public function importSocialSecurityErrors(Request $request, PayrollRun $run)
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ]);

        $handle = fopen($data['file']->getRealPath(), 'r');
        $delimiter = str_contains((string) fgets($handle), ';') ? ';' : ',';
        rewind($handle);
        $created = 0;
        fgetcsv($handle, escape: '\\');

        while (($row = fgetcsv($handle, escape: '\\')) !== false) {
            if (count(array_filter($row)) < 2) {
                continue;
            }
            if (count($row) === 1) {
                $row = str_getcsv($row[0], $delimiter);
            }

            PayrollSocialSecurityError::create([
                'company_id' => (int) session('company_id'),
                'payroll_run_id' => $run->id,
                'line_number' => is_numeric($row[0] ?? null) ? (int) $row[0] : null,
                'field' => trim($row[1] ?? '') ?: null,
                'message' => trim($row[2] ?? $row[1] ?? 'Inconsistencia importada'),
            ]);
            $created++;
        }

        fclose($handle);

        return back()->with('success', "Se importaron {$created} inconsistencias de seguridad social.");
    }

    private function csvCell(mixed $value): string
    {
        $value = (string) $value;

        return str_contains($value, ';') || str_contains($value, '"') || str_contains($value, "\n")
            ? '"'.str_replace('"', '""', $value).'"'
            : $value;
    }
}
