<?php

namespace Tests\Feature;

use App\Models\AccountingPeriod;
use App\Models\AccountingVoucher;
use App\Models\BankStatement;
use App\Models\ChartOfAccount;
use App\Models\CommercialDocument;
use App\Models\Company;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SupportDocument;
use App\Models\ThirdParty;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class AccountingVoucherControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_open_balance_lookup_returns_customer_supplier_and_employee_balances(): void
    {
        $company = $this->authenticateWithCompany();
        $customerAccount = $this->createAccount('130599', 'Clientes auxiliares', 1);
        $supplierAccount = $this->createAccount('220599', 'Proveedores auxiliares', 2, 'credit');
        $employeeAccount = $this->createAccount('250599', 'Salarios por pagar auxiliares', 2, 'credit');

        $customer = ThirdParty::create(['company_id' => $company->id, 'type' => 'natural', 'name' => 'Cliente consulta', 'is_customer' => true, 'active' => true]);
        $sale = Sale::create(['company_id' => $company->id, 'invoice_number' => 'FV-CARTERA-001', 'customer_name' => $customer->name, 'sale_date' => '2026-11-01', 'subtotal' => 100, 'total' => 100]);
        $sale->payments()->create(['amount' => 25, 'payment_date' => '2026-11-02', 'method' => 'Banco']);

        $supplier = ThirdParty::create(['company_id' => $company->id, 'type' => 'juridica', 'name' => 'Proveedor consulta', 'is_supplier' => true, 'active' => true]);
        Purchase::create(['company_id' => $company->id, 'invoice_number' => 'FC-CARTERA-001', 'provider' => $supplier->name, 'purchase_date' => '2026-11-01', 'subtotal' => 200, 'total_pagar' => 200]);

        $employee = ThirdParty::create(['company_id' => $company->id, 'type' => 'natural', 'name' => 'Empleado consulta', 'is_employee' => true, 'active' => true]);
        $payrollVoucher = AccountingVoucher::create(['company_id' => $company->id, 'consecutive' => 'NOM-CARTERA-001', 'voucher_type' => 'nomina', 'voucher_date' => '2026-11-15', 'total_debit' => 2000, 'total_credit' => 2000]);
        $run = PayrollRun::create(['company_id' => $company->id, 'period' => '2026-11', 'payment_date' => '2026-11-15', 'status' => 'calculated', 'accounting_voucher_id' => $payrollVoucher->id]);
        PayrollLine::create(['company_id' => $company->id, 'payroll_run_id' => $run->id, 'third_party_id' => $employee->id, 'salary' => 2000, 'net_pay' => 2000, 'employer_cost' => 2000]);
        $salaryPaymentVoucher = AccountingVoucher::create(['company_id' => $company->id, 'consecutive' => 'EG-SALARIO-001', 'voucher_type' => 'egreso', 'voucher_date' => '2026-11-20', 'third_party' => $employee->name, 'total_debit' => 500, 'total_credit' => 500]);
        $salaryPaymentVoucher->lines()->create(['company_id' => $company->id, 'chart_of_account_id' => $employeeAccount->id, 'detail' => 'Pago parcial', 'debit' => 500, 'credit' => 0]);

        $this->getJson(route('accounting.vouchers.open-balances', ['chart_of_account_id' => $customerAccount->id, 'third_party' => $customer->name, 'voucher_type' => 'recibo_caja']))
            ->assertOk()->assertJsonPath('data.0.label', 'FV-CARTERA-001 · Cliente consulta · 01/11/2026 · Saldo $75,00')->assertJsonPath('data.0.side', 'credit');
        $this->getJson(route('accounting.vouchers.open-balances', ['chart_of_account_id' => $customerAccount->id, 'voucher_type' => 'recibo_caja']))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.third_party', 'Cliente consulta');
        $this->getJson(route('accounting.vouchers.open-balances', ['chart_of_account_id' => $supplierAccount->id, 'third_party' => $supplier->name, 'voucher_type' => 'egreso']))
            ->assertOk()->assertJsonPath('data.0.label', 'FC-CARTERA-001 · Proveedor consulta · 01/11/2026 · Saldo $200,00')->assertJsonPath('data.0.side', 'debit');
        $this->getJson(route('accounting.vouchers.open-balances', ['chart_of_account_id' => $employeeAccount->id, 'third_party' => $employee->name, 'voucher_type' => 'egreso']))
            ->assertOk()
            ->assertJsonPath('data.0.label', 'Nómina 2026-11 · Empleado consulta · Saldo $1.500,00')
            ->assertJsonPath('data.0.side', 'debit')
            ->assertJsonPath('data.0.source', 'payroll_line');
    }

    public function test_customer_receipt_applies_to_the_selected_invoice_and_creates_a_payment_record(): void
    {
        $company = $this->authenticateWithCompany();
        $cash = $this->createAccount('110501', 'Caja auxiliar', 1);
        $receivable = $this->createAccount('130501', 'Clientes auxiliar', 1);
        PaymentMethod::create(['company_id' => $company->id, 'name' => 'Efectivo', 'chart_of_account_id' => $cash->id, 'is_cash' => true]);
        $customer = ThirdParty::create(['company_id' => $company->id, 'type' => 'natural', 'name' => 'Cliente asiento', 'is_customer' => true, 'active' => true]);
        $sale = Sale::create(['company_id' => $company->id, 'invoice_number' => 'FV-ORIGEN-001', 'customer_name' => $customer->name, 'sale_date' => '2026-11-01', 'subtotal' => 100, 'total' => 100]);

        $this->post(route('accounting.vouchers.store'), [
            'voucher_type' => 'recibo_caja', 'voucher_date' => '2026-11-20', 'consecutive' => 'RC-ORIGEN-001', 'third_party' => $customer->name,
            'lines' => [
                ['chart_of_account_id' => $cash->id, 'detail' => 'Ingreso efectivo', 'debit' => 75, 'credit' => 0],
                ['chart_of_account_id' => $receivable->id, 'detail' => 'Abono FV-ORIGEN-001', 'debit' => 0, 'credit' => 75, 'source_type' => 'sale', 'source_id' => $sale->id],
            ],
        ])->assertSessionHas('success', 'Comprobante contable guardado correctamente.');

        $this->assertSame(25.0, $sale->fresh()->balanceDue(100));
        $this->assertDatabaseHas('payments', ['payable_type' => Sale::class, 'payable_id' => $sale->id, 'amount' => 75]);
        $this->assertDatabaseHas('accounting_voucher_lines', ['chart_of_account_id' => $receivable->id, 'source_type' => 'sale', 'source_id' => $sale->id]);

        $voucher = AccountingVoucher::query()->where('consecutive', 'RC-ORIGEN-001')->firstOrFail();
        $payment = Payment::query()->where('accounting_voucher_id', $voucher->id)->firstOrFail();
        $this->delete(route('accounting.vouchers.destroy', $voucher))->assertRedirect();

        $this->assertSoftDeleted('payments', ['id' => $payment->id]);
        $this->assertSoftDeleted('accounting_vouchers', ['id' => $voucher->id]);
        $this->assertSame(100.0, $sale->fresh()->balanceDue(100));
    }

    public function test_an_unlinked_reclassification_entry_does_not_create_a_payment(): void
    {
        $company = $this->authenticateWithCompany();
        $receivable = $this->createAccount('130588', 'Cartera para reclasificar', 1);
        $adjustment = $this->createAccount('539588', 'Cuenta reclasificación', 5);
        $customer = ThirdParty::create(['company_id' => $company->id, 'type' => 'natural', 'name' => 'Cliente reclasificación', 'is_customer' => true, 'active' => true]);

        $this->post(route('accounting.vouchers.store'), [
            'voucher_type' => 'ajuste_contable', 'voucher_date' => '2026-11-20', 'consecutive' => 'AJ-RECLAS-001', 'third_party' => $customer->name,
            'lines' => [
                ['chart_of_account_id' => $adjustment->id, 'detail' => 'Reclasificación', 'debit' => 50, 'credit' => 0],
                ['chart_of_account_id' => $receivable->id, 'detail' => 'Reclasificación de cartera', 'debit' => 0, 'credit' => 50],
            ],
        ])->assertSessionHas('success', 'Comprobante contable guardado correctamente.');

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseHas('accounting_voucher_lines', ['chart_of_account_id' => $receivable->id, 'source_type' => null, 'source_id' => null]);
    }

    public function test_voucher_form_offers_detail_column_with_retention_and_ica_rates(): void
    {
        $company = $this->authenticateWithCompany();
        $company->update(['ica_rate_per_thousand' => 9.66]);

        $this->get(route('accounting.vouchers.index'))
            ->assertOk()
            ->assertSeeText('Detalle contable')
            ->assertSee('Retención de IVA (15% del IVA)', false)
            ->assertSee('ICA tarifa de la empresa (9.66 por mil)', false)
            ->assertSee('Compras - proveedor declarante (2,5%)', false);
    }

    public function test_open_balance_lookup_without_third_party_lists_every_open_supplier_document(): void
    {
        $company = $this->authenticateWithCompany();
        $payable = $this->createAccount('220577', 'Proveedores', 2, 'credit');
        Purchase::create(['company_id' => $company->id, 'invoice_number' => 'FC-UNO', 'provider' => 'Proveedor Uno', 'purchase_date' => '2026-11-01', 'subtotal' => 100, 'total_pagar' => 100]);
        Purchase::create(['company_id' => $company->id, 'invoice_number' => 'FC-DOS', 'provider' => 'Proveedor Dos', 'purchase_date' => '2026-11-02', 'subtotal' => 50, 'total_pagar' => 50]);
        ThirdParty::create(['company_id' => $company->id, 'type' => 'juridica', 'name' => 'Proveedor Uno', 'is_supplier' => true, 'active' => true]);

        $this->getJson(route('accounting.vouchers.open-balances', ['chart_of_account_id' => $payable->id, 'voucher_type' => 'egreso']))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.1.third_party', 'Proveedor Dos');
    }

    public function test_supplier_disbursement_applies_to_the_selected_purchase_balance(): void
    {
        $company = $this->authenticateWithCompany();
        $cash = $this->createAccount('110502', 'Caja', 1);
        $payable = $this->createAccount('220501', 'Proveedores auxiliares', 2, 'credit');
        PaymentMethod::create(['company_id' => $company->id, 'name' => 'Caja', 'chart_of_account_id' => $cash->id, 'is_cash' => true]);
        $supplier = ThirdParty::create(['company_id' => $company->id, 'type' => 'juridica', 'name' => 'Proveedor asiento', 'is_supplier' => true, 'active' => true]);
        $purchase = Purchase::create(['company_id' => $company->id, 'invoice_number' => 'FC-ORIGEN-001', 'provider' => $supplier->name, 'purchase_date' => '2026-11-01', 'subtotal' => 120, 'total_pagar' => 120]);

        $this->post(route('accounting.vouchers.store.typed', ['voucherType' => 'egreso']), [
            'voucher_date' => '2026-11-20', 'third_party' => $supplier->name,
            'lines' => [
                ['chart_of_account_id' => $payable->id, 'detail' => 'Pago FC-ORIGEN-001', 'debit' => 90, 'credit' => 0, 'source_type' => 'purchase', 'source_id' => $purchase->id],
                ['chart_of_account_id' => $cash->id, 'detail' => 'Salida de efectivo', 'debit' => 0, 'credit' => 90],
            ],
        ])->assertRedirect();

        $this->assertSame(30.0, $purchase->fresh()->balanceDue(120));
        $this->assertDatabaseHas('payments', ['payable_type' => Purchase::class, 'payable_id' => $purchase->id, 'amount' => 90]);
    }

    public function test_employee_payment_cannot_apply_the_same_payroll_balance_twice(): void
    {
        $company = $this->authenticateWithCompany();
        $employeeAccount = $this->createAccount('250501', 'Salarios por pagar', 2, 'credit');
        $cash = $this->createAccount('110503', 'Caja nómina', 1);
        $employee = ThirdParty::create(['company_id' => $company->id, 'type' => 'natural', 'name' => 'Empleado nómina', 'is_employee' => true, 'active' => true]);
        $payrollVoucher = AccountingVoucher::create(['company_id' => $company->id, 'consecutive' => 'NOM-SALDO-001', 'voucher_type' => 'nomina', 'voucher_date' => '2026-11-15', 'total_debit' => 1000, 'total_credit' => 1000]);
        $run = PayrollRun::create(['company_id' => $company->id, 'period' => '2026-11', 'payment_date' => '2026-11-15', 'status' => 'calculated', 'accounting_voucher_id' => $payrollVoucher->id]);
        $payrollLine = PayrollLine::create(['company_id' => $company->id, 'payroll_run_id' => $run->id, 'third_party_id' => $employee->id, 'salary' => 1000, 'net_pay' => 1000, 'employer_cost' => 1000]);

        $this->post(route('accounting.vouchers.store.typed', ['voucherType' => 'egreso']), [
            'voucher_date' => '2026-11-20', 'third_party' => $employee->name,
            'lines' => [
                ['chart_of_account_id' => $employeeAccount->id, 'detail' => 'Pago Empleado nómina', 'debit' => 600, 'credit' => 0, 'source_type' => 'payroll_line', 'source_id' => $payrollLine->id],
                ['chart_of_account_id' => $employeeAccount->id, 'detail' => 'Pago Empleado nómina', 'debit' => 600, 'credit' => 0, 'source_type' => 'payroll_line', 'source_id' => $payrollLine->id],
                ['chart_of_account_id' => $cash->id, 'detail' => 'Pago de nómina', 'debit' => 0, 'credit' => 1200],
            ],
        ])->assertStatus(422);

        $this->assertDatabaseMissing('accounting_vouchers', ['third_party' => $employee->name, 'voucher_type' => 'egreso']);
    }

    public function test_open_balance_lookup_returns_support_document_for_its_supplier(): void
    {
        $company = $this->authenticateWithCompany();
        $supplier = ThirdParty::create(['company_id' => $company->id, 'type' => 'juridica', 'name' => 'Proveedor soporte', 'is_supplier' => true, 'active' => true]);
        $document = SupportDocument::create([
            'company_id' => $company->id,
            'third_party_id' => $supplier->id,
            'consecutive' => 'DS-001',
            'document_date' => '2026-11-01',
            'concept' => 'Servicio profesional',
            'subtotal' => 500,
            'iva_total' => 0,
            'retention_total' => 0,
            'total' => 500,
        ]);
        $payable = $this->createAccount('220599', 'Proveedor', 2, 'credit');

        $this->getJson(route('accounting.vouchers.open-balances', ['chart_of_account_id' => $payable->id, 'third_party' => $supplier->name, 'voucher_type' => 'egreso']))
            ->assertOk()->assertJsonPath('data.0.source', 'support_document')->assertJsonPath('data.0.source_id', $document->id)->assertJsonPath('data.0.amount', 500);
    }

    public function test_a_payment_voucher_can_apply_a_later_adjustment_without_changing_the_cash_payment(): void
    {
        $company = $this->authenticateWithCompany();
        $bank = $this->createAccount('111099', 'Banco', 1);
        $receivable = $this->createAccount('130599', 'Cartera', 1);
        $adjustment = $this->createAccount('539599', 'Ajuste pesos', 5);
        $method = PaymentMethod::create(['name' => 'Banco', 'chart_of_account_id' => $bank->id]);
        $sale = Sale::create(['company_id' => $company->id, 'invoice_number' => 'FV-ADJ', 'customer_name' => 'Cliente',
            'sale_date' => '2026-11-11', 'total' => 100]);
        $voucher = AccountingVoucher::create(['consecutive' => 'RC-ADJ', 'voucher_type' => 'recibo_caja',
            'voucher_date' => '2026-11-11', 'total_debit' => 99, 'total_credit' => 99]);
        $voucher->lines()->createMany([
            ['chart_of_account_id' => $bank->id, 'debit' => 99, 'credit' => 0],
            ['chart_of_account_id' => $receivable->id, 'debit' => 0, 'credit' => 99],
        ]);
        $payment = Payment::create(['payable_type' => Sale::class, 'payable_id' => $sale->id, 'amount' => 99,
            'payment_method_id' => $method->id, 'payment_date' => '2026-11-11', 'accounting_voucher_id' => $voucher->id]);
        $statement = BankStatement::create(['company_id' => $company->id, 'payment_method_id' => $method->id,
            'transaction_date' => '2026-11-11', 'transaction_type' => 'credit', 'amount' => 99, 'status' => 'reconciled',
            'matched_type' => 'payment', 'matched_id' => $payment->id, 'accounting_voucher_id' => $voucher->id]);
        $response = $this->get(route('accounting.vouchers.edit', $voucher))->assertSeeText('Aplicar ajuste al saldo de la factura');
        preg_match('/name="version" value="([^"]+)"/', $response->getContent(), $version);
        $payload = ['version' => $version[1], 'adjustment_total' => 2, 'adjustment_account_id' => $adjustment->id];
        $this->post(route('accounting.vouchers.adjust-payment', $voucher), $payload)->assertSessionHasErrors('adjustment_total');
        $payload['adjustment_total'] = 1;
        $this->post(route('accounting.vouchers.adjust-payment', $voucher), $payload)->assertRedirect(route('accounting.vouchers.accounting', $voucher));
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'amount' => 99, 'adjustment_total' => 1]);
        $this->assertDatabaseHas('bank_statements', ['id' => $statement->id, 'amount' => 99, 'status' => 'reconciled']);
        $this->assertDatabaseHas('accounting_voucher_lines', ['accounting_voucher_id' => $voucher->id, 'chart_of_account_id' => $adjustment->id, 'debit' => 1]);
        $this->assertSame(0.0, $sale->fresh()->balanceDue(100));
        $this->post(route('accounting.vouchers.adjust-payment', $voucher), $payload)->assertConflict();
    }

    public function test_a_manually_reconciled_voucher_can_edit_its_counter_account_without_changing_the_bank_movement(): void
    {
        $company = $this->authenticateWithCompany();
        $bank = $this->createAccount('111099', 'Banco', 1);
        $expense = $this->createAccount('519599', 'Gasto', 5);
        $otherExpense = $this->createAccount('519598', 'Otro gasto', 5);
        $method = PaymentMethod::create(['name' => 'Banco', 'chart_of_account_id' => $bank->id]);
        $voucher = AccountingVoucher::create([
            'consecutive' => 'EG-BNK-1', 'voucher_type' => 'egreso', 'voucher_date' => '2026-11-11',
            'total_debit' => 100, 'total_credit' => 100,
        ]);
        $voucher->lines()->createMany([
            ['chart_of_account_id' => $expense->id, 'debit' => 100, 'credit' => 0],
            ['chart_of_account_id' => $bank->id, 'debit' => 0, 'credit' => 100],
        ]);
        $statement = BankStatement::create([
            'company_id' => $company->id, 'payment_method_id' => $method->id,
            'transaction_date' => '2026-11-11', 'transaction_type' => 'debit', 'amount' => 100,
            'status' => 'reconciled', 'matched_type' => 'manual', 'matched_id' => $voucher->id,
            'accounting_voucher_id' => $voucher->id,
        ]);
        $url = route('accounting.vouchers.edit', $voucher);
        $this->get(route('accounting.vouchers.accounting', $voucher))->assertSee($url, false);
        $response = $this->get($url)->assertOk()->assertSeeText('Agregar cuenta');
        preg_match('/name="version" value="([^"]+)"/', $response->getContent(), $version);
        $payload = [
            'version' => $version[1], 'voucher_date' => '2026-11-11', 'third_party' => 'Proveedor',
            'description' => 'Corregido',
            'lines' => [
                ['chart_of_account_id' => $otherExpense->id, 'detail' => 'Cambio', 'debit' => 100, 'credit' => 0],
                ['chart_of_account_id' => $bank->id, 'detail' => 'Banco', 'debit' => 0, 'credit' => 100],
                ['chart_of_account_id' => $expense->id, 'detail' => 'Ajuste', 'debit' => 1, 'credit' => 0],
                ['chart_of_account_id' => $otherExpense->id, 'detail' => 'Contrapartida', 'debit' => 0, 'credit' => 1],
            ],
        ];
        $this->put(route('accounting.vouchers.update', $voucher), $payload)
            ->assertRedirect(route('accounting.vouchers.accounting', $voucher));
        $this->assertDatabaseHas('accounting_voucher_lines', ['accounting_voucher_id' => $voucher->id, 'chart_of_account_id' => $otherExpense->id, 'debit' => 100]);
        $this->assertDatabaseHas('accounting_voucher_lines', ['accounting_voucher_id' => $voucher->id, 'chart_of_account_id' => $expense->id, 'detail' => 'Ajuste', 'debit' => 1]);
        $this->assertDatabaseHas('bank_statements', ['id' => $statement->id, 'status' => 'reconciled', 'accounting_voucher_id' => $voucher->id]);
        $this->put(route('accounting.vouchers.update', $voucher), $payload)->assertConflict();
    }

    public function test_a_reconciled_voucher_rejects_changing_the_bank_amount(): void
    {
        $company = $this->authenticateWithCompany();
        $bank = $this->createAccount('111099', 'Banco', 1);
        $expense = $this->createAccount('519599', 'Gasto', 5);
        $method = PaymentMethod::create(['name' => 'Banco', 'chart_of_account_id' => $bank->id]);
        $voucher = AccountingVoucher::create([
            'consecutive' => 'EG-BNK-2', 'voucher_type' => 'egreso', 'voucher_date' => '2026-11-11',
            'total_debit' => 100, 'total_credit' => 100,
        ]);
        $voucher->lines()->createMany([
            ['chart_of_account_id' => $expense->id, 'debit' => 100, 'credit' => 0],
            ['chart_of_account_id' => $bank->id, 'debit' => 0, 'credit' => 100],
        ]);
        BankStatement::create([
            'company_id' => $company->id, 'payment_method_id' => $method->id,
            'transaction_date' => '2026-11-11', 'transaction_type' => 'debit', 'amount' => 100,
            'status' => 'reconciled', 'matched_type' => 'manual', 'matched_id' => $voucher->id,
            'accounting_voucher_id' => $voucher->id,
        ]);
        $response = $this->get(route('accounting.vouchers.edit', $voucher));
        preg_match('/name="version" value="([^"]+)"/', $response->getContent(), $version);
        $this->put(route('accounting.vouchers.update', $voucher), [
            'version' => $version[1], 'voucher_date' => '2026-11-11',
            'lines' => [
                ['chart_of_account_id' => $expense->id, 'debit' => 120, 'credit' => 0],
                ['chart_of_account_id' => $bank->id, 'debit' => 0, 'credit' => 120],
            ],
        ])->assertSessionHasErrors('lines');
        $this->assertDatabaseHas('accounting_vouchers', ['id' => $voucher->id, 'total_debit' => 100]);
    }

    public function test_payment_voucher_only_allows_description_and_detail_changes(): void
    {
        $company = $this->authenticateWithCompany();
        $bank = $this->createAccount('111099', 'Banco', 1);
        $receivable = $this->createAccount('130599', 'Cartera', 1);
        $sale = Sale::create(['company_id' => $company->id, 'invoice_number' => 'FV-EDIT', 'customer_name' => 'Cliente',
            'sale_date' => '2026-11-11', 'total' => 200]);
        $voucher = AccountingVoucher::create(['consecutive' => 'RC-PAG-1', 'voucher_type' => 'recibo_caja',
            'voucher_date' => '2026-11-11', 'third_party' => 'Cliente', 'total_debit' => 110, 'total_credit' => 110]);
        $voucher->lines()->createMany([
            ['chart_of_account_id' => $bank->id, 'debit' => 110, 'credit' => 0],
            ['chart_of_account_id' => $receivable->id, 'debit' => 0, 'credit' => 110],
        ]);
        $payment = Payment::create(['payable_type' => Sale::class, 'payable_id' => $sale->id,
            'amount' => 100, 'withholding_total' => 10, 'payment_date' => '2026-11-11', 'accounting_voucher_id' => $voucher->id]);
        $response = $this->get(route('accounting.vouchers.edit', $voucher))->assertSee('solo se pueden cambiar la descripción y los detalles');
        preg_match('/name="version" value="([^"]+)"/', $response->getContent(), $version);
        $payload = ['version' => $version[1], 'voucher_date' => '2026-11-11', 'third_party' => 'Cliente', 'description' => 'Pago corregido',
            'lines' => [
                ['chart_of_account_id' => $bank->id, 'detail' => 'Detalle corregido', 'debit' => 110, 'credit' => 0],
                ['chart_of_account_id' => $receivable->id, 'debit' => 0, 'credit' => 110],
            ]];
        $modified = $payload;
        $modified['lines'][0]['debit'] = 120;
        $modified['lines'][1]['credit'] = 120;
        $this->put(route('accounting.vouchers.update', $voucher), $modified)->assertSessionHasErrors('lines');
        $this->put(route('accounting.vouchers.update', $voucher), $payload)->assertRedirect(route('accounting.vouchers.accounting', $voucher));
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'amount' => 100, 'withholding_total' => 10]);
        $this->assertDatabaseHas('accounting_voucher_lines', ['accounting_voucher_id' => $voucher->id, 'detail' => 'Detalle corregido', 'debit' => 110]);
    }

    public function test_voucher_edit_respects_closed_periods_and_company_isolation(): void
    {
        $company = $this->authenticateWithCompany();
        $debit = $this->createAccount('510599', 'Gasto', 5);
        $credit = $this->createAccount('111099', 'Banco', 1);
        $voucher = AccountingVoucher::create(['consecutive' => 'EG-CLOSED-EDIT', 'voucher_type' => 'egreso',
            'voucher_date' => '2026-10-15', 'total_debit' => 100, 'total_credit' => 100]);
        $voucher->lines()->createMany([
            ['chart_of_account_id' => $debit->id, 'debit' => 100, 'credit' => 0],
            ['chart_of_account_id' => $credit->id, 'debit' => 0, 'credit' => 100],
        ]);
        $response = $this->get(route('accounting.vouchers.edit', $voucher));
        preg_match('/name="version" value="([^"]+)"/', $response->getContent(), $version);
        $this->closeOctober($company);
        $this->put(route('accounting.vouchers.update', $voucher), ['version' => $version[1], 'voucher_date' => '2026-11-01',
            'lines' => [
                ['chart_of_account_id' => $debit->id, 'debit' => 100, 'credit' => 0],
                ['chart_of_account_id' => $credit->id, 'debit' => 0, 'credit' => 100],
            ]])->assertConflict();
        $other = Company::factory()->create();
        $otherVoucher = AccountingVoucher::create(['company_id' => $other->id, 'consecutive' => 'EG-OTHER-EDIT',
            'voucher_type' => 'egreso', 'voucher_date' => '2026-11-11', 'total_debit' => 100, 'total_credit' => 100]);
        $this->get(route('accounting.vouchers.edit', $otherVoucher))->assertNotFound();
        $this->put(route('accounting.vouchers.update', $otherVoucher), [])->assertNotFound();
    }

    public function test_edit_rejects_unbalanced_lines_and_accounts_from_another_company(): void
    {
        $this->authenticateWithCompany();
        $debit = $this->createAccount('510599', 'Gasto', 5);
        $credit = $this->createAccount('111099', 'Banco', 1);
        $other = Company::factory()->create();
        $foreignAccount = ChartOfAccount::create([
            'company_id' => $other->id, 'code' => 'FOREIGN', 'name' => 'Otra empresa', 'class' => 5,
            'nature' => 'debit', 'allows_posting' => true, 'active' => true,
        ]);
        $voucher = AccountingVoucher::create(['consecutive' => 'EG-MANUAL-EDIT', 'voucher_type' => 'egreso',
            'voucher_date' => '2026-11-11', 'total_debit' => 100, 'total_credit' => 100]);
        $voucher->lines()->createMany([
            ['chart_of_account_id' => $debit->id, 'debit' => 100, 'credit' => 0],
            ['chart_of_account_id' => $credit->id, 'debit' => 0, 'credit' => 100],
        ]);
        $response = $this->get(route('accounting.vouchers.edit', $voucher));
        preg_match('/name="version" value="([^"]+)"/', $response->getContent(), $version);
        $payload = ['version' => $version[1], 'voucher_date' => '2026-11-11', 'lines' => [
            ['chart_of_account_id' => $debit->id, 'debit' => 120, 'credit' => 0],
            ['chart_of_account_id' => $credit->id, 'debit' => 0, 'credit' => 100],
        ]];
        $this->put(route('accounting.vouchers.update', $voucher), $payload)->assertSessionHasErrors('lines');
        $payload['lines'][0]['chart_of_account_id'] = $foreignAccount->id;
        $payload['lines'][0]['debit'] = 100;
        $this->put(route('accounting.vouchers.update', $voucher), $payload)->assertSessionHasErrors('lines');
        $this->assertDatabaseHas('accounting_vouchers', ['id' => $voucher->id, 'total_debit' => 100]);
    }

    public function test_guest_cannot_open_the_accounting_form(): void
    {
        $this->get(route('accounting.vouchers.index'))->assertRedirect(route('login'));
    }

    public function test_guest_cannot_open_the_accounting_hub(): void
    {
        $this->get(route('accounting.index'))->assertRedirect(route('login'));
    }

    public function test_accounting_hub_links_to_each_voucher_workspace(): void
    {
        $this->authenticateWithCompany();

        $this->get(route('accounting.index'))
            ->assertOk()
            ->assertSee(route('accounting.vouchers.index.typed', 'egreso'), false)
            ->assertSee(route('accounting.vouchers.index.typed', 'recibo_caja'), false)
            ->assertSee(route('accounting.vouchers.index'), false)
            ->assertSee(route('accounting.puc.index'), false);
    }

    public function test_typed_route_filters_the_list_and_generates_the_right_consecutive(): void
    {
        $company = $this->authenticateWithCompany();
        AccountingVoucher::create([
            'company_id' => $company->id,
            'consecutive' => 'EG-1',
            'voucher_type' => 'egreso',
            'voucher_date' => now()->toDateString(),
            'third_party' => 'Proveedor',
            'total_debit' => 50000,
            'total_credit' => 50000,
        ]);
        AccountingVoucher::create([
            'company_id' => $company->id,
            'consecutive' => 'RC-1',
            'voucher_type' => 'recibo_caja',
            'voucher_date' => now()->toDateString(),
            'third_party' => 'Cliente',
            'total_debit' => 70000,
            'total_credit' => 70000,
        ]);

        $response = $this->get(route('accounting.vouchers.index.typed', 'egreso'));

        $response->assertOk();
        $response->assertSee('EG-1');
        $response->assertDontSee('RC-1');
        $response->assertSee('action="'.route('accounting.vouchers.store.typed', 'egreso').'"', false);
        $response->assertSee('name="voucher_type" value="egreso"', false);
        $response->assertDontSee('<select name="voucher_type"', false);
    }

    public function test_cash_receipt_workspace_submits_only_cash_receipts(): void
    {
        $this->authenticateWithCompany();

        $this->get(route('accounting.vouchers.index.typed', 'recibo_caja'))
            ->assertOk()
            ->assertSee('action="'.route('accounting.vouchers.store.typed', 'recibo_caja').'"', false)
            ->assertSee('name="voucher_type" value="recibo_caja"', false)
            ->assertDontSee('<select name="voucher_type"', false);
    }

    public function test_cash_receipt_cannot_be_created_for_a_closed_income_period(): void
    {
        $this->travelTo('2026-10-15 12:00:00');
        $company = $this->authenticateWithCompany();
        $debitAccount = $this->createAccount('110501', 'Caja', 1);
        $creditAccount = $this->createAccount('130501', 'Cartera', 1);
        $this->closeOctober($company);

        $this->post(route('accounting.vouchers.store'), [
            'voucher_type' => 'recibo_caja',
            'voucher_date' => '2026-10-15',
            'consecutive' => 'RC-CLOSED-1',
            'lines' => [
                ['chart_of_account_id' => $debitAccount->id, 'debit' => 100, 'credit' => 0],
                ['chart_of_account_id' => $creditAccount->id, 'debit' => 0, 'credit' => 100],
            ],
        ])->assertStatus(409);

        $this->assertDatabaseCount('accounting_vouchers', 0);
    }

    public function test_bulk_import_template_can_be_downloaded(): void
    {
        $this->authenticateWithCompany();

        $response = $this->get(route('accounting.vouchers.import-template'));

        $response->assertOk();
        $response->assertSee('Cuenta gasto (código PUC)', false);
    }

    public function test_bulk_import_creates_a_balanced_voucher_per_service_row(): void
    {
        $company = $this->authenticateWithCompany();
        $this->createAccount('513530', 'Honorarios', 5);
        $this->createAccount('220525', 'Cuentas por pagar servicios', 2, 'credit');
        $this->createAccount('240805', 'IVA descontable', 1);
        $this->createAccount('236540', 'Retención por pagar', 2, 'credit');

        $csv = "Fecha;Tercero;Concepto;Valor;CuentaGasto;CuentaPorPagar;IVA%;CuentaIVA;Retencion%;CuentaRetencion\r\n"
            .now()->toDateString().";Contratista S.A.S.;Servicios de consultoría;1000000;513530;220525;19;240805;11;236540\r\n";
        $file = UploadedFile::fake()->createWithContent('servicios.csv', $csv);

        $response = $this->post(route('accounting.vouchers.import'), ['file' => $file]);

        $response->assertRedirect();
        $this->assertDatabaseCount('accounting_vouchers', 1);
        $voucher = AccountingVoucher::query()->with('lines')->firstOrFail();
        $this->assertSame((float) $voucher->total_debit, (float) $voucher->total_credit);
        $this->assertSame(1_190_000.0, (float) $voucher->total_debit);
        $this->assertCount(4, $voucher->lines);
    }

    public function test_bulk_import_rejects_more_than_500_rows(): void
    {
        $this->authenticateWithCompany();
        $rows = ['Fecha;Tercero;Concepto;Valor;CuentaGasto;CuentaPorPagar;IVA%;CuentaIVA;Retencion%;CuentaRetencion'];
        for ($i = 0; $i < 501; $i++) {
            $rows[] = now()->toDateString().";Contratista {$i};Servicio;100000;513530;220525;0;;0;";
        }
        $file = UploadedFile::fake()->createWithContent('servicios.csv', implode("\r\n", $rows));

        $this->post(route('accounting.vouchers.import'), ['file' => $file])->assertStatus(422);
    }

    public function test_social_security_voucher_shows_operator_link_only_when_configured(): void
    {
        $company = $this->authenticateWithCompany();
        $voucher = AccountingVoucher::create([
            'company_id' => $company->id,
            'consecutive' => 'SS-1',
            'voucher_type' => 'seguridad_social',
            'voucher_date' => now()->toDateString(),
            'third_party' => 'Aportes seguridad social',
            'total_debit' => 100000,
            'total_credit' => 100000,
        ]);

        $this->get(route('accounting.vouchers.accounting', $voucher))
            ->assertOk()
            ->assertDontSee('Ir a Enlace Operativo');

        $company->update([
            'social_security_operator_name' => 'Enlace Operativo',
            'social_security_operator_url' => 'https://www.enlaceoperativo.com',
        ]);

        $this->get(route('accounting.vouchers.accounting', $voucher))
            ->assertOk()
            ->assertSee('https://www.enlaceoperativo.com');
    }

    public function test_note_opens_a_prefilled_accounting_voucher(): void
    {
        $this->authenticateWithCompany();
        $note = $this->createNote('customer_credit_note');

        $this->get(route('accounting.vouchers.index', ['commercial_document_id' => $note->id]))
            ->assertOk()
            ->assertViewHas('commercialDocument', fn (CommercialDocument $document): bool => $document->is($note))
            ->assertViewHas('voucherPrefill', fn (array $prefill): bool => $prefill['third_party'] === $note->third_party_name && $prefill['amount'] === '119.00');
    }

    public function test_accounting_lines_render_searchable_posting_accounts(): void
    {
        $this->authenticateWithCompany();
        [$account] = $this->createAccounts();

        $this->get(route('accounting.vouchers.index'))
            ->assertSee('list="chart-account-options"', false)
            ->assertSee('[chart_of_account_id]', false)
            ->assertSee($account->code.' - '.$account->name)
            ->assertSee('Buscar cuenta');
    }

    public function test_balanced_voucher_for_the_exact_note_total_links_and_accounts_once(): void
    {
        $this->authenticateWithCompany();
        $note = $this->createNote('customer_credit_note');
        [$debitAccount, $creditAccount] = $this->createAccounts();

        $response = $this->post(route('accounting.vouchers.store'), $this->voucherPayload($note, $debitAccount, $creditAccount));

        $voucher = AccountingVoucher::query()->where('commercial_document_id', $note->id)->firstOrFail();
        $response->assertRedirect(route('accounting.vouchers.index', ['preview' => $voucher->id]));
        $this->assertSame('accounted', $note->fresh()->status);
        $this->assertNotNull($note->fresh()->accounted_at);
        $this->assertSame(119.0, (float) $voucher->total_debit);
        $this->assertSame(119.0, (float) $voucher->total_credit);
        $this->assertDatabaseCount('accounting_voucher_lines', 2);
        $this->get(route('accounting.vouchers.index', ['preview' => $voucher->id]))
            ->assertOk()
            ->assertSeeText('Comprobante contable · CONT-NC-MANUAL-001');
        $this->get(route('commercial-documents.customer-credit-notes'))
            ->assertSeeText('Ver contabilización')
            ->assertSee(route('accounting.vouchers.accounting', $voucher), false);
    }

    public function test_balanced_voucher_with_a_different_total_does_not_account_the_note(): void
    {
        $this->authenticateWithCompany();
        $note = $this->createNote('customer_credit_note');
        [$debitAccount, $creditAccount] = $this->createAccounts();
        $payload = $this->voucherPayload($note, $debitAccount, $creditAccount);
        $payload['lines'][0]['debit'] = 100;
        $payload['lines'][1]['credit'] = 100;

        $this->from(route('accounting.vouchers.index', ['commercial_document_id' => $note->id]))
            ->post(route('accounting.vouchers.store'), $payload)
            ->assertRedirect(route('accounting.vouchers.index', ['commercial_document_id' => $note->id]))
            ->assertSessionHasErrors('lines');

        $this->assertSame('draft', $note->fresh()->status);
        $this->assertDatabaseCount('accounting_vouchers', 0);
    }

    public function test_a_note_cannot_be_accounted_twice(): void
    {
        $this->authenticateWithCompany();
        $note = $this->createNote('supplier_debit_note');
        [$debitAccount, $creditAccount] = $this->createAccounts();
        $payload = $this->voucherPayload($note, $debitAccount, $creditAccount, 'nota_debito_proveedor');

        $this->post(route('accounting.vouchers.store'), $payload)->assertSessionHasNoErrors();
        $voucher = AccountingVoucher::query()->where('commercial_document_id', $note->id)->firstOrFail();
        $this->get(route('commercial-documents.supplier-debit-notes'))
            ->assertSeeText('Ver contabilización')
            ->assertSee(route('accounting.vouchers.accounting', $voucher), false);

        $payload['consecutive'] = 'CONT-ND-MANUAL-002';
        $this->post(route('accounting.vouchers.store'), $payload)->assertStatus(409);

        $this->assertDatabaseCount('accounting_vouchers', 1);
        $this->assertDatabaseCount('accounting_voucher_lines', 2);
    }

    public function test_new_note_types_can_be_linked_to_their_accounting_vouchers(): void
    {
        $this->authenticateWithCompany();
        [$debitAccount, $creditAccount] = $this->createAccounts();

        foreach (['customer_debit_note' => 'nota_debito_cliente', 'supplier_credit_note' => 'nota_credito_proveedor'] as $documentType => $voucherType) {
            $note = $this->createNote($documentType);
            $payload = $this->voucherPayload($note, $debitAccount, $creditAccount, $voucherType);
            $payload['consecutive'] = 'CONT-'.$voucherType;
            $this->post(route('accounting.vouchers.store'), $payload)->assertSessionHasNoErrors();
            $this->assertDatabaseHas('accounting_vouchers', [
                'commercial_document_id' => $note->id, 'voucher_type' => $voucherType,
            ]);
            $this->assertSame('accounted', $note->fresh()->status);
        }
    }

    public function test_another_companys_note_cannot_be_opened_or_accounted(): void
    {
        $this->authenticateWithCompany();
        $otherCompany = Company::factory()->create();
        $note = $this->createNote('customer_credit_note', $otherCompany);

        $this->get(route('accounting.vouchers.index', ['commercial_document_id' => $note->id]))->assertNotFound();
        $this->post(route('accounting.vouchers.store'), ['commercial_document_id' => $note->id])->assertNotFound();
        $this->assertDatabaseCount('accounting_vouchers', 0);
    }

    private function authenticateWithCompany(): Company
    {
        $company = Company::factory()->create();
        $user = User::factory()->create();
        $user->companies()->attach($company->id, ['role' => 'admin']);
        $this->actingAs($user)->withSession(['company_id' => $company->id]);

        return $company;
    }

    private function closeOctober(Company $company): void
    {
        AccountingPeriod::create([
            'company_id' => $company->id,
            'period_type' => 'month',
            'period_key' => '2026-10',
            'period_start' => '2026-10-01',
            'period_end' => '2026-10-31',
            'status' => 'closed',
            'locked_modules' => ['purchases', 'income', 'expenses', 'bank'],
            'closed_at' => now(),
        ]);
    }

    private function createNote(string $type, ?Company $company = null): CommercialDocument
    {
        $company ??= Company::query()->whereKey(session('company_id'))->firstOrFail();

        return CommercialDocument::create([
            'company_id' => $company->id,
            'document_type' => $type,
            'consecutive' => $type === 'customer_credit_note' ? 'NC-MANUAL-001' : 'ND-MANUAL-001',
            'status' => 'draft',
            'third_party_name' => 'Tercero de prueba',
            'document_date' => '2026-09-26',
            'subtotal' => 100,
            'iva_total' => 19,
            'total' => 119,
        ]);
    }

    private function createAccount(string $code, string $name, int $class, string $nature = 'debit'): ChartOfAccount
    {
        return ChartOfAccount::create([
            'code' => $code,
            'name' => $name,
            'class' => $class,
            'nature' => $nature,
            'allows_posting' => true,
            'active' => true,
        ]);
    }

    private function createAccounts(): array
    {
        return [
            ChartOfAccount::create([
                'code' => '9911',
                'name' => 'Cuenta débito de prueba',
                'class' => 1,
                'nature' => 'debit',
                'allows_posting' => true,
                'active' => true,
            ]),
            ChartOfAccount::create([
                'code' => '9912',
                'name' => 'Cuenta crédito de prueba',
                'class' => 4,
                'nature' => 'credit',
                'allows_posting' => true,
                'active' => true,
            ]),
        ];
    }

    private function voucherPayload(CommercialDocument $note, ChartOfAccount $debitAccount, ChartOfAccount $creditAccount, string $voucherType = 'nota_credito_cliente'): array
    {
        return [
            'commercial_document_id' => $note->id,
            'voucher_type' => $voucherType,
            'voucher_date' => '2026-09-26',
            'consecutive' => 'CONT-'.$note->consecutive,
            'third_party' => $note->third_party_name,
            'description' => 'Contabilización manual '.$note->consecutive,
            'lines' => [
                ['chart_of_account_id' => $debitAccount->id, 'detail' => 'Débito manual', 'debit' => 119, 'credit' => 0],
                ['chart_of_account_id' => $creditAccount->id, 'detail' => 'Crédito manual', 'debit' => 0, 'credit' => 119],
            ],
        ];
    }
}
