<?php

namespace App\Services;

use App\Http\Controllers\AccountingVoucherController;
use App\Models\AccountingVoucher;
use App\Models\AccountingVoucherLine;
use App\Models\ChartOfAccount;
use App\Models\CommercialDocument;
use App\Models\OpeningBalanceInvoice;
use App\Models\PaymentMethod;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SupportDocument;
use App\Models\ThirdParty;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class FinancialReportService
{
    /**
     * Filtros posibles: dates (desde/hasta), as_of (fecha de corte), accounts, third_party, credit_days.
     *
     * @var array<string, array{label: string, group: string, description: string, filters: list<string>}>
     */
    public const REPORTS = [
        'auxiliary_account' => ['label' => 'Movimiento auxiliar por cuenta contable', 'group' => 'Contabilidad', 'description' => 'Movimientos con saldo anterior y saldo acumulado por cuenta.', 'filters' => ['dates', 'accounts']],
        'auxiliary_third_party' => ['label' => 'Movimiento auxiliar por tercero por cuenta contable', 'group' => 'Contabilidad', 'description' => 'Movimientos agrupados por tercero y cuenta, con saldo acumulado.', 'filters' => ['dates', 'accounts', 'third_party']],
        'journal' => ['label' => 'Libro diario', 'group' => 'Contabilidad', 'description' => 'Todos los asientos ordenados por fecha, con subtotal por comprobante.', 'filters' => ['dates']],
        'vouchers_detail' => ['label' => 'Comprobantes detallados', 'group' => 'Contabilidad', 'description' => 'Cada comprobante con su consecutivo, tercero, cuentas y valores.', 'filters' => ['dates', 'accounts', 'third_party']],
        'consecutives' => ['label' => 'Informe de consecutivos', 'group' => 'Contabilidad', 'description' => 'Primer y último número por documento y los consecutivos faltantes.', 'filters' => ['dates']],
        'balance_sheet' => ['label' => 'Balance general', 'group' => 'Estados financieros', 'description' => 'Activo, pasivo y patrimonio a la fecha de corte.', 'filters' => ['as_of']],
        'income_statement' => ['label' => 'Estado de resultados', 'group' => 'Estados financieros', 'description' => 'Ingresos, costos y gastos del periodo.', 'filters' => ['dates']],
        'trial_balance' => ['label' => 'Balance de prueba', 'group' => 'Estados financieros', 'description' => 'Saldo inicial, débitos, créditos y saldo final por cuenta.', 'filters' => ['dates', 'accounts']],
        'sales' => ['label' => 'Informe de ventas', 'group' => 'Comercial', 'description' => 'Facturas de venta con valores, abonos y saldo.', 'filters' => ['dates', 'third_party']],
        'purchases' => ['label' => 'Informe de compras', 'group' => 'Comercial', 'description' => 'Facturas de compra con impuestos, abonos y saldo.', 'filters' => ['dates', 'third_party']],
        'third_parties' => ['label' => 'Informe de terceros', 'group' => 'Comercial', 'description' => 'Clientes, proveedores y empleados con sus datos de contacto.', 'filters' => ['third_party']],
        'receivables' => ['label' => 'Cartera de clientes', 'group' => 'Cartera', 'description' => 'Saldos por cobrar con antigüedad por rangos de días.', 'filters' => ['as_of', 'third_party', 'credit_days']],
        'payables' => ['label' => 'Cartera de proveedores', 'group' => 'Cartera', 'description' => 'Saldos por pagar con antigüedad por rangos de días.', 'filters' => ['as_of', 'third_party', 'credit_days']],
        'overdue_receivables' => ['label' => 'Cartera vencida de clientes', 'group' => 'Cartera', 'description' => 'Solo facturas de clientes con plazo vencido.', 'filters' => ['as_of', 'third_party', 'credit_days']],
        'overdue_payables' => ['label' => 'Cartera vencida de proveedores', 'group' => 'Cartera', 'description' => 'Solo facturas de proveedores con plazo vencido.', 'filters' => ['as_of', 'third_party', 'credit_days']],
    ];

    /**
     * @return array<string, array<string, array{label: string, group: string, description: string, filters: list<string>}>>
     */
    public function catalog(): array
    {
        $groups = [];
        foreach (self::REPORTS as $key => $definition) {
            $groups[$definition['group']][$key] = $definition;
        }

        return $groups;
    }

    /**
     * @param  array{from: string, to: string, account_from: ?string, account_to: ?string, third_party: ?string, credit_days: int}  $filters
     * @return array{title: string, subtitle: string, columns: list<array{key: string, label: string, type: string}>, rows: list<array<string, mixed>>, totals: array<string, float>}
     */
    public function build(string $key, array $filters): array
    {
        $result = match ($key) {
            'auxiliary_account' => $this->auxiliary($filters, false),
            'auxiliary_third_party' => $this->auxiliary($filters, true),
            'journal' => $this->journal($filters),
            'vouchers_detail' => $this->vouchersDetail($filters),
            'consecutives' => $this->consecutives($filters),
            'balance_sheet' => $this->balanceSheet($filters),
            'income_statement' => $this->incomeStatement($filters),
            'trial_balance' => $this->trialBalance($filters),
            'sales' => $this->sales($filters),
            'purchases' => $this->purchases($filters),
            'third_parties' => $this->thirdParties($filters),
            'receivables' => $this->portfolio('receivable', $filters, false),
            'payables' => $this->portfolio('payable', $filters, false),
            'overdue_receivables' => $this->portfolio('receivable', $filters, true),
            'overdue_payables' => $this->portfolio('payable', $filters, true),
        };

        $definition = self::REPORTS[$key];
        $usesAsOf = in_array('as_of', $definition['filters'], true);
        $usesDates = in_array('dates', $definition['filters'], true);

        return [
            'title' => $definition['label'],
            'subtitle' => $usesAsOf
                ? 'Corte al '.$this->formatDate($filters['to'])
                : ($usesDates ? 'Del '.$this->formatDate($filters['from']).' al '.$this->formatDate($filters['to']) : 'Estado actual'),
            ...$result,
        ];
    }

    /**
     * Saldos de cada forma de pago con cuenta PUC asociada (caja y bancos) en el periodo.
     *
     * @return array{columns: list<array{key: string, label: string, type: string}>, rows: list<array<string, mixed>>, totals: array<string, float>}
     */
    public function cashBankSummary(string $from, string $to): array
    {
        $rows = [];
        $totals = ['opening' => 0.0, 'debit' => 0.0, 'credit' => 0.0, 'closing' => 0.0];

        foreach ($this->cashBankMethods() as $method) {
            $opening = $this->balanceBefore($method->chart_of_account_id, $from);
            $period = $this->periodTotals($method->chart_of_account_id, $from, $to);
            $closing = round($opening + $period['debit'] - $period['credit'], 2);

            $rows[] = [
                'id' => $method->id,
                'name' => $method->is_cash ? 'Caja - '.$method->name : trim(($method->bank_name ?: $method->name).' '.($method->account_number ?? '')),
                'account' => $method->account?->code.' - '.$method->account?->name,
                'opening' => $opening,
                'debit' => $period['debit'],
                'credit' => $period['credit'],
                'closing' => $closing,
            ];
            $totals['opening'] += $opening;
            $totals['debit'] += $period['debit'];
            $totals['credit'] += $period['credit'];
            $totals['closing'] += $closing;
        }

        return [
            'columns' => [
                ['key' => 'name', 'label' => 'Caja / Banco', 'type' => 'text'],
                ['key' => 'account', 'label' => 'Cuenta contable', 'type' => 'text'],
                ['key' => 'opening', 'label' => 'Saldo anterior', 'type' => 'money'],
                ['key' => 'debit', 'label' => 'Ingresos (débitos)', 'type' => 'money'],
                ['key' => 'credit', 'label' => 'Egresos (créditos)', 'type' => 'money'],
                ['key' => 'closing', 'label' => 'Saldo final', 'type' => 'money'],
            ],
            'rows' => $rows,
            'totals' => $totals,
        ];
    }

    /**
     * Movimientos de la cuenta contable de una caja o banco, con saldo acumulado.
     *
     * @return array{columns: list<array{key: string, label: string, type: string}>, rows: list<array<string, mixed>>, totals: array<string, float>}
     */
    public function cashBankMovements(PaymentMethod $method, string $from, string $to): array
    {
        $balance = $this->balanceBefore($method->chart_of_account_id, $from);
        $rows = [['date' => null, 'voucher' => '', 'type' => '', 'third_party' => '', 'detail' => 'Saldo anterior', 'debit' => null, 'credit' => null, 'balance' => $balance, '_kind' => 'subtotal']];
        $debit = 0.0;
        $credit = 0.0;

        foreach ($this->linesQuery($from, $to)->where('accounting_voucher_lines.chart_of_account_id', $method->chart_of_account_id)->orderBy('accounting_vouchers.voucher_date')->orderBy('accounting_voucher_lines.id')->get() as $line) {
            $balance = round($balance + (float) $line->debit - (float) $line->credit, 2);
            $debit += (float) $line->debit;
            $credit += (float) $line->credit;
            $rows[] = [
                'date' => $line->voucher_date,
                'voucher' => $line->consecutive,
                'type' => $this->voucherTypeLabel($line->voucher_type),
                'third_party' => $line->voucher_third_party,
                'detail' => $line->detail,
                'debit' => (float) $line->debit,
                'credit' => (float) $line->credit,
                'balance' => $balance,
            ];
        }

        return [
            'columns' => [
                ['key' => 'date', 'label' => 'Fecha', 'type' => 'date'],
                ['key' => 'voucher', 'label' => 'Comprobante', 'type' => 'text'],
                ['key' => 'type', 'label' => 'Tipo', 'type' => 'text'],
                ['key' => 'third_party', 'label' => 'Tercero', 'type' => 'text'],
                ['key' => 'detail', 'label' => 'Detalle', 'type' => 'text'],
                ['key' => 'debit', 'label' => 'Ingresos', 'type' => 'money'],
                ['key' => 'credit', 'label' => 'Egresos', 'type' => 'money'],
                ['key' => 'balance', 'label' => 'Saldo', 'type' => 'money'],
            ],
            'rows' => $rows,
            'totals' => ['debit' => $debit, 'credit' => $credit],
        ];
    }

    /**
     * @return Collection<int, PaymentMethod>
     */
    public function cashBankMethods(): Collection
    {
        return PaymentMethod::query()
            ->whereNotNull('chart_of_account_id')
            ->with('account')
            ->orderByDesc('is_cash')
            ->orderBy('name')
            ->get();
    }

    private function auxiliary(array $filters, bool $byThirdParty): array
    {
        $lines = $this->filteredLines($filters)
            ->when($byThirdParty ? $filters['third_party'] : null, fn (Builder $query, string $name) => $query->where('accounting_vouchers.third_party', 'like', '%'.$name.'%'))
            ->orderBy($byThirdParty ? 'accounting_vouchers.third_party' : 'chart_of_accounts.code')
            ->orderBy($byThirdParty ? 'chart_of_accounts.code' : 'accounting_vouchers.voucher_date')
            ->orderBy('accounting_vouchers.voucher_date')
            ->orderBy('accounting_voucher_lines.id')
            ->get();

        $openings = $this->openingBalances($filters, $byThirdParty);
        $rows = [];
        $running = [];
        $totalDebit = 0.0;
        $totalCredit = 0.0;
        $current = null;

        foreach ($lines as $line) {
            $group = $byThirdParty ? ($line->voucher_third_party ?: 'Sin tercero').'|'.$line->account_code : $line->account_code;

            if ($group !== $current) {
                $current = $group;
                $opening = $openings[$group] ?? 0.0;
                $running[$group] = $opening;
                $label = $byThirdParty
                    ? ($line->voucher_third_party ?: 'Sin tercero').' · '.$line->account_code.' - '.$line->account_name
                    : $line->account_code.' - '.$line->account_name;
                $rows[] = ['account' => $label, 'date' => null, 'voucher' => '', 'type' => '', 'third_party' => '', 'detail' => 'Saldo anterior', 'debit' => null, 'credit' => null, 'balance' => $opening, '_kind' => 'header'];
            }

            $running[$group] = round($running[$group] + $this->signed($line->account_nature, (float) $line->debit, (float) $line->credit), 2);
            $totalDebit += (float) $line->debit;
            $totalCredit += (float) $line->credit;
            $rows[] = [
                'account' => $line->account_code,
                'date' => $line->voucher_date,
                'voucher' => $line->consecutive,
                'type' => $this->voucherTypeLabel($line->voucher_type),
                'third_party' => $line->voucher_third_party,
                'detail' => $line->detail,
                'debit' => (float) $line->debit,
                'credit' => (float) $line->credit,
                'balance' => $running[$group],
            ];
        }

        return [
            'columns' => [
                ['key' => 'account', 'label' => 'Cuenta', 'type' => 'text'],
                ['key' => 'date', 'label' => 'Fecha', 'type' => 'date'],
                ['key' => 'voucher', 'label' => 'Comprobante', 'type' => 'text'],
                ['key' => 'type', 'label' => 'Tipo', 'type' => 'text'],
                ['key' => 'third_party', 'label' => 'Tercero', 'type' => 'text'],
                ['key' => 'detail', 'label' => 'Detalle', 'type' => 'text'],
                ['key' => 'debit', 'label' => 'Débito', 'type' => 'money'],
                ['key' => 'credit', 'label' => 'Crédito', 'type' => 'money'],
                ['key' => 'balance', 'label' => 'Saldo', 'type' => 'money'],
            ],
            'rows' => $rows,
            'totals' => ['debit' => $totalDebit, 'credit' => $totalCredit],
        ];
    }

    private function journal(array $filters): array
    {
        $lines = $this->linesQuery($filters['from'], $filters['to'])
            ->orderBy('accounting_vouchers.voucher_date')
            ->orderBy('accounting_vouchers.id')
            ->orderBy('accounting_voucher_lines.id')
            ->get();

        $rows = [];
        $totalDebit = 0.0;
        $totalCredit = 0.0;
        $voucherDebit = 0.0;
        $voucherCredit = 0.0;
        $currentVoucher = null;

        $closeVoucher = function () use (&$rows, &$voucherDebit, &$voucherCredit, &$currentVoucher): void {
            if ($currentVoucher !== null) {
                $rows[] = ['date' => null, 'voucher' => $currentVoucher, 'account' => '', 'third_party' => '', 'detail' => 'Subtotal comprobante', 'debit' => $voucherDebit, 'credit' => $voucherCredit, '_kind' => 'subtotal'];
            }
            $voucherDebit = 0.0;
            $voucherCredit = 0.0;
        };

        foreach ($lines as $line) {
            if ($line->consecutive !== $currentVoucher) {
                $closeVoucher();
                $currentVoucher = $line->consecutive;
            }

            $voucherDebit += (float) $line->debit;
            $voucherCredit += (float) $line->credit;
            $totalDebit += (float) $line->debit;
            $totalCredit += (float) $line->credit;
            $rows[] = [
                'date' => $line->voucher_date,
                'voucher' => $line->consecutive,
                'account' => $line->account_code.' - '.$line->account_name,
                'third_party' => $line->voucher_third_party,
                'detail' => $line->detail,
                'debit' => (float) $line->debit,
                'credit' => (float) $line->credit,
            ];
        }
        $closeVoucher();

        return [
            'columns' => [
                ['key' => 'date', 'label' => 'Fecha', 'type' => 'date'],
                ['key' => 'voucher', 'label' => 'Comprobante', 'type' => 'text'],
                ['key' => 'account', 'label' => 'Cuenta', 'type' => 'text'],
                ['key' => 'third_party', 'label' => 'Tercero', 'type' => 'text'],
                ['key' => 'detail', 'label' => 'Detalle', 'type' => 'text'],
                ['key' => 'debit', 'label' => 'Débito', 'type' => 'money'],
                ['key' => 'credit', 'label' => 'Crédito', 'type' => 'money'],
            ],
            'rows' => $rows,
            'totals' => ['debit' => $totalDebit, 'credit' => $totalCredit],
        ];
    }

    private function vouchersDetail(array $filters): array
    {
        $lines = $this->filteredLines($filters)
            ->when($filters['third_party'], fn (Builder $query, string $name) => $query->where('accounting_vouchers.third_party', 'like', '%'.$name.'%'))
            ->orderBy('accounting_vouchers.voucher_date')
            ->orderBy('accounting_vouchers.consecutive')
            ->orderBy('accounting_voucher_lines.id')
            ->get();

        $totalDebit = 0.0;
        $totalCredit = 0.0;
        $rows = $lines->map(function ($line) use (&$totalDebit, &$totalCredit): array {
            $totalDebit += (float) $line->debit;
            $totalCredit += (float) $line->credit;

            return [
                'date' => $line->voucher_date,
                'voucher' => $line->consecutive,
                'type' => $this->voucherTypeLabel($line->voucher_type),
                'third_party' => $line->voucher_third_party,
                'account' => $line->account_code.' - '.$line->account_name,
                'detail' => $line->detail,
                'debit' => (float) $line->debit,
                'credit' => (float) $line->credit,
            ];
        })->all();

        return [
            'columns' => [
                ['key' => 'date', 'label' => 'Fecha', 'type' => 'date'],
                ['key' => 'voucher', 'label' => 'Consecutivo', 'type' => 'text'],
                ['key' => 'type', 'label' => 'Tipo', 'type' => 'text'],
                ['key' => 'third_party', 'label' => 'Tercero', 'type' => 'text'],
                ['key' => 'account', 'label' => 'Cuenta', 'type' => 'text'],
                ['key' => 'detail', 'label' => 'Detalle', 'type' => 'text'],
                ['key' => 'debit', 'label' => 'Débito', 'type' => 'money'],
                ['key' => 'credit', 'label' => 'Crédito', 'type' => 'money'],
            ],
            'rows' => $rows,
            'totals' => ['debit' => $totalDebit, 'credit' => $totalCredit],
        ];
    }

    private function consecutives(array $filters): array
    {
        $families = [];
        $collect = function (string $family, iterable $numbers) use (&$families): void {
            foreach ($numbers as $number) {
                $number = (string) $number;
                if (! preg_match('/^(.*?)(\d+)$/', $number, $matches)) {
                    continue;
                }
                $families[$family.'|'.$matches[1]][] = (int) $matches[2];
            }
        };

        AccountingVoucher::query()->whereBetween('voucher_date', [$filters['from'], $filters['to']])
            ->get(['voucher_type', 'consecutive'])
            ->groupBy('voucher_type')
            ->each(fn (Collection $vouchers, string $type) => $collect($this->voucherTypeLabel($type), $vouchers->pluck('consecutive')));
        $collect('Facturas de venta', Sale::query()->whereBetween('sale_date', [$filters['from'], $filters['to']])->pluck('invoice_number'));
        $collect('Documentos soporte', SupportDocument::query()->whereBetween('document_date', [$filters['from'], $filters['to']])->pluck('consecutive'));
        CommercialDocument::query()->whereBetween('document_date', [$filters['from'], $filters['to']])
            ->get(['document_type', 'consecutive'])
            ->groupBy('document_type')
            ->each(fn (Collection $documents, string $type) => $collect(CommercialDocument::TYPES[$type] ?? $type, $documents->pluck('consecutive')));

        ksort($families);
        $rows = [];
        foreach ($families as $key => $numbers) {
            [$family, $prefix] = explode('|', $key, 2);
            sort($numbers);
            $numbers = array_values(array_unique($numbers));
            $span = end($numbers) - $numbers[0];
            $missing = $span <= 100000 ? array_values(array_diff(range($numbers[0], end($numbers)), $numbers)) : [];
            $shown = array_slice($missing, 0, 30);
            $rows[] = [
                'document' => $family,
                'prefix' => $prefix === '' ? '(sin prefijo)' : $prefix,
                'first' => $prefix.$numbers[0],
                'last' => $prefix.end($numbers),
                'count' => count($numbers),
                'missing_count' => count($missing),
                'missing' => $shown === [] ? '' : implode(', ', array_map(fn (int $n) => $prefix.$n, $shown)).(count($missing) > 30 ? ' …' : ''),
            ];
        }

        return [
            'columns' => [
                ['key' => 'document', 'label' => 'Documento', 'type' => 'text'],
                ['key' => 'prefix', 'label' => 'Prefijo', 'type' => 'text'],
                ['key' => 'first', 'label' => 'Primer consecutivo', 'type' => 'text'],
                ['key' => 'last', 'label' => 'Último consecutivo', 'type' => 'text'],
                ['key' => 'count', 'label' => 'Cantidad', 'type' => 'int'],
                ['key' => 'missing_count', 'label' => 'Faltantes', 'type' => 'int'],
                ['key' => 'missing', 'label' => 'Números faltantes', 'type' => 'text'],
            ],
            'rows' => $rows,
            'totals' => [],
        ];
    }

    private function balanceSheet(array $filters): array
    {
        $balances = $this->accountBalances(null, $filters['to']);
        $rows = [];
        $classTotals = [];

        foreach ([1 => 'ACTIVO', 2 => 'PASIVO', 3 => 'PATRIMONIO'] as $class => $label) {
            $rows[] = ['code' => '', 'name' => $label, 'balance' => null, '_kind' => 'header'];
            $classTotals[$class] = 0.0;
            foreach ($balances->where('class', $class) as $account) {
                if (abs($account['balance']) < 0.005) {
                    continue;
                }
                $classTotals[$class] += $account['balance'];
                $rows[] = ['code' => $account['code'], 'name' => $account['name'], 'balance' => $account['balance']];
            }
            $rows[] = ['code' => '', 'name' => 'TOTAL '.$label, 'balance' => round($classTotals[$class], 2), '_kind' => 'subtotal'];
        }

        $result = round($balances->whereIn('class', [4, 5, 6, 7])->sum(fn (array $account) => $account['class'] === 4 ? $account['balance'] : -$account['balance']), 2);
        $rows[] = ['code' => '', 'name' => 'Resultado acumulado (ingresos - costos y gastos)', 'balance' => $result];
        $equity = round($classTotals[3] + $result, 2);
        $rows[] = ['code' => '', 'name' => 'TOTAL PATRIMONIO + RESULTADO', 'balance' => $equity, '_kind' => 'subtotal'];
        $rows[] = ['code' => '', 'name' => 'TOTAL PASIVO + PATRIMONIO', 'balance' => round($classTotals[2] + $equity, 2), '_kind' => 'total'];
        $rows[] = ['code' => '', 'name' => 'Diferencia (Activo - Pasivo - Patrimonio)', 'balance' => round($classTotals[1] - $classTotals[2] - $equity, 2), '_kind' => 'total'];

        return [
            'columns' => [
                ['key' => 'code', 'label' => 'Código', 'type' => 'text'],
                ['key' => 'name', 'label' => 'Cuenta', 'type' => 'text'],
                ['key' => 'balance', 'label' => 'Saldo', 'type' => 'money'],
            ],
            'rows' => $rows,
            'totals' => [],
        ];
    }

    private function incomeStatement(array $filters): array
    {
        $movement = $this->accountBalances($filters['from'], $filters['to'], [4, 5, 6, 7]);
        $rows = [];
        $sections = [4 => 'INGRESOS', 6 => 'COSTO DE VENTAS', 7 => 'COSTOS DE PRODUCCIÓN', 5 => 'GASTOS'];
        $totals = [];

        foreach ($sections as $class => $label) {
            $rows[] = ['code' => '', 'name' => $label, 'balance' => null, '_kind' => 'header'];
            $totals[$class] = 0.0;
            foreach ($movement->where('class', $class) as $account) {
                if (abs($account['balance']) < 0.005) {
                    continue;
                }
                $totals[$class] += $account['balance'];
                $rows[] = ['code' => $account['code'], 'name' => $account['name'], 'balance' => $account['balance']];
            }
            $rows[] = ['code' => '', 'name' => 'TOTAL '.$label, 'balance' => round($totals[$class], 2), '_kind' => 'subtotal'];
        }

        $gross = round($totals[4] - $totals[6] - $totals[7], 2);
        $rows[] = ['code' => '', 'name' => 'UTILIDAD BRUTA', 'balance' => $gross, '_kind' => 'subtotal'];
        $rows[] = ['code' => '', 'name' => 'UTILIDAD (PÉRDIDA) DEL PERIODO', 'balance' => round($gross - $totals[5], 2), '_kind' => 'total'];

        return [
            'columns' => [
                ['key' => 'code', 'label' => 'Código', 'type' => 'text'],
                ['key' => 'name', 'label' => 'Cuenta', 'type' => 'text'],
                ['key' => 'balance', 'label' => 'Valor del periodo', 'type' => 'money'],
            ],
            'rows' => $rows,
            'totals' => [],
        ];
    }

    private function trialBalance(array $filters): array
    {
        $opening = $this->accountBalances(null, Carbon::parse($filters['from'])->subDay()->toDateString(), null, true);
        $period = $this->periodAccountTotals($filters);
        $codes = collect($opening->keys())->merge($period->keys())->unique()->sort()->values();
        $accounts = ChartOfAccount::query()->whereIn('code', $codes)->get(['code', 'name', 'nature'])->keyBy('code');

        $rows = [];
        $totals = ['opening' => 0.0, 'debit' => 0.0, 'credit' => 0.0, 'closing' => 0.0];

        foreach ($codes as $code) {
            $nature = $accounts[$code]->nature ?? 'debito';
            $start = (float) ($opening[$code]['balance'] ?? 0);
            $debit = (float) ($period[$code]['debit'] ?? 0);
            $credit = (float) ($period[$code]['credit'] ?? 0);
            $closing = round($start + $this->signed($nature, $debit, $credit), 2);
            if (abs($start) < 0.005 && $debit == 0.0 && $credit == 0.0) {
                continue;
            }
            $rows[] = ['code' => $code, 'name' => $accounts[$code]->name ?? '', 'opening' => $start, 'debit' => $debit, 'credit' => $credit, 'closing' => $closing];
            $totals['debit'] += $debit;
            $totals['credit'] += $credit;
        }

        return [
            'columns' => [
                ['key' => 'code', 'label' => 'Código', 'type' => 'text'],
                ['key' => 'name', 'label' => 'Cuenta', 'type' => 'text'],
                ['key' => 'opening', 'label' => 'Saldo inicial', 'type' => 'money'],
                ['key' => 'debit', 'label' => 'Débitos', 'type' => 'money'],
                ['key' => 'credit', 'label' => 'Créditos', 'type' => 'money'],
                ['key' => 'closing', 'label' => 'Saldo final', 'type' => 'money'],
            ],
            'rows' => $rows,
            'totals' => ['debit' => $totals['debit'], 'credit' => $totals['credit']],
        ];
    }

    private function sales(array $filters): array
    {
        $totals = ['subtotal' => 0.0, 'iva' => 0.0, 'total' => 0.0, 'paid' => 0.0, 'balance' => 0.0];
        $rows = Sale::query()
            ->with(['payments', 'creditNotes', 'debitNotes'])
            ->whereBetween('sale_date', [$filters['from'], $filters['to']])
            ->when($filters['third_party'], fn (Builder $query, string $name) => $query->where('customer_name', 'like', '%'.$name.'%'))
            ->orderBy('sale_date')->orderBy('id')
            ->get()
            ->map(function (Sale $sale) use (&$totals): array {
                $paid = $sale->paidAmount();
                $balance = $sale->balanceDue((float) $sale->total);
                $totals['subtotal'] += (float) $sale->subtotal;
                $totals['iva'] += (float) $sale->iva_total;
                $totals['total'] += (float) $sale->total;
                $totals['paid'] += $paid;
                $totals['balance'] += $balance;

                return [
                    'date' => $sale->sale_date->toDateString(),
                    'document' => $sale->invoice_number,
                    'third_party' => $sale->customer_name,
                    'subtotal' => (float) $sale->subtotal,
                    'iva' => (float) $sale->iva_total,
                    'total' => (float) $sale->total,
                    'paid' => $paid,
                    'balance' => $balance,
                    'dian' => $sale->skip_dian ? 'Interna' : ($sale->factus_status === 'enviada' ? 'Enviada' : 'Pendiente'),
                ];
            })->all();

        return [
            'columns' => [
                ['key' => 'date', 'label' => 'Fecha', 'type' => 'date'],
                ['key' => 'document', 'label' => 'Factura', 'type' => 'text'],
                ['key' => 'third_party', 'label' => 'Cliente', 'type' => 'text'],
                ['key' => 'subtotal', 'label' => 'Subtotal', 'type' => 'money'],
                ['key' => 'iva', 'label' => 'IVA', 'type' => 'money'],
                ['key' => 'total', 'label' => 'Total', 'type' => 'money'],
                ['key' => 'paid', 'label' => 'Abonado', 'type' => 'money'],
                ['key' => 'balance', 'label' => 'Saldo', 'type' => 'money'],
                ['key' => 'dian', 'label' => 'DIAN', 'type' => 'text'],
            ],
            'rows' => $rows,
            'totals' => $totals,
        ];
    }

    private function purchases(array $filters): array
    {
        $totals = ['subtotal' => 0.0, 'iva' => 0.0, 'withholding' => 0.0, 'total' => 0.0, 'balance' => 0.0];
        $rows = Purchase::query()
            ->with(['payments', 'adjustmentNotes'])
            ->whereBetween('purchase_date', [$filters['from'], $filters['to']])
            ->when($filters['third_party'], fn (Builder $query, string $name) => $query->where('provider', 'like', '%'.$name.'%'))
            ->orderBy('purchase_date')->orderBy('id')
            ->get()
            ->map(function (Purchase $purchase) use (&$totals): array {
                $balance = $purchase->balanceDue((float) $purchase->total_pagar);
                $totals['subtotal'] += (float) $purchase->subtotal;
                $totals['iva'] += (float) $purchase->iva_total;
                $totals['withholding'] += (float) $purchase->retefuente;
                $totals['total'] += (float) $purchase->total_pagar;
                $totals['balance'] += $balance;

                return [
                    'date' => $purchase->purchase_date->toDateString(),
                    'document' => $purchase->invoice_number,
                    'third_party' => $purchase->provider,
                    'subtotal' => (float) $purchase->subtotal,
                    'iva' => (float) $purchase->iva_total,
                    'withholding' => (float) $purchase->retefuente,
                    'total' => (float) $purchase->total_pagar,
                    'balance' => $balance,
                ];
            })->all();

        return [
            'columns' => [
                ['key' => 'date', 'label' => 'Fecha', 'type' => 'date'],
                ['key' => 'document', 'label' => 'Factura', 'type' => 'text'],
                ['key' => 'third_party', 'label' => 'Proveedor', 'type' => 'text'],
                ['key' => 'subtotal', 'label' => 'Subtotal', 'type' => 'money'],
                ['key' => 'iva', 'label' => 'IVA', 'type' => 'money'],
                ['key' => 'withholding', 'label' => 'Retefuente', 'type' => 'money'],
                ['key' => 'total', 'label' => 'Total a pagar', 'type' => 'money'],
                ['key' => 'balance', 'label' => 'Saldo', 'type' => 'money'],
            ],
            'rows' => $rows,
            'totals' => $totals,
        ];
    }

    private function thirdParties(array $filters): array
    {
        $rows = ThirdParty::query()
            ->when($filters['third_party'], fn (Builder $query, string $name) => $query->where(fn (Builder $inner) => $inner->where('name', 'like', '%'.$name.'%')->orWhere('document', 'like', '%'.$name.'%')))
            ->orderBy('name')
            ->get()
            ->map(fn (ThirdParty $party): array => [
                'name' => $party->name,
                'document' => trim($party->document.($party->verification_digit ? '-'.$party->verification_digit : '')),
                'kind' => $party->type === 'juridica' ? 'Persona jurídica' : 'Persona natural',
                'roles' => collect([$party->is_customer ? 'Cliente' : null, $party->is_supplier ? 'Proveedor' : null, $party->is_employee ? 'Empleado' : null])->filter()->implode(', '),
                'email' => $party->email,
                'phone' => $party->phone,
                'city' => $party->city,
                'address' => $party->address,
                'status' => $party->active ? 'Activo' : 'Inactivo',
            ])->all();

        return [
            'columns' => [
                ['key' => 'name', 'label' => 'Nombre', 'type' => 'text'],
                ['key' => 'document', 'label' => 'Documento', 'type' => 'text'],
                ['key' => 'kind', 'label' => 'Tipo de persona', 'type' => 'text'],
                ['key' => 'roles', 'label' => 'Rol', 'type' => 'text'],
                ['key' => 'email', 'label' => 'Correo', 'type' => 'text'],
                ['key' => 'phone', 'label' => 'Teléfono', 'type' => 'text'],
                ['key' => 'city', 'label' => 'Ciudad', 'type' => 'text'],
                ['key' => 'address', 'label' => 'Dirección', 'type' => 'text'],
                ['key' => 'status', 'label' => 'Estado', 'type' => 'text'],
            ],
            'rows' => $rows,
            'totals' => [],
        ];
    }

    private function portfolio(string $side, array $filters, bool $onlyOverdue): array
    {
        $cutoff = Carbon::parse($filters['to'])->startOfDay();
        $creditDays = $filters['credit_days'];
        $name = $filters['third_party'];
        $documents = collect();

        $push = function (string $party, string $number, Carbon $date, ?Carbon $due, float $total, float $paid, float $balance) use ($documents, $cutoff, $creditDays): void {
            if ($balance <= 0) {
                return;
            }
            $due ??= $date->copy()->addDays($creditDays);
            $documents->push([
                'third_party' => $party,
                'document' => $number,
                'date' => $date->toDateString(),
                'due_date' => $due->toDateString(),
                'days' => max(0, (int) $due->diffInDays($cutoff, false)),
                'total' => $total,
                'paid' => $paid,
                'balance' => $balance,
            ]);
        };

        if ($side === 'receivable') {
            Sale::query()->with(['payments', 'creditNotes', 'debitNotes'])
                ->whereDate('sale_date', '<=', $filters['to'])
                ->when($name, fn (Builder $query) => $query->where('customer_name', 'like', '%'.$name.'%'))
                ->get()
                ->each(fn (Sale $sale) => $push($sale->customer_name, $sale->invoice_number, $sale->sale_date, null, (float) $sale->total, $sale->paidAmount(), $sale->balanceDue((float) $sale->total)));
        } else {
            Purchase::query()->with(['payments', 'adjustmentNotes'])
                ->whereDate('purchase_date', '<=', $filters['to'])
                ->when($name, fn (Builder $query) => $query->where('provider', 'like', '%'.$name.'%'))
                ->get()
                ->each(fn (Purchase $purchase) => $push($purchase->provider, $purchase->invoice_number, $purchase->purchase_date, null, (float) $purchase->total_pagar, $purchase->paidAmount(), $purchase->balanceDue((float) $purchase->total_pagar)));
            SupportDocument::query()->with(['payments', 'supplier'])
                ->whereDate('document_date', '<=', $filters['to'])
                ->get()
                ->filter(fn (SupportDocument $document) => ! $name || str_contains(mb_strtolower((string) $document->supplier?->name), mb_strtolower($name)))
                ->each(fn (SupportDocument $document) => $push((string) $document->supplier?->name, $document->consecutive, $document->document_date, null, (float) $document->total, $document->paidAmount(), $document->balanceDue((float) $document->total)));
        }

        OpeningBalanceInvoice::query()->with('payments')
            ->where('invoice_type', $side === 'receivable' ? 'cliente' : 'proveedor')
            ->whereDate('invoice_date', '<=', $filters['to'])
            ->when($name, fn (Builder $query) => $query->where('third_party_name', 'like', '%'.$name.'%'))
            ->get()
            ->each(fn (OpeningBalanceInvoice $invoice) => $push($invoice->third_party_name, $invoice->invoice_number, $invoice->invoice_date, $invoice->due_date, (float) $invoice->opening_balance, $invoice->paidAmount(), $invoice->balanceDue((float) $invoice->opening_balance)));

        $rows = $documents
            ->when($onlyOverdue, fn (Collection $items) => $items->filter(fn (array $row) => $row['days'] > 0))
            ->sortBy([['third_party', 'asc'], ['date', 'asc']])
            ->map(function (array $row): array {
                $days = $row['days'];

                return $row + [
                    'current' => $days === 0 ? $row['balance'] : null,
                    'd30' => $days >= 1 && $days <= 30 ? $row['balance'] : null,
                    'd60' => $days >= 31 && $days <= 60 ? $row['balance'] : null,
                    'd90' => $days >= 61 && $days <= 90 ? $row['balance'] : null,
                    'd90plus' => $days > 90 ? $row['balance'] : null,
                ];
            })->values();

        $totals = [];
        foreach (['total', 'paid', 'balance', 'current', 'd30', 'd60', 'd90', 'd90plus'] as $column) {
            $totals[$column] = (float) $rows->sum($column);
        }

        return [
            'columns' => [
                ['key' => 'third_party', 'label' => $side === 'receivable' ? 'Cliente' : 'Proveedor', 'type' => 'text'],
                ['key' => 'document', 'label' => 'Documento', 'type' => 'text'],
                ['key' => 'date', 'label' => 'Fecha', 'type' => 'date'],
                ['key' => 'due_date', 'label' => 'Vence', 'type' => 'date'],
                ['key' => 'days', 'label' => 'Días vencido', 'type' => 'int'],
                ['key' => 'total', 'label' => 'Valor', 'type' => 'money'],
                ['key' => 'paid', 'label' => 'Abonado', 'type' => 'money'],
                ['key' => 'balance', 'label' => 'Saldo', 'type' => 'money'],
                ['key' => 'current', 'label' => 'Corriente', 'type' => 'money'],
                ['key' => 'd30', 'label' => '1-30 días', 'type' => 'money'],
                ['key' => 'd60', 'label' => '31-60 días', 'type' => 'money'],
                ['key' => 'd90', 'label' => '61-90 días', 'type' => 'money'],
                ['key' => 'd90plus', 'label' => 'Más de 90', 'type' => 'money'],
            ],
            'rows' => $rows->all(),
            'totals' => $totals,
        ];
    }

    private function linesBase(string $from, string $to): Builder
    {
        return AccountingVoucherLine::query()
            ->join('accounting_vouchers', 'accounting_vouchers.id', '=', 'accounting_voucher_lines.accounting_voucher_id')
            ->join('chart_of_accounts', 'chart_of_accounts.id', '=', 'accounting_voucher_lines.chart_of_account_id')
            ->whereDate('accounting_vouchers.voucher_date', '>=', $from)
            ->whereDate('accounting_vouchers.voucher_date', '<=', $to);
    }

    private function linesQuery(string $from, string $to): Builder
    {
        return $this->linesBase($from, $to)
            ->select([
                'accounting_voucher_lines.id', 'accounting_voucher_lines.detail', 'accounting_voucher_lines.debit', 'accounting_voucher_lines.credit',
                'accounting_vouchers.voucher_date', 'accounting_vouchers.consecutive', 'accounting_vouchers.voucher_type',
                'accounting_vouchers.third_party as voucher_third_party',
                'chart_of_accounts.code as account_code', 'chart_of_accounts.name as account_name', 'chart_of_accounts.nature as account_nature',
            ]);
    }

    private function filteredLines(array $filters): Builder
    {
        $query = $this->linesQuery($filters['from'], $filters['to']);
        $this->applyAccountRange($query, $filters);

        return $query;
    }

    private function applyAccountRange(Builder $query, array $filters): void
    {
        if (! $filters['account_from']) {
            return;
        }

        $query->where('chart_of_accounts.code', '>=', $filters['account_from'])
            ->where('chart_of_accounts.code', '<=', ($filters['account_to'] ?: $filters['account_from']).'~');
    }

    /**
     * @return array<string, float>
     */
    private function openingBalances(array $filters, bool $byThirdParty): array
    {
        $query = AccountingVoucherLine::query()
            ->join('accounting_vouchers', 'accounting_vouchers.id', '=', 'accounting_voucher_lines.accounting_voucher_id')
            ->join('chart_of_accounts', 'chart_of_accounts.id', '=', 'accounting_voucher_lines.chart_of_account_id')
            ->whereDate('accounting_vouchers.voucher_date', '<', $filters['from'])
            ->when($byThirdParty ? $filters['third_party'] : null, fn (Builder $inner, string $name) => $inner->where('accounting_vouchers.third_party', 'like', '%'.$name.'%'));
        $this->applyAccountRange($query, $filters);

        $balances = [];
        $query->selectRaw('chart_of_accounts.code as account_code, chart_of_accounts.nature as account_nature, accounting_vouchers.third_party as voucher_third_party, SUM(accounting_voucher_lines.debit) as debit, SUM(accounting_voucher_lines.credit) as credit')
            ->groupBy('chart_of_accounts.code', 'chart_of_accounts.nature', 'accounting_vouchers.third_party')
            ->get()
            ->each(function ($row) use (&$balances, $byThirdParty): void {
                $key = $byThirdParty ? ($row->voucher_third_party ?: 'Sin tercero').'|'.$row->account_code : $row->account_code;
                $balances[$key] = round(($balances[$key] ?? 0) + $this->signed($row->account_nature, (float) $row->debit, (float) $row->credit), 2);
            });

        return $balances;
    }

    /**
     * Saldos por cuenta (según su naturaleza) entre fechas; sin $from acumula desde el inicio.
     *
     * @param  list<int>|null  $classes
     * @return Collection<string, array{code: string, name: string, class: int, balance: float}>
     */
    private function accountBalances(?string $from, string $to, ?array $classes = null, bool $keyByCode = false): Collection
    {
        $query = AccountingVoucherLine::query()
            ->join('accounting_vouchers', 'accounting_vouchers.id', '=', 'accounting_voucher_lines.accounting_voucher_id')
            ->join('chart_of_accounts', 'chart_of_accounts.id', '=', 'accounting_voucher_lines.chart_of_account_id')
            ->whereDate('accounting_vouchers.voucher_date', '<=', $to)
            ->when($from, fn (Builder $inner, string $date) => $inner->whereDate('accounting_vouchers.voucher_date', '>=', $date))
            ->when($classes, fn (Builder $inner, array $list) => $inner->whereIn('chart_of_accounts.class', $list));

        $balances = $query
            ->selectRaw('chart_of_accounts.code as code, chart_of_accounts.name as name, chart_of_accounts.class as class, chart_of_accounts.nature as nature, SUM(accounting_voucher_lines.debit) as debit, SUM(accounting_voucher_lines.credit) as credit')
            ->groupBy('chart_of_accounts.code', 'chart_of_accounts.name', 'chart_of_accounts.class', 'chart_of_accounts.nature')
            ->orderBy('chart_of_accounts.code')
            ->get()
            ->map(fn ($row): array => [
                'code' => $row->code,
                'name' => $row->name,
                'class' => (int) $row->class,
                'balance' => round($this->signed($row->nature, (float) $row->debit, (float) $row->credit), 2),
            ]);

        return $keyByCode ? $balances->keyBy('code') : $balances->values();
    }

    /**
     * @return Collection<string, array{debit: float, credit: float}>
     */
    private function periodAccountTotals(array $filters): Collection
    {
        $query = $this->linesBase($filters['from'], $filters['to']);
        $this->applyAccountRange($query, $filters);

        return $query->reorder()
            ->selectRaw('chart_of_accounts.code as code, SUM(accounting_voucher_lines.debit) as debit, SUM(accounting_voucher_lines.credit) as credit')
            ->groupBy('chart_of_accounts.code')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->code => ['debit' => (float) $row->debit, 'credit' => (float) $row->credit]]);
    }

    private function balanceBefore(int $accountId, string $date): float
    {
        $row = AccountingVoucherLine::query()
            ->join('accounting_vouchers', 'accounting_vouchers.id', '=', 'accounting_voucher_lines.accounting_voucher_id')
            ->where('accounting_voucher_lines.chart_of_account_id', $accountId)
            ->whereDate('accounting_vouchers.voucher_date', '<', $date)
            ->selectRaw('COALESCE(SUM(accounting_voucher_lines.debit), 0) as debit, COALESCE(SUM(accounting_voucher_lines.credit), 0) as credit')
            ->first();

        return round((float) $row->debit - (float) $row->credit, 2);
    }

    /**
     * @return array{debit: float, credit: float}
     */
    private function periodTotals(int $accountId, string $from, string $to): array
    {
        $row = $this->linesBase($from, $to)
            ->where('accounting_voucher_lines.chart_of_account_id', $accountId)
            ->selectRaw('COALESCE(SUM(accounting_voucher_lines.debit), 0) as debit, COALESCE(SUM(accounting_voucher_lines.credit), 0) as credit')
            ->first();

        return ['debit' => (float) $row->debit, 'credit' => (float) $row->credit];
    }

    private function signed(?string $nature, float $debit, float $credit): float
    {
        return in_array($nature, ['credito', 'credit'], true) ? $credit - $debit : $debit - $credit;
    }

    private function voucherTypeLabel(string $type): string
    {
        return AccountingVoucherController::VOUCHER_TYPES[$type] ?? $type;
    }

    private function formatDate(string $date): string
    {
        return Carbon::parse($date)->format('d/m/Y');
    }
}
