<?php

use App\Http\Controllers\AccountingVoucherController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\BankReconciliationController;
use App\Http\Controllers\BulkOperationController;
use App\Http\Controllers\CashRegisterController;
use App\Http\Controllers\ChartOfAccountController;
use App\Http\Controllers\CommercialDocumentController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\FinancialReportController;
use App\Http\Controllers\FinancialStatementsController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\ReportCenterController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RetentionCertificateController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\SupportDocumentController;
use App\Http\Controllers\ThirdPartyController;
use Illuminate\Support\Facades\Route;

// RUTA MAESTRA: abre el tablero de módulos
Route::get('/', function () {
    return redirect()->route('dashboard');
});

// TABLERO PRINCIPAL
Route::get('/dashboard', function () {
    $companies = auth()->check() ? auth()->user()->companies()->where('active', true)->orderBy('name')->get() : collect();

    return view('dashboard', compact('companies'));
})->name('dashboard');

Route::post('/empresa/cambiar', [CompanyController::class, 'switch'])->middleware('auth')->name('company.switch');

Route::middleware(['auth', 'company'])->group(function () {
    Route::get('/arqueo-caja', [CashRegisterController::class, 'index'])->name('cash-register.index');
    Route::get('/arqueo-caja/facturas-proveedor', [CashRegisterController::class, 'supplierInvoices'])->name('cash-register.supplier-invoices');
    Route::middleware('module:cash-register')->group(function () {
        Route::post('/arqueo-caja/apertura', [CashRegisterController::class, 'open'])->name('cash-register.open');
        Route::post('/arqueo-caja/{cashRegisterSession}/cierre', [CashRegisterController::class, 'close'])->name('cash-register.close');
        Route::post('/arqueo-caja/{cashRegisterSession}/facturas-diarias', [CashRegisterController::class, 'importDailySales'])->name('cash-register.daily-sales.import');
        Route::patch('/arqueo-caja/{cashRegisterSession}/facturas-diarias/{movement}/inclusion', [CashRegisterController::class, 'setDailySaleMovementIncluded'])->name('cash-register.daily-sales.include');
        Route::post('/arqueo-caja/lotes/liquidar', [CashRegisterController::class, 'settleBatch'])->name('cash-register.settle-batch');
        Route::post('/arqueo-caja/rutas/{route}/facturas', [CashRegisterController::class, 'attachInvoice'])->name('cash-register.attach-invoice');
        Route::patch('/arqueo-caja/rutas/{route}/fecha', [CashRegisterController::class, 'reschedule'])->name('cash-register.reschedule');
        Route::post('/arqueo-caja/cartera', [CashRegisterController::class, 'collectReceivable'])->name('cash-register.collect-receivable');
        Route::post('/arqueo-caja/{cashRegisterSession}/abonos-proveedor', [CashRegisterController::class, 'storeSupplierPayment'])->name('cash-register.supplier-payments.store');
        Route::post('/arqueo-caja/{cashRegisterSession}/gastos', [CashRegisterController::class, 'storeExpense'])->name('cash-register.expenses.store');
    });
    Route::get('/cotizaciones', [CommercialDocumentController::class, 'index'])->defaults('documentType', 'quotation')->name('commercial-documents.quotations');
    Route::post('/cotizaciones', [CommercialDocumentController::class, 'store'])->defaults('documentType', 'quotation')->name('commercial-documents.quotations.store');
    Route::get('/ordenes-venta', [CommercialDocumentController::class, 'index'])->defaults('documentType', 'sales_order')->name('commercial-documents.sales-orders');
    Route::post('/ordenes-venta', [CommercialDocumentController::class, 'store'])->defaults('documentType', 'sales_order')->name('commercial-documents.sales-orders.store');
    Route::get('/remisiones', [CommercialDocumentController::class, 'index'])->defaults('documentType', 'remission')->name('commercial-documents.remissions');
    Route::post('/remisiones', [CommercialDocumentController::class, 'store'])->defaults('documentType', 'remission')->name('commercial-documents.remissions.store');
    Route::get('/ordenes-compra', [CommercialDocumentController::class, 'index'])->defaults('documentType', 'purchase_order')->name('commercial-documents.purchase-orders');
    Route::post('/ordenes-compra', [CommercialDocumentController::class, 'store'])->defaults('documentType', 'purchase_order')->name('commercial-documents.purchase-orders.store');
    Route::get('/notas-credito-clientes', [CommercialDocumentController::class, 'index'])->defaults('documentType', 'customer_credit_note')->name('commercial-documents.customer-credit-notes');
    Route::get('/notas-debito-clientes', [CommercialDocumentController::class, 'index'])->defaults('documentType', 'customer_credit_note')->name('commercial-documents.customer-debit-notes');
    Route::post('/notas-credito-clientes', [CommercialDocumentController::class, 'store'])->defaults('documentType', 'customer_credit_note')->name('commercial-documents.customer-credit-notes.store');
    Route::get('/notas-debito-proveedores', [CommercialDocumentController::class, 'index'])->defaults('documentType', 'supplier_debit_note')->name('commercial-documents.supplier-debit-notes');
    Route::get('/notas-credito-proveedores', [CommercialDocumentController::class, 'index'])->defaults('documentType', 'supplier_debit_note')->name('commercial-documents.supplier-credit-notes');
    Route::post('/notas-debito-proveedores', [CommercialDocumentController::class, 'store'])->defaults('documentType', 'supplier_debit_note')->name('commercial-documents.supplier-debit-notes.store');
    Route::patch('/documentos-comerciales/{document}/consecutivo', [CommercialDocumentController::class, 'updateConsecutive'])->name('commercial-documents.consecutive');
    Route::post('/documentos-comerciales/{document}/correo', [CommercialDocumentController::class, 'email'])->name('commercial-documents.email');
    Route::post('/documentos-comerciales/{document}/dian', [CommercialDocumentController::class, 'sendToDian'])->name('commercial-documents.dian');
    Route::get('/documentos-comerciales/{document}/estado-cuenta', [CommercialDocumentController::class, 'statement'])->name('commercial-documents.statement');
    Route::post('/documentos-comerciales/{document}/convertir', [CommercialDocumentController::class, 'convert'])->name('commercial-documents.convert');
    Route::get('/documentos-comerciales/{document}/imprimir', [CommercialDocumentController::class, 'print'])->name('commercial-documents.print');
    Route::get('/documentos-comerciales/{document}/descargar', [CommercialDocumentController::class, 'download'])->name('commercial-documents.download');
    Route::get('/reportes', [ReportCenterController::class, 'index'])->name('reports.index');
    Route::get('/reportes/caja-bancos', [ReportCenterController::class, 'cashBank'])->name('reports.cash-bank');
    Route::get('/reportes/certificados-retencion', [ReportCenterController::class, 'certificates'])->name('reports.certificates');
    Route::post('/reportes/certificados-retencion/enviar', [ReportCenterController::class, 'sendCertificate'])->name('reports.certificates.send');
    Route::post('/reportes/certificados-retencion/solicitar', [ReportCenterController::class, 'requestCertificate'])->name('reports.certificates.request');
    Route::get('/reportes/listado', [ReportController::class, 'index'])->name('reports.list');
    Route::get('/reportes/impuestos', [ReportController::class, 'taxes'])->name('reports.taxes');
    Route::get('/reportes/impuestos/excel', [ReportController::class, 'taxesExcel'])->name('reports.taxes.excel');
    Route::get('/reportes/excel', [ReportController::class, 'excel'])->name('reports.excel');
    Route::get('/reportes/pdf', [ReportController::class, 'pdf'])->name('reports.pdf');
    Route::get('/reportes/estados-financieros', [FinancialStatementsController::class, 'index'])->name('reports.financial-statements.index');
    Route::get('/reportes/estados-financieros/excel', [FinancialStatementsController::class, 'excel'])->name('reports.financial-statements.excel');
    Route::get('/reportes/estados-financieros/pdf', [FinancialStatementsController::class, 'pdf'])->name('reports.financial-statements.pdf');
    Route::get('/reportes/financieros/{report}', [FinancialReportController::class, 'show'])->name('reports.financial.show');
    Route::get('/reportes/financieros/{report}/excel', [FinancialReportController::class, 'excel'])->name('reports.financial.excel');
    Route::get('/reportes/caja-bancos-avanzado', [FinancialReportController::class, 'cashBanks'])->name('reports.cash-banks');
    Route::get('/reportes/caja-bancos-avanzado/excel', [FinancialReportController::class, 'cashBanksExcel'])->name('reports.cash-banks.excel');
    Route::middleware('module:retention-certificates')->group(function () {
        Route::post('/certificados-retencion/generar', [RetentionCertificateController::class, 'generate'])->name('retention-certificates.generate');
        Route::patch('/certificados-retencion/{certificate}', [RetentionCertificateController::class, 'update'])->name('retention-certificates.update');
        Route::post('/certificados-retencion/{certificate}/enviar', [RetentionCertificateController::class, 'send'])->name('retention-certificates.send');
        Route::post('/certificados-retencion/enviar-todos', [RetentionCertificateController::class, 'sendAll'])->name('retention-certificates.send-all');
        Route::delete('/certificados-retencion/{certificate}', [RetentionCertificateController::class, 'destroy'])->name('retention-certificates.destroy');
    });
    Route::get('/certificados-retencion/{certificate}/documento', [RetentionCertificateController::class, 'download'])->name('retention-certificates.download');
    Route::get('/certificados-retencion/{certificate}/editar', [RetentionCertificateController::class, 'edit'])->name('retention-certificates.edit');
    // Cable 1: El cargador robotizado del XML de la DIAN (En singular impecable)
    Route::post('/purchases/import-xml', [PurchaseController::class, 'importXML'])->name('purchases.import-xml');

    // Cable 2: El módulo general de gestión de compras avanzado rosa
    Route::resource('purchases', PurchaseController::class);
    Route::get('/bancos/conciliacion', [BankReconciliationController::class, 'index'])->name('bank-reconciliation.index');
    Route::post('/bancos/conciliacion/importar', [BankReconciliationController::class, 'import'])->name('bank-reconciliation.import');
    Route::post('/bancos/conciliacion/{statement}/conciliar', [BankReconciliationController::class, 'reconcile'])->name('bank-reconciliation.reconcile');
    Route::delete('/bancos/conciliacion/{statement}/desconciliar', [BankReconciliationController::class, 'unmatch'])->name('bank-reconciliation.unmatch');
    Route::get('/bancos/conciliacion/{statement}/sugerencias', [BankReconciliationController::class, 'suggestions'])->name('bank-reconciliation.suggestions');
    Route::get('/pos', [PosController::class, 'index'])->name('pos.index');
    Route::get('/operaciones-masivas', [BulkOperationController::class, 'index'])->name('bulk-operations.index');
    Route::post('/operaciones-masivas/imprimir', [BulkOperationController::class, 'print'])->name('bulk-operations.print');
    Route::post('/operaciones-masivas/descargar', [BulkOperationController::class, 'download'])->name('bulk-operations.download');
    Route::post('/operaciones-masivas/correo', [BulkOperationController::class, 'email'])->name('bulk-operations.email');
    Route::post('/operaciones-masivas/dian', [BulkOperationController::class, 'dian'])->name('bulk-operations.dian');
    Route::post('/pos', [PosController::class, 'store'])->name('pos.store');
    Route::get('/ventas', [SaleController::class, 'index'])->name('sales.index');
    Route::post('/ventas', [SaleController::class, 'store'])->name('sales.store');
    Route::post('/ventas/{sale}/correo', [SaleController::class, 'email'])->name('sales.email');
    Route::get('/ventas/{sale}/xml', [SaleController::class, 'xml'])->name('sales.xml');
    Route::resource('items', ItemController::class)->except('show');
    Route::post('/items/{item}/stock', [ItemController::class, 'adjustStock'])->name('items.stock');
    Route::get('/comprobantes', [AccountingVoucherController::class, 'index'])->name('accounting.vouchers.index');
    Route::post('/comprobantes', [AccountingVoucherController::class, 'store'])->name('accounting.vouchers.store');
    Route::delete('/comprobantes/{voucher}', [AccountingVoucherController::class, 'destroy'])->name('accounting.vouchers.destroy');
    Route::get('/comprobantes/{voucher}/contabilizacion', [AccountingVoucherController::class, 'accounting'])->name('accounting.vouchers.accounting');
    Route::get('/comprobantes/{voucher}/estado-cuenta', [AccountingVoucherController::class, 'statement'])->name('accounting.vouchers.statement');
    Route::post('/comprobantes/{voucher}/correo', [AccountingVoucherController::class, 'email'])->name('accounting.vouchers.email');
    Route::get('/puc', [ChartOfAccountController::class, 'index'])->name('accounting.puc.index');
    Route::post('/puc', [ChartOfAccountController::class, 'store'])->name('accounting.puc.store');
    Route::put('/puc/{account}', [ChartOfAccountController::class, 'update'])->name('accounting.puc.update');
    Route::get('/compras-rosa', fn () => redirect()->route('purchases.index'));
    Route::get('/documento-soporte', [SupportDocumentController::class, 'index'])->name('support-documents.index');
    Route::post('/documento-soporte', [SupportDocumentController::class, 'store'])->name('support-documents.store');
    Route::get('/documento-soporte/{document}/xml', [SupportDocumentController::class, 'xml'])->name('support-documents.xml');
    Route::post('/documento-soporte/{document}/correo', [SupportDocumentController::class, 'email'])->name('support-documents.email');
    Route::get('/terceros', [ThirdPartyController::class, 'index'])->name('third-parties.index');
    Route::get('/terceros/buscar', [ThirdPartyController::class, 'search'])->name('third-parties.search');
    Route::post('/terceros', [ThirdPartyController::class, 'store'])->name('third-parties.store');
    Route::put('/terceros/{thirdParty}', [ThirdPartyController::class, 'update'])->name('third-parties.update');
    Route::patch('/terceros/{thirdParty}/estado', [ThirdPartyController::class, 'toggleActive'])->name('third-parties.toggle-active');
    Route::post('/terceros/contratos', [ThirdPartyController::class, 'storeContract'])->name('employee-contracts.store');
    Route::patch('/terceros/contratos/{contract}/estado', [ThirdPartyController::class, 'toggleContract'])->name('employee-contracts.toggle-active');
    Route::get('/nomina', [PayrollController::class, 'index'])->name('payroll.index');
    Route::post('/nomina/calcular', [PayrollController::class, 'calculate'])->name('payroll.calculate');
    Route::post('/nomina/lineas/{line}/correo', [PayrollController::class, 'email'])->name('payroll.email');
    Route::get('/administracion', [AdminController::class, 'index'])->name('admin.index');
    Route::post('/administracion/empresas', [AdminController::class, 'storeCompany'])->name('admin.companies.store');
    Route::post('/administracion/miembros', [AdminController::class, 'addMember'])->name('admin.members.store');
    Route::put('/administracion/miembros/{user}/rol', [AdminController::class, 'updateRole'])->name('admin.members.role');
});

require __DIR__.'/auth.php';
