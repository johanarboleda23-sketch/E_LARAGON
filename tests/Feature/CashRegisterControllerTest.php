<?php

namespace Tests\Feature;

use App\Models\AccountingPeriod;
use App\Models\AccountingVoucher;
use App\Models\CashRegisterExpense;
use App\Models\CashRegisterMovement;
use App\Models\CashRegisterSession;
use App\Models\ChartOfAccount;
use App\Models\Company;
use App\Models\DeliveryRoute;
use App\Models\DeliveryStop;
use App\Models\Item;
use App\Models\PaymentMethod;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleDetail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashRegisterControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('cash-register.index'))->assertRedirect(route('login'));
    }

    public function test_authenticated_user_can_view_the_cash_register_page(): void
    {
        $this->authenticateWithCompany();

        $this->get(route('cash-register.index'))
            ->assertOk()
            ->assertSeeText('Arqueo y control de caja')
            ->assertSeeText('Preparar')
            ->assertSeeText('Registrar')
            ->assertSeeText('Liquidar')
            ->assertSeeText('Cerrar')
            ->assertSeeText('Apertura de caja')
            ->assertSeeText('Abrir caja');
    }

    public function test_open_cash_register_page_displays_providers_with_pending_purchases(): void
    {
        $company = $this->authenticateWithCompany();
        $this->createPurchase($company, 'FC-CARTERA-001', 'Proveedor pendiente', 500);
        $paidPurchase = $this->createPurchase($company, 'FC-CARTERA-002', 'Proveedor al día', 200);
        $paidPurchase->payments()->create([
            'amount' => 199,
            'adjustment_total' => 1,
            'payment_date' => now()->toDateString(),
            'method' => '1105',
        ]);
        $this->openSession(1000);

        $this->get(route('cash-register.index'))
            ->assertOk()
            ->assertSeeText('Cartera de proveedores')
            ->assertSeeText('Proveedor pendiente')
            ->assertDontSeeText('Proveedor al día')
            ->assertSeeText('Abonar una factura de compra');
    }

    public function test_supplier_invoice_lookup_returns_only_unpaid_invoices_for_the_current_company(): void
    {
        $company = $this->authenticateWithCompany();
        $this->openSession(1000);
        $purchase = $this->createPurchase($company, 'FC-PENDIENTE-001', 'Proveedor cartera', 500);
        $purchase->payments()->create([
            'amount' => 150,
            'payment_date' => now()->toDateString(),
            'method' => '1105',
        ]);
        $paidPurchase = $this->createPurchase($company, 'FC-PAGADA-001', 'Proveedor cartera', 200);
        $paidPurchase->payments()->create([
            'amount' => 200,
            'payment_date' => now()->toDateString(),
            'method' => '1105',
        ]);
        $otherCompany = Company::factory()->create();
        $this->createPurchase($otherCompany, 'FC-AJENA-001', 'Proveedor cartera', 800);

        $this->getJson(route('cash-register.supplier-invoices', ['provider' => 'Proveedor cartera']))
            ->assertOk()
            ->assertJsonCount(1, 'invoices')
            ->assertJsonPath('invoices.0.invoice_number', 'FC-PENDIENTE-001')
            ->assertJsonPath('invoices.0.balance_due', 350);
    }

    public function test_cash_supplier_payment_applies_to_the_purchase_and_decreases_expected_cash(): void
    {
        $company = $this->authenticateWithCompany();
        $this->createAccount('1105', 'Caja', $company);
        $this->createAccount('2205', 'Proveedores', $company);
        $purchase = $this->createPurchase($company, 'FC-ABONO-001', 'Proveedor pago', 900);
        $session = $this->openSession(1500);

        $this->post(route('cash-register.supplier-payments.store', $session), [
            'purchase_id' => $purchase->id,
            'amount' => 250,
            'payment_method' => '1105',
        ])->assertRedirect();

        $this->assertSame(250.0, $purchase->fresh()->paidAmount());
        $this->assertSame(650.0, $purchase->fresh()->balanceDue(900));
        $this->assertDatabaseHas('payments', [
            'payable_type' => Purchase::class,
            'payable_id' => $purchase->id,
            'amount' => 250,
        ]);
        $movement = CashRegisterMovement::query()->where('cash_register_session_id', $session->id)->firstOrFail();
        $this->assertSame('supplier_payment', $movement->movement_type);
        $this->assertSame('cash', $movement->payment_method);
        $voucher = AccountingVoucher::query()->findOrFail($movement->accounting_voucher_id);
        $this->assertSame('egreso', $voucher->voucher_type);
        $this->assertSame(250.0, (float) $voucher->total_debit);
        $this->assertSame(250.0, (float) $voucher->total_credit);
        $this->get(route('cash-register.index'))
            ->assertOk()
            ->assertSeeText('Comprobante de caja · '.$voucher->consecutive);
        $this->assertSame(1250.0, (float) $session->fresh()->expected_cash);

        $this->post(route('cash-register.open'), [
            'fund_type' => 'menor',
            'opening_balance' => 700,
        ])->assertRedirect();
        $otherSession = CashRegisterSession::query()->where('fund_type', 'menor')->firstOrFail();
        $otherSession->recalculateExpectedCash();
        $otherSession->save();
        $this->assertSame(700.0, (float) $otherSession->fresh()->expected_cash);
    }

    public function test_bank_supplier_payment_does_not_reduce_expected_cash(): void
    {
        $company = $this->authenticateWithCompany();
        $this->createAccount('1120', 'Banco', $company);
        $this->createAccount('2205', 'Proveedores', $company);
        $purchase = $this->createPurchase($company, 'FC-BANCO-001', 'Proveedor banco', 600);
        $session = $this->openSession(1000);

        $this->post(route('cash-register.supplier-payments.store', $session), [
            'purchase_id' => $purchase->id,
            'amount' => 200,
            'payment_method' => '1120',
        ])->assertRedirect();

        $movement = CashRegisterMovement::query()->where('cash_register_session_id', $session->id)->firstOrFail();
        $this->assertSame('bank', $movement->payment_method);
        $this->assertSame(200.0, $purchase->fresh()->paidAmount());
        $this->assertSame(1000.0, (float) $session->fresh()->expected_cash);
        $this->assertSame(0.0, (float) $session->fresh()->cash_out);
    }

    public function test_daily_sales_import_registers_cash_once_and_updates_expected_cash(): void
    {
        $company = $this->authenticateWithCompany();
        $cashAccount = $this->createAccount('1105', 'Caja', $company);
        $this->createAccount('1305', 'Clientes', $company);
        $paymentMethod = $this->createPaymentMethod($company, 'Efectivo', $cashAccount, true);
        $sale = $this->createSale('POS-DIA-001', 250);
        $sale->update(['payment_method_id' => $paymentMethod->id]);
        $session = $this->openSession(1000);
        $otherCompany = Company::factory()->create();
        $otherSale = $this->createSaleForCompany($otherCompany, 'FACT-AJENA-001', 900);

        $payload = ['sale_date' => now()->toDateString()];
        $this->post(route('cash-register.daily-sales.import', $session), $payload)
            ->assertRedirect()
            ->assertSessionHas('success');

        $movement = CashRegisterMovement::query()->where('sale_id', $sale->id)->firstOrFail();
        $this->assertSame('daily_sale', $movement->movement_type);
        $this->assertSame('cash', $movement->payment_method);
        $this->assertSame(250.0, (float) $movement->amount);
        $this->assertDatabaseHas('payments', [
            'payable_type' => Sale::class,
            'payable_id' => $sale->id,
            'amount' => 250,
            'method' => '1105',
        ]);
        $this->assertDatabaseCount('accounting_vouchers', 1);
        $this->assertSame(1250.0, (float) $session->fresh()->expected_cash);
        $this->assertDatabaseMissing('cash_register_movements', ['sale_id' => $otherSale->id]);

        $this->post(route('cash-register.daily-sales.import', $session), $payload)
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('accounting_vouchers', 1);
        $this->assertDatabaseCount('cash_register_movements', 1);
        $this->assertSame(1250.0, (float) $session->fresh()->expected_cash);
        $this->get(route('cash-register.index'))
            ->assertOk()
            ->assertSeeText('POS-DIA-001')
            ->assertSeeText('Efectivo');
    }

    public function test_daily_sale_can_be_removed_from_and_restored_to_the_open_cash_session(): void
    {
        $company = $this->authenticateWithCompany();
        $cashAccount = $this->createAccount('1105', 'Caja', $company);
        $this->createAccount('1305', 'Clientes', $company);
        $paymentMethod = $this->createPaymentMethod($company, 'Efectivo', $cashAccount, true);
        $sale = $this->createSale('POS-TOGGLE-001', 250);
        $sale->update(['payment_method_id' => $paymentMethod->id]);
        $session = $this->openSession(1000);
        $payload = ['sale_date' => now()->toDateString()];

        $this->post(route('cash-register.daily-sales.import', $session), $payload)->assertRedirect();
        $movement = CashRegisterMovement::query()->where('sale_id', $sale->id)->firstOrFail();
        $this->assertSame(1250.0, (float) $session->fresh()->expected_cash);

        $this->patch(route('cash-register.daily-sales.include', [$session, $movement]), ['included' => 0])->assertRedirect();
        $this->assertFalse($movement->fresh()->is_included);
        $this->assertSame(1000.0, (float) $session->fresh()->expected_cash);
        $this->get(route('cash-register.index'))->assertOk()->assertSeeText('Facturas quitadas del arqueo')->assertSeeText('POS-TOGGLE-001');

        $this->post(route('cash-register.daily-sales.import', $session), $payload)->assertRedirect();
        $this->assertDatabaseCount('cash_register_movements', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertSame(1000.0, (float) $session->fresh()->expected_cash);

        $this->patch(route('cash-register.daily-sales.include', [$session, $movement]), ['included' => 1])->assertRedirect();
        $this->assertTrue($movement->fresh()->is_included);
        $this->assertSame(1250.0, (float) $session->fresh()->expected_cash);
    }

    public function test_daily_sales_import_keeps_bank_and_credit_sales_out_of_expected_cash(): void
    {
        $company = $this->authenticateWithCompany();
        $bankAccount = $this->createAccount('1120', 'Banco', $company);
        $this->createAccount('1305', 'Clientes', $company);
        $bankMethod = $this->createPaymentMethod($company, 'Transferencia bancaria', $bankAccount);
        $creditMethod = $this->createPaymentMethod($company, 'Crédito');
        $bankSale = $this->createSale('FACT-BANCO-001', 300);
        $bankSale->update(['payment_method_id' => $bankMethod->id]);
        $creditSale = $this->createSale('FACT-CREDITO-001', 500);
        $creditSale->update(['payment_method_id' => $creditMethod->id]);
        $session = $this->openSession(800);

        $this->post(route('cash-register.daily-sales.import', $session), [
            'sale_date' => now()->toDateString(),
        ])->assertRedirect();

        $bankMovement = CashRegisterMovement::query()->where('sale_id', $bankSale->id)->firstOrFail();
        $creditMovement = CashRegisterMovement::query()->where('sale_id', $creditSale->id)->firstOrFail();
        $this->assertSame('bank', $bankMovement->payment_method);
        $this->assertSame('credit', $creditMovement->payment_method);
        $this->assertSame(800.0, (float) $session->fresh()->expected_cash);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('accounting_vouchers', 1);
    }

    public function test_daily_invoice_details_show_each_payment_method_and_remaining_credit_balance(): void
    {
        $company = $this->authenticateWithCompany();
        $cashAccount = $this->createAccount('1105', 'Caja', $company);
        $bankAccount = $this->createAccount('111005', 'Banco Davivienda', $company);
        $this->createAccount('1305', 'Clientes', $company);
        $cashMethod = $this->createPaymentMethod($company, 'Efectivo', $cashAccount, true);
        $bankMethod = $this->createPaymentMethod($company, 'Davivienda empresarial', $bankAccount);
        $sale = $this->createSale('FACT-PAGOS-MIXTOS', 300);
        $sale->update(['payment_method_id' => $cashMethod->id]);
        $sale->payments()->createMany([
            [
                'amount' => 100,
                'payment_date' => now()->toDateString(),
                'payment_method_id' => $cashMethod->id,
                'method' => '1105',
            ],
            [
                'amount' => 100,
                'payment_date' => now()->toDateString(),
                'payment_method_id' => $bankMethod->id,
                'method' => '111005',
            ],
        ]);
        $session = $this->openSession(500);

        $this->post(route('cash-register.daily-sales.import', $session), [
            'sale_date' => now()->toDateString(),
        ])->assertRedirect();

        $this->assertSame(600.0, (float) $session->fresh()->expected_cash);
        $this->assertDatabaseHas('cash_register_movements', [
            'sale_id' => $sale->id,
            'payment_method_id' => $cashMethod->id,
            'payment_method' => 'cash',
            'amount' => 100,
        ]);
        $this->assertDatabaseHas('cash_register_movements', [
            'sale_id' => $sale->id,
            'payment_method_id' => $bankMethod->id,
            'payment_method' => 'bank',
            'amount' => 100,
        ]);
        $this->get(route('cash-register.index'))
            ->assertSeeText('FACT-PAGOS-MIXTOS')
            ->assertSeeText('Pagos registrados')
            ->assertSeeText('Efectivo')
            ->assertSeeText('Davivienda empresarial')
            ->assertSeeText('Saldo a crédito: $100.00');
    }

    public function test_daily_sales_import_rejects_dates_before_the_open_session(): void
    {
        $this->authenticateWithCompany();
        $session = $this->openSession(800);

        $this->post(route('cash-register.daily-sales.import', $session), [
            'sale_date' => now()->subDay()->toDateString(),
        ])->assertUnprocessable();

        $this->assertDatabaseCount('cash_register_movements', 0);
        $this->assertSame(800.0, (float) $session->fresh()->opening_balance);
    }

    public function test_daily_sales_import_rejects_a_closed_session(): void
    {
        $this->authenticateWithCompany();
        $session = $this->openSession(800);
        $session->update(['status' => 'closed', 'closed_at' => now()]);

        $this->post(route('cash-register.daily-sales.import', $session), [
            'sale_date' => now()->toDateString(),
        ])->assertUnprocessable();

        $this->assertDatabaseCount('cash_register_movements', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_daily_sales_import_rolls_back_if_cash_posting_accounts_are_missing(): void
    {
        $company = $this->authenticateWithCompany();
        $paymentMethod = $this->createPaymentMethod($company, 'Efectivo', isCash: true);
        $sale = $this->createSale('FACT-SIN-CUENTAS-001', 250);
        $sale->update(['payment_method_id' => $paymentMethod->id]);
        $session = $this->openSession(800);

        $this->post(route('cash-register.daily-sales.import', $session), [
            'sale_date' => now()->toDateString(),
        ])->assertUnprocessable();

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('accounting_vouchers', 0);
        $this->assertDatabaseCount('cash_register_movements', 0);
    }

    public function test_supplier_payment_cannot_exceed_the_invoice_balance(): void
    {
        $company = $this->authenticateWithCompany();
        $purchase = $this->createPurchase($company, 'FC-SALDO-001', 'Proveedor saldo', 500);
        $session = $this->openSession(1000);
        $session->recalculateExpectedCash();
        $session->save();

        $this->post(route('cash-register.supplier-payments.store', $session), [
            'purchase_id' => $purchase->id,
            'amount' => 501,
            'payment_method' => '1105',
        ])->assertStatus(422);

        $this->assertSame(0.0, $purchase->fresh()->paidAmount());
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('accounting_vouchers', 0);
        $this->assertDatabaseCount('cash_register_movements', 0);
        $this->assertSame(1000.0, (float) $session->fresh()->expected_cash);
    }

    public function test_supplier_payment_rolls_back_when_required_accounting_accounts_are_missing(): void
    {
        $company = $this->authenticateWithCompany();
        $purchase = $this->createPurchase($company, 'FC-CUENTAS-001', 'Proveedor sin cuentas', 500);
        $session = $this->openSession(1000);

        $this->post(route('cash-register.supplier-payments.store', $session), [
            'purchase_id' => $purchase->id,
            'amount' => 100,
            'payment_method' => '1105',
        ])->assertStatus(422);

        $this->assertSame(0.0, $purchase->fresh()->paidAmount());
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('accounting_vouchers', 0);
        $this->assertDatabaseCount('cash_register_movements', 0);
    }

    public function test_supplier_payment_cannot_use_another_companys_purchase(): void
    {
        $this->authenticateWithCompany();
        $otherCompany = Company::factory()->create();
        $purchase = $this->createPurchase($otherCompany, 'FC-AJENA-002', 'Proveedor ajeno', 500);
        $session = $this->openSession(1000);

        $this->post(route('cash-register.supplier-payments.store', $session), [
            'purchase_id' => $purchase->id,
            'amount' => 100,
            'payment_method' => '1105',
        ])->assertNotFound();

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('cash_register_movements', 0);
    }

    public function test_a_session_can_be_opened_and_cannot_be_opened_twice(): void
    {
        $this->authenticateWithCompany();

        $this->post(route('cash-register.open'), [
            'fund_type' => 'general',
            'opening_balance' => 100000,
        ])->assertRedirect();

        $this->assertDatabaseHas('cash_register_sessions', ['fund_type' => 'general', 'status' => 'open']);

        $this->post(route('cash-register.open'), [
            'fund_type' => 'general',
            'opening_balance' => 50000,
        ])->assertStatus(422);

        $this->assertDatabaseCount('cash_register_sessions', 1);
    }

    public function test_closing_computes_expected_cash_from_cash_receipts_and_expenses(): void
    {
        $company = $this->authenticateWithCompany();

        $this->post(route('cash-register.open'), [
            'fund_type' => 'general',
            'opening_balance' => 100000,
        ])->assertRedirect();
        $session = CashRegisterSession::where('status', 'open')->firstOrFail();

        AccountingVoucher::create([
            'company_id' => $company->id,
            'consecutive' => 'RC-1',
            'voucher_type' => 'recibo_caja',
            'voucher_date' => now()->toDateString(),
            'description' => 'Recibo de caja',
            'total_debit' => 50000,
            'total_credit' => 50000,
        ]);
        AccountingVoucher::create([
            'company_id' => $company->id,
            'consecutive' => 'EG-1',
            'voucher_type' => 'egreso',
            'voucher_date' => now()->toDateString(),
            'description' => 'Egreso',
            'total_debit' => 20000,
            'total_credit' => 20000,
        ]);

        // Esperado = 100,000 + 50,000 - 20,000 = 130,000
        $this->post(route('cash-register.close', $session), [
            'counted_cash' => 130000,
        ])->assertRedirect();

        $session->refresh();
        $this->assertSame('closed', $session->status);
        $this->assertSame(130000.0, (float) $session->expected_cash);
        $this->assertSame(0.0, (float) $session->difference);
    }

    public function test_a_shortage_is_recorded_as_a_negative_difference(): void
    {
        $company = $this->authenticateWithCompany();
        $cashAccount = $this->createAccount('1105', 'Caja', $company);
        $shortageAccount = $this->createAccount('5195', 'Gastos diversos', $company);

        $this->post(route('cash-register.open'), [
            'fund_type' => 'menor',
            'opening_balance' => 50000,
        ])->assertRedirect();
        $session = CashRegisterSession::where('status', 'open')->firstOrFail();

        $this->post(route('cash-register.close', $session), [
            'counted_cash' => 45000,
        ])->assertRedirect();

        $this->assertSame(-5000.0, (float) $session->fresh()->difference);
        $voucher = $session->fresh()->accountingVoucher;
        $this->assertNotNull($voucher);
        $this->assertSame('legalizacion_caja', $voucher->voucher_type);
        $this->assertMatchesRegularExpression('/^LC-\d{4}-\d{4}$/', $voucher->consecutive);
        $this->assertDatabaseHas('accounting_voucher_lines', [
            'accounting_voucher_id' => $voucher->id,
            'chart_of_account_id' => $shortageAccount->id,
            'debit' => 5000,
        ]);
        $this->assertDatabaseHas('accounting_voucher_lines', [
            'accounting_voucher_id' => $voucher->id,
            'chart_of_account_id' => $cashAccount->id,
            'credit' => 5000,
        ]);
    }

    public function test_a_surplus_is_legalized_with_a_balanced_accounting_voucher(): void
    {
        $company = $this->authenticateWithCompany();
        $cashAccount = $this->createAccount('1105', 'Caja', $company);
        $surplusAccount = $this->createAccount('4205', 'Otras ventas', $company);
        $session = $this->openSession(50000);

        $this->post(route('cash-register.close', $session), [
            'counted_cash' => 52000,
        ])->assertRedirect();

        $voucher = $session->fresh()->accountingVoucher;
        $this->assertNotNull($voucher);
        $this->assertMatchesRegularExpression('/^LC-\d{4}-\d{4}$/', $voucher->consecutive);
        $this->assertSame(2000.0, (float) $voucher->total_debit);
        $this->assertSame(2000.0, (float) $voucher->total_credit);
        $this->assertDatabaseHas('accounting_voucher_lines', [
            'accounting_voucher_id' => $voucher->id,
            'chart_of_account_id' => $cashAccount->id,
            'debit' => 2000,
        ]);
        $this->assertDatabaseHas('accounting_voucher_lines', [
            'accounting_voucher_id' => $voucher->id,
            'chart_of_account_id' => $surplusAccount->id,
            'credit' => 2000,
        ]);
    }

    public function test_a_balanced_cash_count_does_not_create_a_duplicate_accounting_voucher(): void
    {
        $this->authenticateWithCompany();
        $session = $this->openSession(50000);

        $this->post(route('cash-register.close', $session), [
            'counted_cash' => 50000,
        ])->assertRedirect();

        $this->assertNull($session->fresh()->accounting_voucher_id);
        $this->assertDatabaseCount('accounting_vouchers', 0);
    }

    public function test_cash_and_bank_settlements_are_accounted_but_only_cash_increases_expected_cash(): void
    {
        $company = $this->authenticateWithCompany();
        $this->createAccount('1105', 'Caja', $company);
        $this->createAccount('1120', 'Banco', $company);
        $this->createAccount('1305', 'Clientes', $company);
        $route = $this->createRoute();
        $cashSale = $this->createSale('FAC-CASH-001', 60000);
        $bankSale = $this->createSale('FAC-BANK-001', 40000);
        $cashStop = $this->createStop($route, $cashSale);
        $bankStop = $this->createStop($route, $bankSale, 2);
        $session = $this->openSession(100000);

        $this->post(route('cash-register.settle-batch'), [
            'route_id' => $route->id,
            'session_id' => $session->id,
            'stops' => [
                $cashStop->id => ['payment_action' => '1105', 'amount_paid' => 60000],
                $bankStop->id => ['payment_action' => '1120', 'amount_paid' => 40000],
            ],
        ])->assertRedirect();

        $this->assertDatabaseCount('payments', 2);
        $this->assertDatabaseCount('accounting_vouchers', 2);
        $this->assertSame(160000.0, (float) $session->fresh()->expected_cash);
        $this->assertSame(60000.0, (float) $session->fresh()->cash_in);
    }

    public function test_batch_settlement_uses_the_selected_payment_method_and_its_puc_account(): void
    {
        $company = $this->authenticateWithCompany();
        $bankAccount = $this->createAccount('111005', 'Banco Davivienda', $company);
        $this->createAccount('1305', 'Clientes', $company);
        $paymentMethod = $this->createPaymentMethod($company, 'Davivienda empresarial', $bankAccount);
        $route = $this->createRoute();
        $sale = $this->createSale('FAC-BANCO-PERSONALIZADO', 1250);
        $stop = $this->createStop($route, $sale);
        $session = $this->openSession(700);

        $this->post(route('cash-register.settle-batch'), [
            'route_id' => $route->id,
            'session_id' => $session->id,
            'stops' => [
                $stop->id => [
                    'payment_action' => '1120',
                    'payment_method_id' => $paymentMethod->id,
                    'amount_paid' => 1250,
                ],
            ],
        ])->assertRedirect();

        $movement = CashRegisterMovement::query()->where('delivery_stop_id', $stop->id)->firstOrFail();
        $this->assertSame($paymentMethod->id, $movement->payment_method_id);
        $this->assertSame('bank', $movement->payment_method);
        $this->assertSame(700.0, (float) $session->fresh()->expected_cash);
        $this->assertDatabaseHas('accounting_voucher_lines', [
            'accounting_voucher_id' => $movement->accounting_voucher_id,
            'chart_of_account_id' => $bankAccount->id,
            'debit' => 1250,
        ]);
        $this->get(route('cash-register.index', ['route_id' => $route->id]))
            ->assertSeeText('Davivienda empresarial');
    }

    public function test_credit_payment_method_keeps_the_invoice_balance_out_of_cash(): void
    {
        $company = $this->authenticateWithCompany();
        $creditAccount = $this->createAccount('1305', 'Clientes', $company);
        $paymentMethod = $this->createPaymentMethod($company, 'Crédito clientes', $creditAccount);
        $route = $this->createRoute();
        $sale = $this->createSale('FAC-CREDITO-LOTE', 900);
        $stop = $this->createStop($route, $sale);
        $session = $this->openSession(700);

        $this->post(route('cash-register.settle-batch'), [
            'route_id' => $route->id,
            'session_id' => $session->id,
            'stops' => [
                $stop->id => [
                    'payment_action' => '1105',
                    'payment_method_id' => $paymentMethod->id,
                    'amount_paid' => 0,
                ],
            ],
        ])->assertRedirect();

        $movement = CashRegisterMovement::query()->where('delivery_stop_id', $stop->id)->firstOrFail();
        $this->assertSame('credit', $movement->payment_method);
        $this->assertSame(900.0, (float) $movement->amount);
        $this->assertSame($paymentMethod->id, $movement->payment_method_id);
        $this->assertSame(700.0, (float) $session->fresh()->expected_cash);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_advance_payment_uses_its_puc_account_without_increasing_cash(): void
    {
        $company = $this->authenticateWithCompany();
        $advanceAccount = $this->createAccount('2805', 'Anticipos recibidos', $company);
        $receivableAccount = $this->createAccount('1305', 'Clientes', $company);
        $paymentMethod = $this->createPaymentMethod($company, 'Aplicación de anticipo', $advanceAccount);
        $route = $this->createRoute();
        $sale = $this->createSale('FAC-ANTICIPO', 400);
        $stop = $this->createStop($route, $sale);
        $session = $this->openSession(700);

        $this->post(route('cash-register.settle-batch'), [
            'route_id' => $route->id,
            'session_id' => $session->id,
            'stops' => [
                $stop->id => [
                    'payment_action' => '1120',
                    'payment_method_id' => $paymentMethod->id,
                    'amount_paid' => 400,
                ],
            ],
        ])->assertRedirect();

        $movement = CashRegisterMovement::query()->where('delivery_stop_id', $stop->id)->firstOrFail();
        $this->assertSame('other', $movement->payment_method);
        $this->assertSame(400.0, (float) $movement->amount);
        $this->assertSame(700.0, (float) $session->fresh()->expected_cash);
        $this->assertDatabaseHas('accounting_voucher_lines', [
            'accounting_voucher_id' => $movement->accounting_voucher_id,
            'chart_of_account_id' => $advanceAccount->id,
            'debit' => 400,
        ]);
        $this->assertDatabaseHas('accounting_voucher_lines', [
            'accounting_voucher_id' => $movement->accounting_voucher_id,
            'chart_of_account_id' => $receivableAccount->id,
            'credit' => 400,
        ]);
    }

    public function test_selected_cash_method_cannot_bypass_a_closed_accounting_period(): void
    {
        $company = $this->authenticateWithCompany();
        $bankAccount = $this->createAccount('111005', 'Banco Davivienda', $company);
        $this->createAccount('1305', 'Clientes', $company);
        $paymentMethod = $this->createPaymentMethod($company, 'Davivienda empresarial', $bankAccount);
        $route = $this->createRoute();
        $sale = $this->createSale('FAC-PERIODO-CERRADO', 500);
        $stop = $this->createStop($route, $sale);
        $session = $this->openSession(700);
        $periodStart = now()->startOfMonth();
        AccountingPeriod::create([
            'company_id' => $company->id,
            'period_type' => 'month',
            'period_key' => now()->format('Y-m'),
            'period_start' => $periodStart->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'status' => 'closed',
            'locked_modules' => ['income'],
            'closed_at' => now(),
        ]);

        $this->post(route('cash-register.settle-batch'), [
            'route_id' => $route->id,
            'session_id' => $session->id,
            'stops' => [
                $stop->id => [
                    'payment_action' => '1305',
                    'payment_method_id' => $paymentMethod->id,
                    'amount_paid' => 500,
                ],
            ],
        ])->assertStatus(409);

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('cash_register_movements', 0);
        $this->assertSame('open', $session->fresh()->status);
        $this->assertSame(700.0, (float) $session->fresh()->opening_balance);
    }

    public function test_partial_return_of_an_internal_invoice_restocks_only_the_selected_quantity(): void
    {
        $this->authenticateWithCompany();
        $route = $this->createRoute();
        $item = $this->createProduct(stock: 4);
        $sale = $this->createSale('FAC-RET-001', 200, skipDian: true);
        $detail = $this->createSaleDetail($sale, $item, quantity: 2);
        $stop = $this->createStop($route, $sale);
        $session = $this->openSession(0);

        $this->post(route('cash-register.settle-batch'), [
            'route_id' => $route->id,
            'session_id' => $session->id,
            'stops' => [
                $stop->id => [
                    'payment_action' => 'return_partial',
                    'amount_paid' => 0,
                    'return_quantities' => [$detail->id => 1],
                ],
            ],
        ])->assertRedirect();

        $this->assertSame(5, (int) $item->fresh()->stock);
        $this->assertDatabaseHas('delivery_stop_returns', [
            'delivery_stop_id' => $stop->id,
            'sale_detail_id' => $detail->id,
            'quantity' => 1,
        ]);
        $this->assertSame(200.0, (float) $sale->fresh()->total);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_returns_are_rejected_for_a_sale_not_marked_as_internal(): void
    {
        $this->authenticateWithCompany();
        $route = $this->createRoute();
        $item = $this->createProduct(stock: 4);
        $sale = $this->createSale('FAC-DIAN-001', 100);
        $this->createSaleDetail($sale, $item);
        $stop = $this->createStop($route, $sale);
        $session = $this->openSession(0);

        $this->post(route('cash-register.settle-batch'), [
            'route_id' => $route->id,
            'session_id' => $session->id,
            'stops' => [$stop->id => ['payment_action' => 'return_total', 'amount_paid' => 0]],
        ])->assertStatus(422);

        $this->assertSame(4, (int) $item->fresh()->stock);
        $this->assertDatabaseCount('delivery_stop_returns', 0);
    }

    public function test_product_exchange_updates_both_stocks_and_accounts_for_the_price_difference(): void
    {
        $company = $this->authenticateWithCompany();
        $this->createAccount('1105', 'Caja', $company);
        $this->createAccount('4135', 'Ingresos', $company);
        $route = $this->createRoute();
        $returnedItem = $this->createProduct(stock: 4);
        $sale = $this->createSale('FAC-EXC-001', 100, skipDian: true);
        $detail = $this->createSaleDetail($sale, $returnedItem);
        $stop = $this->createStop($route, $sale);
        $replacementItem = Item::create([
            'type' => 'producto',
            'name' => 'Producto de reemplazo',
            'code' => 'SKU-ARQ-REPLACE',
            'sale_price' => 120,
            'purchase_price' => 60,
            'stock' => 5,
            'min_stock' => 1,
        ]);
        $session = $this->openSession(500);

        $this->post(route('cash-register.settle-batch'), [
            'route_id' => $route->id,
            'session_id' => $session->id,
            'stops' => [
                $stop->id => [
                    'payment_action' => 'exchange',
                    'amount_paid' => 0,
                    'collection_method' => '1105',
                    'return_quantities' => [$detail->id => 1],
                    'replacement_item_id' => $replacementItem->id,
                    'replacement_quantity' => 1,
                ],
            ],
        ])->assertRedirect();

        $this->assertSame(5, (int) $returnedItem->fresh()->stock);
        $this->assertSame(4, (int) $replacementItem->fresh()->stock);
        $this->assertSame(520.0, (float) $session->fresh()->expected_cash);
        $this->assertDatabaseHas('cash_register_movements', [
            'delivery_stop_id' => $stop->id,
            'movement_type' => 'exchange_difference',
            'amount' => 20,
        ]);
    }

    public function test_cash_register_page_renders_the_selected_route_invoice_actions(): void
    {
        $this->authenticateWithCompany();
        $route = $this->createRoute();
        $sale = $this->createSale('FAC-VIEW-001', 100);
        $this->createStop($route, $sale);
        $this->openSession(1000);

        $this->get(route('cash-register.index', ['route_id' => $route->id]))
            ->assertOk()
            ->assertSee('FAC-VIEW-001')
            ->assertSee('value="'.$route->id.'" selected', false)
            ->assertSee('DEVOLUCIÓN TOTAL')
            ->assertSee('Efectivo esperado');
    }

    public function test_invoice_can_be_attached_to_a_route_without_mutating_inventory(): void
    {
        $this->authenticateWithCompany();
        $route = $this->createRoute();
        $sale = $this->createSale('FAC-ATTACH-001', 100);
        $item = $this->createProduct(stock: 3);
        $this->createSaleDetail($sale, $item);

        $this->post(route('cash-register.attach-invoice', $route), ['sale_id' => $sale->id])
            ->assertRedirect();

        $this->assertDatabaseHas('delivery_stops', [
            'delivery_route_id' => $route->id,
            'sale_id' => $sale->id,
        ]);
        $this->assertSame(3, (int) $item->fresh()->stock);
    }

    public function test_receivable_collection_posts_payment_without_changing_inventory(): void
    {
        $company = $this->authenticateWithCompany();
        $this->createAccount('1105', 'Caja', $company);
        $this->createAccount('1305', 'Clientes', $company);
        $item = $this->createProduct(stock: 4);
        $sale = $this->createSale('FAC-CART-001', 100);
        $this->createSaleDetail($sale, $item);
        $session = $this->openSession(500);

        $this->post(route('cash-register.collect-receivable'), [
            'sale_id' => $sale->id,
            'session_id' => $session->id,
            'amount' => 40,
            'payment_method' => '1105',
        ])->assertRedirect();

        $this->assertDatabaseHas('payments', [
            'payable_type' => Sale::class,
            'payable_id' => $sale->id,
            'amount' => 40,
            'method' => '1105',
        ]);
        $this->assertSame(4, (int) $item->fresh()->stock);
        $this->assertSame(540.0, (float) $session->fresh()->expected_cash);
    }

    public function test_cash_expense_is_accounted_and_reduces_expected_cash(): void
    {
        $company = $this->authenticateWithCompany();
        $this->createAccount('1105', 'Caja', $company);
        $this->createAccount('5135', 'Combustible', $company);
        $session = $this->openSession(100000);

        $this->post(route('cash-register.expenses.store', $session), [
            'category' => 'combustible',
            'concept' => 'Combustible ruta',
            'amount' => 25000,
        ])->assertRedirect();

        $this->assertDatabaseHas('cash_register_expenses', [
            'cash_register_session_id' => $session->id,
            'category' => 'combustible',
            'amount' => 25000,
        ]);
        $expense = CashRegisterExpense::query()
            ->where('cash_register_session_id', $session->id)
            ->firstOrFail();
        $this->assertSame(now()->toDateString(), $expense->expense_date->toDateString());
        $this->assertSame(75000.0, (float) $session->fresh()->expected_cash);
        $this->assertSame(25000.0, (float) $session->fresh()->cash_out);
    }

    public function test_batch_settlement_records_the_expense_date_and_posts_its_voucher(): void
    {
        $company = $this->authenticateWithCompany();
        $this->createAccount('1105', 'Caja', $company);
        $this->createAccount('5195', 'Gastos diversos', $company);
        $route = $this->createRoute();
        $session = $this->openSession(500);

        $this->post(route('cash-register.settle-batch'), [
            'route_id' => $route->id,
            'session_id' => $session->id,
            'expenses' => [
                ['category' => 'otro', 'concept' => 'Gasto de prueba', 'amount' => 100],
            ],
        ])->assertRedirect(route('cash-register.index', [
            'fund_type' => 'general',
            'route_id' => $route->id,
        ]));

        $this->assertDatabaseHas('cash_register_expenses', [
            'cash_register_session_id' => $session->id,
            'category' => 'otro',
            'amount' => 100,
        ]);
        $expense = CashRegisterExpense::query()
            ->where('cash_register_session_id', $session->id)
            ->firstOrFail();
        $this->assertSame(now()->toDateString(), $expense->expense_date->toDateString());
        $this->assertDatabaseCount('accounting_vouchers', 1);
        $this->assertSame(400.0, (float) $session->fresh()->expected_cash);
    }

    public function test_closing_uses_the_sum_of_entered_cash_denominations(): void
    {
        $company = $this->authenticateWithCompany();
        $this->createAccount('1105', 'Caja', $company);
        $this->createAccount('4205', 'Otras ventas', $company);
        $session = $this->openSession(0);

        $this->post(route('cash-register.close', $session), [
            'counted_cash' => 0,
            'bill_50000' => 1,
            'coin_500' => 2,
        ])->assertRedirect();

        $this->assertSame(51000.0, (float) $session->fresh()->counted_cash);
        $this->assertSame(51000.0, (float) $session->fresh()->difference);
    }

    private function authenticateWithCompany(): Company
    {
        $company = Company::factory()->create();
        $user = User::factory()->create();
        $user->companies()->attach($company->id, ['role' => 'admin']);
        $this->actingAs($user)->withSession(['company_id' => $company->id]);

        return $company;
    }

    private function createAccount(string $code, string $name, Company $company): ChartOfAccount
    {
        return ChartOfAccount::firstOrCreate(
            ['company_id' => $company->id, 'code' => $code],
            [
                'name' => $name,
                'class' => (int) substr($code, 0, 1),
                'nature' => in_array(substr($code, 0, 1), ['1', '5'], true) ? 'debit' : 'credit',
                'allows_posting' => true,
                'active' => true,
            ],
        );
    }

    private function createPaymentMethod(
        Company $company,
        string $name,
        ?ChartOfAccount $account = null,
        bool $isCash = false,
    ): PaymentMethod {
        return PaymentMethod::create([
            'company_id' => $company->id,
            'name' => $name,
            'chart_of_account_id' => $account?->id,
            'is_cash' => $isCash,
        ]);
    }

    private function createSaleForCompany(Company $company, string $invoiceNumber, float $total): Sale
    {
        return Sale::create([
            'company_id' => $company->id,
            'invoice_number' => $invoiceNumber,
            'customer_name' => 'Cliente de otra empresa',
            'sale_date' => now()->toDateString(),
            'subtotal' => $total,
            'iva_total' => 0,
            'discount_total' => 0,
            'withholding_concept' => 'none',
            'retention_base' => 0,
            'retention_total' => 0,
            'total' => $total,
        ]);
    }

    private function createPurchase(Company $company, string $invoiceNumber, string $provider, float $total): Purchase
    {
        return Purchase::create([
            'company_id' => $company->id,
            'invoice_number' => $invoiceNumber,
            'provider' => $provider,
            'purchase_date' => now()->toDateString(),
            'subtotal' => $total,
            'iva_total' => 0,
            'retefuente' => 0,
            'total_pagar' => $total,
        ]);
    }

    private function createRoute(): DeliveryRoute
    {
        return DeliveryRoute::create([
            'code' => 'RUTA-ARQ',
            'vehicle_plate' => 'ABC123',
            'driver_name' => 'Conductor de prueba',
            'route_date' => now()->toDateString(),
            'status' => 'planned',
        ]);
    }

    private function createStop(DeliveryRoute $route, Sale $sale, int $sequence = 1): DeliveryStop
    {
        return DeliveryStop::create([
            'delivery_route_id' => $route->id,
            'sale_id' => $sale->id,
            'sequence' => $sequence,
            'customer_name' => $sale->customer_name,
            'address' => 'Calle de prueba',
            'difficulty_score' => 50,
            'status' => 'pending',
        ]);
    }

    private function createSale(string $invoiceNumber, float $total, bool $skipDian = false): Sale
    {
        return Sale::create([
            'invoice_number' => $invoiceNumber,
            'customer_name' => 'Cliente de prueba',
            'sale_date' => now()->toDateString(),
            'subtotal' => $total,
            'iva_total' => 0,
            'discount_total' => 0,
            'withholding_concept' => 'none',
            'retention_base' => 0,
            'retention_total' => 0,
            'total' => $total,
            'skip_dian' => $skipDian,
        ]);
    }

    private function createProduct(int $stock): Item
    {
        return Item::create([
            'type' => 'producto',
            'name' => 'Producto de arqueo',
            'code' => 'SKU-ARQ',
            'sale_price' => 100,
            'purchase_price' => 50,
            'stock' => $stock,
            'min_stock' => 1,
        ]);
    }

    private function createSaleDetail(Sale $sale, Item $item, int $quantity = 1): SaleDetail
    {
        return SaleDetail::create([
            'sale_id' => $sale->id,
            'item_id' => $item->id,
            'quantity' => $quantity,
            'unit_price' => 100,
            'iva_percentage' => 0,
            'discount_percentage' => 0,
            'line_total' => $quantity * 100,
        ]);
    }

    private function openSession(float $openingBalance): CashRegisterSession
    {
        $this->post(route('cash-register.open'), [
            'fund_type' => 'general',
            'opening_balance' => $openingBalance,
        ])->assertRedirect();

        return CashRegisterSession::query()->where('status', 'open')->firstOrFail();
    }
}
