<?php

namespace App\Services;

use App\Models\Company;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class FinancialStatementsReportService
{
    public function generate(int $companyId, string $from, string $to): array
    {
        $company = Company::query()->findOrFail($companyId);
        $yearStart = CarbonImmutable::parse($to)->startOfYear()->toDateString();
        $accounts = $this->ledgerQuery($companyId)
            ->where('accounts.allows_posting', true)
            ->whereIn('accounts.class', [1, 2, 3, 4, 5, 6, 7])
            ->where('vouchers.voucher_date', '<=', $to)
            ->select([
                'accounts.id',
                'accounts.code',
                'accounts.name',
                'accounts.class',
            ])
            ->selectRaw('COALESCE(SUM(CASE WHEN vouchers.voucher_date < ? THEN lines.debit ELSE 0 END), 0) as debit_opening', [$from])
            ->selectRaw('COALESCE(SUM(CASE WHEN vouchers.voucher_date < ? THEN lines.credit ELSE 0 END), 0) as credit_opening', [$from])
            ->selectRaw('COALESCE(SUM(CASE WHEN vouchers.voucher_date BETWEEN ? AND ? THEN lines.debit ELSE 0 END), 0) as debit_period', [$from, $to])
            ->selectRaw('COALESCE(SUM(CASE WHEN vouchers.voucher_date BETWEEN ? AND ? THEN lines.credit ELSE 0 END), 0) as credit_period', [$from, $to])
            ->selectRaw('COALESCE(SUM(CASE WHEN vouchers.voucher_date BETWEEN ? AND ? THEN lines.debit ELSE 0 END), 0) as debit_ytd', [$yearStart, $to])
            ->selectRaw('COALESCE(SUM(CASE WHEN vouchers.voucher_date BETWEEN ? AND ? THEN lines.credit ELSE 0 END), 0) as credit_ytd', [$yearStart, $to])
            ->selectRaw('COALESCE(SUM(lines.debit), 0) as debit_closing')
            ->selectRaw('COALESCE(SUM(lines.credit), 0) as credit_closing')
            ->groupBy('accounts.id', 'accounts.code', 'accounts.name', 'accounts.class')
            ->orderBy('accounts.code')
            ->get()
            ->map(fn (object $account): array => [
                'code' => (string) $account->code,
                'name' => (string) $account->name,
                'class' => (int) $account->class,
                'opening' => $this->signedBalance((int) $account->class, (float) $account->debit_opening, (float) $account->credit_opening),
                'period' => $this->signedBalance((int) $account->class, (float) $account->debit_period, (float) $account->credit_period),
                'ytd' => $this->signedBalance((int) $account->class, (float) $account->debit_ytd, (float) $account->credit_ytd),
                'closing' => $this->signedBalance((int) $account->class, (float) $account->debit_closing, (float) $account->credit_closing),
            ]);

        $assets = $this->accountsByClass($accounts, [1]);
        $liabilities = $this->accountsByClass($accounts, [2]);
        $equityAccounts = $this->accountsByClass($accounts, [3]);
        $revenueAccounts = $this->accountsByClass($accounts, [4]);
        $expenseAccounts = $this->accountsByClass($accounts, [5]);
        $costAccounts = $this->accountsByClass($accounts, [6, 7]);
        $profitAndLossAccounts = $this->accountsByClass($accounts, [4, 5, 6, 7]);

        $incomeStatement = [
            'revenues' => ['accounts' => $revenueAccounts, 'total' => $this->total($revenueAccounts, 'period')],
            'costs' => ['accounts' => $costAccounts, 'total' => $this->total($costAccounts, 'period')],
            'expenses' => ['accounts' => $expenseAccounts, 'total' => $this->total($expenseAccounts, 'period')],
        ];
        $incomeStatement['grossProfit'] = round($incomeStatement['revenues']['total'] - $incomeStatement['costs']['total'], 2);
        $incomeStatement['netIncome'] = round($incomeStatement['grossProfit'] - $incomeStatement['expenses']['total'], 2);

        $currentYearResult = round(
            $this->total($this->accountsByClass($accounts, [4]), 'ytd')
            - $this->total($this->accountsByClass($accounts, [5, 6, 7]), 'ytd'),
            2,
        );
        $totalAssets = $this->total($assets, 'closing');
        $totalLiabilities = $this->total($liabilities, 'closing');
        $equityAccountTotal = $this->total($equityAccounts, 'closing');
        $totalEquity = round($equityAccountTotal + $currentYearResult, 2);

        $cashAccounts = array_values(array_filter(
            $assets,
            static fn (array $account): bool => str_starts_with($account['code'], '11'),
        ));
        $cashFlowsByVoucher = $this->cashFlowsByVoucher($companyId, $from, $to)
            ->filter(static fn (object $voucher): bool => round((float) $voucher->cash_change, 2) !== 0.0);
        $financingFlow = round($cashFlowsByVoucher->sum('financing'), 2);
        $investingFlow = round($cashFlowsByVoucher->sum('investing'), 2);
        $cashChange = round($cashFlowsByVoucher->sum('cash_change'), 2);
        $operatingFlow = round($cashChange - $financingFlow - $investingFlow, 2);
        $openingCash = $this->total($cashAccounts, 'opening');
        $closingCash = $this->total($cashAccounts, 'closing');
        $netCashChange = round($operatingFlow + $investingFlow + $financingFlow, 2);

        $openingEquityAccounts = $this->total($equityAccounts, 'opening');
        $openingAccumulatedResult = $this->total($profitAndLossAccounts, 'opening');
        $openingEquity = round($openingEquityAccounts + $openingAccumulatedResult, 2);
        $equityMovements = $this->total($equityAccounts, 'period');
        $closingEquity = round($openingEquity + $equityMovements + $incomeStatement['netIncome'], 2);

        return [
            'company' => $company,
            'from' => $from,
            'to' => $to,
            'balanceSheet' => [
                'assets' => ['accounts' => $assets, 'total' => $totalAssets],
                'liabilities' => ['accounts' => $liabilities, 'total' => $totalLiabilities],
                'equity' => ['accounts' => $equityAccounts, 'accountTotal' => $equityAccountTotal],
                'currentYearResult' => $currentYearResult,
                'totalAssets' => $totalAssets,
                'totalLiabilities' => $totalLiabilities,
                'totalEquity' => $totalEquity,
                'difference' => round($totalAssets - $totalLiabilities - $totalEquity, 2),
            ],
            'incomeStatement' => $incomeStatement,
            'cashFlow' => [
                'accounts' => $cashAccounts,
                'opening' => $openingCash,
                'operating' => $operatingFlow,
                'investing' => $investingFlow,
                'financing' => $financingFlow,
                'netChange' => $netCashChange,
                'closing' => $closingCash,
                'reconciliationDifference' => round($closingCash - $openingCash - $netCashChange, 2),
            ],
            'changesEquity' => [
                'accounts' => $equityAccounts,
                'openingAccountTotal' => $openingEquityAccounts,
                'openingAccumulatedResult' => $openingAccumulatedResult,
                'opening' => $openingEquity,
                'accountMovements' => $equityMovements,
                'periodResult' => $incomeStatement['netIncome'],
                'closing' => $closingEquity,
            ],
        ];
    }

    private function ledgerQuery(int $companyId): Builder
    {
        return DB::table('accounting_voucher_lines as lines')
            ->join('accounting_vouchers as vouchers', 'vouchers.id', '=', 'lines.accounting_voucher_id')
            ->join('chart_of_accounts as accounts', 'accounts.id', '=', 'lines.chart_of_account_id')
            ->where('lines.company_id', $companyId)
            ->where('vouchers.company_id', $companyId)
            ->where('accounts.company_id', $companyId)
            ->whereNull('vouchers.deleted_at');
    }

    private function cashFlowsByVoucher(int $companyId, string $from, string $to): Collection
    {
        return $this->ledgerQuery($companyId)
            ->where('accounts.allows_posting', true)
            ->whereIn('accounts.class', [1, 2, 3, 4, 5, 6, 7])
            ->whereBetween('vouchers.voucher_date', [$from, $to])
            ->select('vouchers.id')
            ->selectRaw("COALESCE(SUM(CASE WHEN accounts.class = 1 AND accounts.code LIKE '11%' THEN lines.debit - lines.credit ELSE 0 END), 0) as cash_change")
            ->selectRaw('COALESCE(SUM(CASE WHEN accounts.class IN (2, 3) THEN lines.credit - lines.debit ELSE 0 END), 0) as financing')
            ->selectRaw("COALESCE(SUM(CASE WHEN accounts.class = 1 AND accounts.code NOT LIKE '11%' THEN lines.credit - lines.debit ELSE 0 END), 0) as investing")
            ->groupBy('vouchers.id')
            ->get();
    }

    /**
     * @param  Collection<int, array{code: string, name: string, class: int, opening: float, period: float, ytd: float, closing: float}>  $accounts
     * @param  array<int, int>  $classes
     * @return array<int, array{code: string, name: string, class: int, opening: float, period: float, ytd: float, closing: float}>
     */
    private function accountsByClass(Collection $accounts, array $classes): array
    {
        return $accounts
            ->filter(fn (array $account): bool => in_array($account['class'], $classes, true))
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array<string, int|float|string>>  $accounts
     */
    private function total(array $accounts, string $column): float
    {
        return round(array_sum(array_column($accounts, $column)), 2);
    }

    private function signedBalance(int $class, float $debit, float $credit): float
    {
        return round(in_array($class, [1, 5, 6, 7], true) ? $debit - $credit : $credit - $debit, 2);
    }
}
