<?php

namespace Tests\Feature;

use App\Models\AccountingVoucher;
use App\Models\AccountingVoucherLine;
use App\Models\ChartOfAccount;
use App\Models\Company;
use App\Models\User;
use App\Support\SpreadsheetReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinancialStatementsReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('reports.financial-statements.index'))
            ->assertRedirect(route('login'));
    }

    public function test_it_generates_four_statements_from_company_scoped_accounting_vouchers(): void
    {
        $company = $this->authenticateWithCompany();
        $this->createVoucher($company, '2026-08-31', [
            ['1105', 'Caja', 1, 'debit', 1000, 0],
            ['3105', 'Capital', 3, 'credit', 0, 1000],
        ]);
        $this->createVoucher($company, '2026-09-05', [
            ['1105', 'Caja', 1, 'debit', 500, 0],
            ['4135', 'Ingresos', 4, 'credit', 0, 500],
        ]);
        $this->createVoucher($company, '2026-09-10', [
            ['5105', 'Gastos', 5, 'debit', 100, 0],
            ['1105', 'Caja', 1, 'debit', 0, 100],
        ]);
        $this->createVoucher($company, '2026-09-12', [
            ['6135', 'Costo de ventas', 6, 'debit', 150, 0],
            ['1105', 'Caja', 1, 'debit', 0, 150],
        ]);
        $this->createVoucher($company, '2026-09-15', [
            ['1105', 'Caja', 1, 'debit', 200, 0],
            ['2205', 'Proveedores', 2, 'credit', 0, 200],
        ]);

        $otherCompany = Company::create(['name' => 'Empresa ajena', 'active' => true]);
        $this->createVoucher($otherCompany, '2026-09-20', [
            ['1105', 'Caja ajena', 1, 'debit', 999999, 0],
            ['3105', 'Capital ajeno', 3, 'credit', 0, 999999],
        ]);

        $this->get(route('reports.financial-statements.index', [
            'from' => '2026-09-01',
            'to' => '2026-09-30',
        ]))
            ->assertOk()
            ->assertSeeText($company->name)
            ->assertSeeText('Estado de situación financiera')
            ->assertSeeText('Estado de resultados')
            ->assertSeeText('Estado de flujo de efectivo')
            ->assertSeeText('Estado de cambios en el patrimonio')
            ->assertSeeText('1.450,00')
            ->assertSeeText('1.250,00')
            ->assertSeeText('250,00')
            ->assertSeeText('200,00')
            ->assertDontSeeText('Empresa ajena')
            ->assertDontSeeText('999.999,00')
            ->assertViewHas('report', static fn (array $report): bool => $report['balanceSheet']['totalAssets'] === 1450.0
                && $report['balanceSheet']['totalLiabilities'] === 200.0
                && $report['balanceSheet']['totalEquity'] === 1250.0
                && $report['balanceSheet']['difference'] === 0.0
                && $report['incomeStatement']['netIncome'] === 250.0
                && $report['cashFlow']['opening'] === 1000.0
                && $report['cashFlow']['operating'] === 250.0
                && $report['cashFlow']['investing'] === 0.0
                && $report['cashFlow']['financing'] === 200.0
                && $report['cashFlow']['netChange'] === 450.0
                && $report['cashFlow']['closing'] === 1450.0
                && $report['cashFlow']['reconciliationDifference'] === 0.0
                && $report['changesEquity']['opening'] === 1000.0
                && $report['changesEquity']['periodResult'] === 250.0
                && $report['changesEquity']['closing'] === 1250.0);
    }

    public function test_it_downloads_an_excel_workbook_and_a_pdf_document(): void
    {
        $company = $this->authenticateWithCompany();
        $this->createVoucher($company, '2026-09-05', [
            ['1105', 'Caja', 1, 'debit', 100, 0],
            ['3105', 'Capital', 3, 'credit', 0, 100],
        ]);
        $filters = ['from' => '2026-09-01', 'to' => '2026-09-30'];

        $excelResponse = $this->get(route('reports.financial-statements.excel', $filters));
        $excelResponse
            ->assertDownload('estados-financieros-2026-09-01-2026-09-30.xlsx')
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $excelPath = $excelResponse->baseResponse->getFile()->getPathname();

        try {
            $spreadsheetRows = SpreadsheetReader::rows($excelPath, 'xlsx');
            $spreadsheetCells = array_merge(...$spreadsheetRows);

            $this->assertContains('ESTADOS FINANCIEROS', $spreadsheetCells);
            $this->assertContains('ESTADO DE SITUACIÓN FINANCIERA', $spreadsheetCells);
            $this->assertContains('ESTADO DE RESULTADOS', $spreadsheetCells);
            $this->assertContains('ESTADO DE FLUJO DE EFECTIVO', $spreadsheetCells);
            $this->assertContains('ESTADO DE CAMBIOS EN EL PATRIMONIO', $spreadsheetCells);
        } finally {
            if (is_file($excelPath)) {
                unlink($excelPath);
            }
        }

        $pdfResponse = $this->get(route('reports.financial-statements.pdf', $filters));
        $pdfResponse
            ->assertDownload('estados-financieros-2026-09-01-2026-09-30.pdf')
            ->assertHeader('Content-Type', 'application/pdf');

        $this->assertSame('%PDF-', substr($pdfResponse->getContent(), 0, 5));
    }

    public function test_non_cash_voucher_movements_are_excluded_from_cash_flow_categories(): void
    {
        $company = $this->authenticateWithCompany();
        $this->createVoucher($company, '2026-08-31', [
            ['1105', 'Caja', 1, 'debit', 1000, 0],
            ['3105', 'Capital', 3, 'credit', 0, 1000],
        ]);
        $this->createVoucher($company, '2026-09-10', [
            ['3105', 'Capital', 3, 'credit', 0, 50],
            ['2205', 'Proveedores', 2, 'debit', 50, 0],
        ]);

        $this->get(route('reports.financial-statements.index', [
            'from' => '2026-09-01',
            'to' => '2026-09-30',
        ]))
            ->assertOk()
            ->assertViewHas('report', static fn (array $report): bool => $report['cashFlow']['operating'] === 0.0
                && $report['cashFlow']['investing'] === 0.0
                && $report['cashFlow']['financing'] === 0.0
                && $report['cashFlow']['netChange'] === 0.0);
    }

    public function test_it_rejects_an_end_date_before_the_start_date(): void
    {
        $this->authenticateWithCompany();

        $this->followingRedirects()
            ->from(route('reports.financial-statements.index'))
            ->get(route('reports.financial-statements.index', [
                'from' => '2026-09-30',
                'to' => '2026-09-01',
            ]))
            ->assertOk()
            ->assertSeeText('La fecha final debe ser igual o posterior a la fecha inicial.');
    }

    private function authenticateWithCompany(): Company
    {
        $company = Company::factory()->create();
        $user = User::factory()->create();
        $user->companies()->attach($company->id, ['role' => 'admin']);
        $this->actingAs($user)->withSession(['company_id' => $company->id]);

        return $company;
    }

    /**
     * @param  array<int, array{0: string, 1: string, 2: int, 3: string, 4: int, 5: int}>  $lines
     */
    private function createVoucher(Company $company, string $date, array $lines): void
    {
        $voucher = AccountingVoucher::create([
            'company_id' => $company->id,
            'voucher_type' => 'ajuste_contable',
            'consecutive' => 'AJ-'.$company->id.'-'.$date,
            'voucher_date' => $date,
            'total_debit' => array_sum(array_column($lines, 4)),
            'total_credit' => array_sum(array_column($lines, 5)),
        ]);

        foreach ($lines as [$code, $name, $class, $nature, $debit, $credit]) {
            $account = ChartOfAccount::firstOrCreate(
                ['company_id' => $company->id, 'code' => $code],
                [
                    'name' => $name,
                    'class' => $class,
                    'nature' => $nature,
                    'allows_posting' => true,
                    'active' => true,
                ],
            );

            AccountingVoucherLine::create([
                'company_id' => $company->id,
                'accounting_voucher_id' => $voucher->id,
                'chart_of_account_id' => $account->id,
                'detail' => $name,
                'debit' => $debit,
                'credit' => $credit,
            ]);
        }
    }
}
