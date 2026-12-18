<?php

namespace Tests\Feature;

use App\Models\AccountingVoucher;
use App\Models\ChartOfAccount;
use App\Models\Company;
use App\Models\OpeningBalanceInvoice;
use App\Models\PaymentMethod;
use App\Models\Sale;
use App\Models\ThirdParty;
use App\Models\User;
use App\Services\FinancialReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinancialReportControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('reports.financial.show', 'sales'))->assertRedirect(route('login'));
    }

    public function test_unknown_report_returns_not_found(): void
    {
        $this->authenticateWithCompany();

        $this->get(route('reports.financial.show', 'nope'))->assertNotFound();
    }

    public function test_reports_index_lists_every_financial_report(): void
    {
        $this->authenticateWithCompany();

        $response = $this->get(route('reports.index'))->assertOk();
        foreach (['Movimiento auxiliar por cuenta contable', 'Libro diario', 'Balance general', 'Cartera vencida de clientes', 'Informe de consecutivos'] as $label) {
            $response->assertSee($label, false);
        }
    }

    public function test_auxiliary_report_shows_opening_balance_and_running_balance(): void
    {
        $company = $this->authenticateWithCompany();
        $cash = $this->account($company, '110505', 'Caja general', '1', 'debito');
        $income = $this->account($company, '413595', 'Ingresos', '4', 'credito');
        $this->voucher($company, 'RC-1', '2026-01-10', 'Cliente Uno', [[$cash, 1000, 0], [$income, 0, 1000]]);
        $this->voucher($company, 'RC-2', '2026-02-10', 'Cliente Uno', [[$cash, 400, 0], [$income, 0, 400]]);

        $this->get(route('reports.financial.show', ['report' => 'auxiliary_account', 'from' => '2026-02-01', 'to' => '2026-02-28', 'account_from' => '110505']))
            ->assertOk()
            ->assertSeeText('Saldo anterior')
            ->assertSeeText('1.000,00')
            ->assertSeeText('1.400,00')
            ->assertSeeText('RC-2')
            ->assertDontSeeText('RC-1')
            ->assertDontSeeText('413595');
    }

    public function test_auxiliary_by_third_party_filters_the_third_party(): void
    {
        $company = $this->authenticateWithCompany();
        $cash = $this->account($company, '110505', 'Caja general', '1', 'debito');
        $income = $this->account($company, '413595', 'Ingresos', '4', 'credito');
        $this->voucher($company, 'RC-1', '2026-02-10', 'Cliente Uno', [[$cash, 500, 0], [$income, 0, 500]]);
        $this->voucher($company, 'RC-2', '2026-02-11', 'Cliente Dos', [[$cash, 700, 0], [$income, 0, 700]]);

        $this->get(route('reports.financial.show', ['report' => 'auxiliary_third_party', 'from' => '2026-02-01', 'to' => '2026-02-28', 'third_party' => 'Cliente Dos']))
            ->assertOk()
            ->assertSeeText('RC-2')
            ->assertDontSeeText('RC-1');
    }

    public function test_reports_never_include_another_companys_vouchers(): void
    {
        $company = $this->authenticateWithCompany();
        $other = Company::factory()->create();
        $cash = $this->account($company, '110505', 'Caja general', '1', 'debito');
        $income = $this->account($company, '413595', 'Ingresos', '4', 'credito');
        $otherCash = $this->account($other, '110505', 'Caja ajena', '1', 'debito');
        $otherIncome = $this->account($other, '413595', 'Ingresos ajenos', '4', 'credito');
        $this->voucher($company, 'RC-PROPIO', '2026-02-10', 'Tercero', [[$cash, 100, 0], [$income, 0, 100]]);
        $this->voucher($other, 'RC-AJENO', '2026-02-10', 'Tercero', [[$otherCash, 900, 0], [$otherIncome, 0, 900]]);

        $this->get(route('reports.financial.show', ['report' => 'journal', 'from' => '2026-02-01', 'to' => '2026-02-28']))
            ->assertOk()
            ->assertSeeText('RC-PROPIO')
            ->assertDontSeeText('RC-AJENO');
    }

    public function test_balance_sheet_balances_assets_against_liabilities_and_equity(): void
    {
        $company = $this->authenticateWithCompany();
        $bank = $this->account($company, '111005', 'Bancos', '1', 'debito');
        $capital = $this->account($company, '311505', 'Capital', '3', 'credito');
        $income = $this->account($company, '413595', 'Ingresos', '4', 'credito');
        $this->voucher($company, 'AJ-1', '2026-01-05', null, [[$bank, 1000, 0], [$capital, 0, 1000]]);
        $this->voucher($company, 'RC-1', '2026-01-15', null, [[$bank, 250, 0], [$income, 0, 250]]);

        $this->get(route('reports.financial.show', ['report' => 'balance_sheet', 'to' => '2026-01-31']))
            ->assertOk()
            ->assertSeeText('TOTAL ACTIVO')
            ->assertSeeText('1.250,00')
            ->assertSeeText('Diferencia (Activo - Pasivo - Patrimonio)')
            ->assertSeeText('0,00');
    }

    public function test_consecutives_report_lists_missing_numbers(): void
    {
        $company = $this->authenticateWithCompany();
        $cash = $this->account($company, '110505', 'Caja general', '1', 'debito');
        $income = $this->account($company, '413595', 'Ingresos', '4', 'credito');
        foreach (['RC-1', 'RC-2', 'RC-4'] as $consecutive) {
            $this->voucher($company, $consecutive, '2026-02-10', null, [[$cash, 10, 0], [$income, 0, 10]]);
        }

        $this->get(route('reports.financial.show', ['report' => 'consecutives', 'from' => '2026-02-01', 'to' => '2026-02-28']))
            ->assertOk()
            ->assertSeeText('RC-1')
            ->assertSeeText('RC-4')
            ->assertSeeText('RC-3');
    }

    public function test_overdue_receivables_only_lists_documents_past_their_due_date(): void
    {
        $company = $this->authenticateWithCompany();
        Sale::create(['company_id' => $company->id, 'invoice_number' => 'FV-VIEJA', 'customer_name' => 'Cliente moroso', 'sale_date' => '2026-01-01', 'subtotal' => 1000, 'iva_total' => 0, 'total' => 1000]);
        Sale::create(['company_id' => $company->id, 'invoice_number' => 'FV-RECIENTE', 'customer_name' => 'Cliente al dia', 'sale_date' => '2026-03-20', 'subtotal' => 500, 'iva_total' => 0, 'total' => 500]);
        OpeningBalanceInvoice::create([
            'company_id' => $company->id, 'invoice_type' => 'cliente', 'third_party_name' => 'Saldo inicial SAS', 'third_party_document' => '900',
            'invoice_number' => 'SI-1', 'invoice_date' => '2025-12-01', 'due_date' => '2025-12-31', 'opening_balance' => 300,
        ]);

        $this->get(route('reports.financial.show', ['report' => 'overdue_receivables', 'to' => '2026-03-31', 'credit_days' => 30]))
            ->assertOk()
            ->assertSeeText('FV-VIEJA')
            ->assertSeeText('SI-1')
            ->assertDontSeeText('FV-RECIENTE');
    }

    public function test_excel_download_returns_a_spreadsheet_file(): void
    {
        $company = $this->authenticateWithCompany();
        Sale::create(['company_id' => $company->id, 'invoice_number' => 'FV-1', 'customer_name' => 'Cliente', 'sale_date' => '2026-03-01', 'subtotal' => 1000, 'iva_total' => 190, 'total' => 1190]);

        $response = $this->get(route('reports.financial.excel', ['report' => 'sales', 'from' => '2026-03-01', 'to' => '2026-03-31']));

        $response->assertOk()
            ->assertDownload();
        $this->assertStringContainsString('.xlsx', $response->headers->get('content-disposition'));
        $this->assertStringStartsWith('PK', file_get_contents($response->baseResponse->getFile()->getPathname()));
    }

    public function test_exogenous_income_report_totals_income_by_third_party(): void
    {
        $company = $this->authenticateWithCompany();
        $cash = $this->account($company, '110505', 'Caja general', '1', 'debito');
        $income = $this->account($company, '413595', 'Ingresos', '4', 'credito');
        ThirdParty::create(['company_id' => $company->id, 'name' => 'Cliente Uno', 'document' => '900123', 'is_customer' => true]);
        $this->voucher($company, 'RC-1', '2026-03-10', 'Cliente Uno', [[$cash, 700, 0], [$income, 0, 700]]);
        $this->voucher($company, 'RC-2', '2026-03-11', 'Cliente Uno', [[$cash, 300, 0], [$income, 0, 300]]);

        $this->get(route('reports.financial.show', ['report' => 'exogenous_1007', 'from' => '2026-03-01', 'to' => '2026-03-31']))
            ->assertOk()
            ->assertSeeText('900123')
            ->assertSeeText('Cliente Uno')
            ->assertSeeText('1.000,00');
    }

    public function test_withholdings_report_only_lists_withholding_accounts(): void
    {
        $company = $this->authenticateWithCompany();
        $withholding = $this->account($company, '236540', 'Retención compras', '2', 'credito');
        $expense = $this->account($company, '513505', 'Arrendamientos', '5', 'debito');
        $this->voucher($company, 'EG-1', '2026-03-10', 'Proveedor Uno', [[$expense, 1000, 0], [$withholding, 0, 40]]);

        $this->get(route('reports.financial.show', ['report' => 'withholdings', 'from' => '2026-03-01', 'to' => '2026-03-31']))
            ->assertOk()
            ->assertSeeText('236540 - Retención compras')
            ->assertDontSeeText('513505');
    }

    public function test_general_ledger_carries_the_closing_balance_forward(): void
    {
        $company = $this->authenticateWithCompany();
        $cash = $this->account($company, '110505', 'Caja general', '1', 'debito');
        $income = $this->account($company, '413595', 'Ingresos', '4', 'credito');
        $this->voucher($company, 'RC-1', '2026-01-10', null, [[$cash, 1000, 0], [$income, 0, 1000]]);
        $this->voucher($company, 'RC-2', '2026-02-10', null, [[$cash, 500, 0], [$income, 0, 500]]);

        $this->get(route('reports.financial.show', ['report' => 'general_ledger', 'from' => '2026-01-01', 'to' => '2026-02-28', 'account_from' => '110505']))
            ->assertOk()
            ->assertSeeText('2026-01')
            ->assertSeeText('2026-02')
            ->assertSeeText('1.500,00');
    }

    public function test_every_report_renders_and_exports_with_data(): void
    {
        $company = $this->authenticateWithCompany();
        $cash = $this->account($company, '110505', 'Caja general', '1', 'debito');
        $income = $this->account($company, '413595', 'Ingresos', '4', 'credito');
        $this->voucher($company, 'RC-1', '2026-03-10', 'Cliente Uno', [[$cash, 100, 0], [$income, 0, 100]]);
        Sale::create(['company_id' => $company->id, 'invoice_number' => 'FV-1', 'customer_name' => 'Cliente Uno', 'sale_date' => '2026-03-01', 'subtotal' => 100, 'iva_total' => 19, 'total' => 119]);
        ThirdParty::create(['company_id' => $company->id, 'name' => 'Cliente Uno', 'document' => '123', 'is_customer' => true]);

        foreach (array_keys(FinancialReportService::REPORTS) as $key) {
            $filters = ['report' => $key, 'from' => '2026-03-01', 'to' => '2026-03-31'];

            $this->get(route('reports.financial.show', $filters))->assertOk();
            $this->get(route('reports.financial.excel', $filters))->assertOk()->assertDownload();
        }
    }

    public function test_cash_banks_module_exports_summary_and_movements(): void
    {
        $company = $this->authenticateWithCompany();
        $bank = $this->account($company, '111005', 'Bancos', '1', 'debito');
        $income = $this->account($company, '413595', 'Ingresos', '4', 'credito');
        $method = PaymentMethod::create(['company_id' => $company->id, 'name' => 'Bancolombia', 'chart_of_account_id' => $bank->id, 'is_editable' => true]);
        $this->voucher($company, 'RC-1', '2026-03-10', 'Cliente', [[$bank, 800, 0], [$income, 0, 800]]);
        $period = ['from' => '2026-03-01', 'to' => '2026-03-31'];

        $this->get(route('reports.cash-banks', $period + ['method' => $method->id]))
            ->assertOk()
            ->assertSeeText('Movimientos de banco: Bancolombia')
            ->assertSeeText('RC-1');
        $this->get(route('reports.cash-banks.excel', $period))->assertOk()->assertDownload();
        $this->get(route('reports.cash-banks.excel', $period + ['method' => $method->id]))->assertOk()->assertDownload();
    }

    public function test_invalid_date_range_is_rejected(): void
    {
        $this->authenticateWithCompany();

        $this->from(route('reports.index'))
            ->get(route('reports.financial.show', ['report' => 'sales', 'from' => '2026-03-31', 'to' => '2026-03-01']))
            ->assertSessionHasErrors('to');
    }

    private function account(Company $company, string $code, string $name, string $class, string $nature): ChartOfAccount
    {
        return ChartOfAccount::create([
            'company_id' => $company->id,
            'code' => $code,
            'name' => $name,
            'account_type' => 'activo',
            'class' => $class,
            'nature' => $nature,
            'allows_posting' => true,
        ]);
    }

    /**
     * @param  list<array{0: ChartOfAccount, 1: float|int, 2: float|int}>  $lines
     */
    private function voucher(Company $company, string $consecutive, string $date, ?string $thirdParty, array $lines): AccountingVoucher
    {
        $voucher = AccountingVoucher::create([
            'company_id' => $company->id,
            'consecutive' => $consecutive,
            'voucher_type' => 'recibo_caja',
            'voucher_date' => $date,
            'third_party' => $thirdParty,
            'total_debit' => collect($lines)->sum(1),
            'total_credit' => collect($lines)->sum(2),
        ]);

        foreach ($lines as [$account, $debit, $credit]) {
            $voucher->lines()->create(['company_id' => $company->id, 'chart_of_account_id' => $account->id, 'detail' => 'Movimiento', 'debit' => $debit, 'credit' => $credit]);
        }

        return $voucher;
    }

    private function authenticateWithCompany(): Company
    {
        $company = Company::factory()->create();
        $user = User::factory()->create();
        $user->companies()->attach($company->id, ['role' => 'admin']);
        $this->actingAs($user)->withSession(['company_id' => $company->id]);

        return $company;
    }
}
