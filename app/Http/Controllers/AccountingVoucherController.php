<?php

namespace App\Http\Controllers;

use App\Models\AccountingVoucher;
use App\Models\AccountingVoucherLine;
use App\Models\BankStatement;
use App\Models\CashRegisterMovement;
use App\Models\ChartOfAccount;
use App\Models\CommercialDocument;
use App\Models\Company;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\PayrollLine;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SupportDocument;
use App\Models\ThirdParty;
use App\Services\AccountingEntryService;
use App\Services\AccountingPeriodService;
use App\Support\SpreadsheetReader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class AccountingVoucherController extends Controller
{
    public const VOUCHER_TYPES = [
        'egreso' => 'Egreso / Gasto',
        'recibo_caja' => 'Recibo de caja',
        'ajuste_contable' => 'Ajuste contable',
        'nomina' => 'Nómina',
        'seguridad_social' => 'Pago de seguridad social',
        'provision_empleados' => 'Provisión de empleados',
        'nota_credito_cliente' => 'Nota crédito cliente',
        'nota_credito_proveedor' => 'Nota crédito proveedor',
        'nota_debito_cliente' => 'Nota débito cliente',
        'nota_debito_proveedor' => 'Nota débito proveedor',
        'saldos_iniciales' => 'Saldos iniciales',
    ];

    /**
     * Prefijos para el consecutivo interno de control (no son resoluciones DIAN).
     *
     * @var array<string, string>
     */
    private const CONSECUTIVE_PREFIXES = [
        'egreso' => 'EG',
        'recibo_caja' => 'RC',
        'ajuste_contable' => 'AJ',
        'nomina' => 'NOM',
        'seguridad_social' => 'SS',
        'provision_empleados' => 'PROV',
        'nota_credito_cliente' => 'NCC',
        'nota_credito_proveedor' => 'NCP',
        'nota_debito_cliente' => 'NDC',
        'nota_debito_proveedor' => 'NDP',
        'saldos_iniciales' => 'SI',
    ];

    public function __construct(
        private readonly AccountingEntryService $accountingEntryService,
        private readonly AccountingPeriodService $periodService,
    ) {}

    /**
     * Genera el siguiente consecutivo interno (solo control, no requiere resolución DIAN).
     */
    public static function nextInternalConsecutive(string $voucherType): string
    {
        $prefix = self::CONSECUTIVE_PREFIXES[$voucherType] ?? strtoupper(substr($voucherType, 0, 3));
        $count = AccountingVoucher::query()->where('voucher_type', $voucherType)->count();

        return sprintf('%s-%05d', $prefix, $count + 1);
    }

    public function index(Request $request)
    {
        $fixedVoucherType = $request->route('voucherType');
        $commercialDocument = null;
        $voucherPrefill = [];
        $selectedVoucherId = $request->integer('preview') ?: $request->session()->get('preview_voucher_id');
        $selectedVoucher = $selectedVoucherId
            ? AccountingVoucher::with(['lines.account', 'creator'])
                ->when($fixedVoucherType, fn ($query) => $query->where('voucher_type', $fixedVoucherType))
                ->findOrFail($selectedVoucherId)
            : null;

        if ($request->filled('commercial_document_id')) {
            $commercialDocument = CommercialDocument::query()->findOrFail($request->integer('commercial_document_id'));
            $noteVoucherType = match ($commercialDocument->document_type) {
                'customer_credit_note' => 'nota_credito_cliente',
                'customer_debit_note' => 'nota_debito_cliente',
                'supplier_credit_note' => 'nota_credito_proveedor',
                'supplier_debit_note' => 'nota_debito_proveedor',
                default => abort(404),
            };

            if ($commercialDocument->accountingVoucher) {
                return redirect()->route('accounting.vouchers.accounting', $commercialDocument->accountingVoucher);
            }

            abort_if($commercialDocument->status !== 'draft', 409);

            $voucherPrefill = [
                'voucher_type' => $noteVoucherType,
                'voucher_date' => $commercialDocument->document_date->toDateString(),
                'consecutive' => 'CONT-'.$commercialDocument->consecutive,
                'third_party' => $commercialDocument->third_party_name,
                'description' => 'Contabilización manual de '.$commercialDocument->consecutive,
                'amount' => number_format((float) $commercialDocument->total, 2, '.', ''),
            ];
        } elseif ($request->filled('third_party_id') || $request->filled('subject')) {
            // Acceso directo de "Nota de ajuste" desde terceros, productos o nómina.
            $thirdParty = $request->filled('third_party_id')
                ? ThirdParty::find($request->integer('third_party_id'))
                : null;
            $subject = $thirdParty?->name ?? trim((string) $request->string('subject'));

            $voucherPrefill = [
                'voucher_type' => 'ajuste_contable',
                'voucher_date' => now()->toDateString(),
                'consecutive' => self::nextInternalConsecutive('ajuste_contable'),
                'third_party' => $thirdParty?->name ?? '',
                'description' => 'Ajuste contable'.($subject !== '' ? ' para '.$subject : ''),
            ];
        }

        $accounts = ChartOfAccount::where('active', true)
            ->where('allows_posting', true)
            ->orderBy('code')
            ->get();
        $vouchers = AccountingVoucher::with(['creator', 'lines.account'])
            ->when($fixedVoucherType, fn ($query) => $query->where('voucher_type', $fixedVoucherType))
            ->latest()
            ->take(20)
            ->get();
        $customers = ThirdParty::where('is_customer', true)->where('active', true)->orderBy('name')->get();
        $suppliers = ThirdParty::where('is_supplier', true)->where('active', true)->orderBy('name')->get();
        $employees = ThirdParty::where('is_employee', true)->where('active', true)->orderBy('name')->get();
        $voucherType = $fixedVoucherType;
        $voucherTypeLabel = $fixedVoucherType ? (self::VOUCHER_TYPES[$fixedVoucherType] ?? $fixedVoucherType) : null;
        $nextConsecutive = $fixedVoucherType ? self::nextInternalConsecutive($fixedVoucherType) : null;
        $taxOptions = $this->taxRateOptions();

        return view('accounting.vouchers.index', compact('accounts', 'vouchers', 'customers', 'suppliers', 'employees', 'commercialDocument', 'voucherPrefill', 'voucherType', 'voucherTypeLabel', 'nextConsecutive', 'selectedVoucher', 'taxOptions'));
    }

    /**
     * @return array{retefuente_purchase: list<array{label: string, rate: float}>, retefuente_sale: list<array{label: string, rate: float}>, reteiva: list<array{label: string, rate: float}>, ica: list<array{label: string, rate: float}>}
     */
    private function taxRateOptions(): array
    {
        $toOptions = fn (array $concepts): array => collect($concepts)
            ->reject(fn (array $concept, string $key): bool => $key === 'none' || $key === 'vat' || (float) $concept['rate'] <= 0)
            ->map(fn (array $concept): array => ['label' => $concept['label'], 'rate' => round((float) $concept['rate'] * 100, 4)])
            ->values()
            ->all();
        $icaPerThousand = (float) (Company::query()->whereKey(session('company_id'))->value('ica_rate_per_thousand') ?? 0);

        return [
            'retefuente_purchase' => $toOptions(config('colombia_withholdings.concepts', [])),
            'retefuente_sale' => $toOptions(config('colombia_withholdings.sales_concepts', [])),
            'reteiva' => [['label' => 'Retención de IVA (15% del IVA)', 'rate' => 15.0]],
            'ica' => $icaPerThousand > 0
                ? [['label' => 'ICA tarifa de la empresa ('.rtrim(rtrim(number_format($icaPerThousand, 2, '.', ''), '0'), '.').' por mil)', 'rate' => round($icaPerThousand / 10, 4)]]
                : [],
        ];
    }

    public function openBalances(Request $request): JsonResponse
    {
        $data = $request->validate([
            'chart_of_account_id' => ['required', 'integer', Rule::exists('chart_of_accounts', 'id')->where('company_id', (int) session('company_id'))],
            'third_party' => ['nullable', 'string', 'max:255'],
            'voucher_type' => ['nullable', Rule::in(array_keys(self::VOUCHER_TYPES))],
        ]);
        $account = ChartOfAccount::query()->findOrFail($data['chart_of_account_id']);
        $thirdParty = filled($data['third_party'] ?? null) ? ThirdParty::query()->where('name', $data['third_party'])->first() : null;
        abort_if(filled($data['third_party'] ?? null) && ! $thirdParty, 404, 'El tercero no pertenece a la empresa activa.');

        $code = (string) $account->code;
        $voucherType = $data['voucher_type'] ?? 'ajuste_contable';
        $money = fn (float $amount): string => number_format($amount, 2, ',', '.');
        $rows = collect();

        if (str_starts_with($code, '1305') && $voucherType === 'recibo_caja' && (! $thirdParty || $thirdParty->is_customer)) {
            $rows = Sale::query()
                ->when($thirdParty, fn ($query) => $query->where('customer_name', $thirdParty->name))
                ->with(['payments', 'creditNotes', 'debitNotes'])
                ->orderBy('sale_date')
                ->orderBy('id')
                ->get()
                ->map(function (Sale $sale) use ($money): ?array {
                    $balance = $sale->balanceDue((float) $sale->total);

                    return $balance <= 0 ? null : [
                        'source' => 'sale',
                        'source_id' => $sale->id,
                        'third_party' => $sale->customer_name,
                        'label' => $sale->invoice_number.' · '.$sale->customer_name.' · '.$sale->sale_date->format('d/m/Y').' · Saldo $'.$money($balance),
                        'detail' => 'Aplicación a factura '.$sale->invoice_number,
                        'amount' => $balance,
                        'side' => 'credit',
                    ];
                })->filter()->values();
        } elseif (in_array(substr($code, 0, 4), ['2205', '2335'], true) && $voucherType === 'egreso' && (! $thirdParty || $thirdParty->is_supplier)) {
            $purchaseRows = Purchase::query()
                ->when($thirdParty, fn ($query) => $query->where('provider', $thirdParty->name))
                ->with(['payments', 'adjustmentNotes'])
                ->orderBy('purchase_date')
                ->orderBy('id')
                ->get()
                ->map(function (Purchase $purchase) use ($money): ?array {
                    $balance = $purchase->balanceDue((float) $purchase->total_pagar);

                    return $balance <= 0 ? null : [
                        'source' => 'purchase',
                        'source_id' => $purchase->id,
                        'third_party' => $purchase->provider,
                        'label' => $purchase->invoice_number.' · '.$purchase->provider.' · '.$purchase->purchase_date->format('d/m/Y').' · Saldo $'.$money($balance),
                        'detail' => 'Aplicación a factura de compra '.$purchase->invoice_number,
                        'amount' => $balance,
                        'side' => 'debit',
                    ];
                })->filter();
            $supportRows = SupportDocument::query()
                ->when($thirdParty, fn ($query) => $query->where('third_party_id', $thirdParty->id))
                ->with(['payments', 'supplier'])
                ->orderBy('document_date')
                ->orderBy('id')
                ->get()
                ->map(function (SupportDocument $document) use ($money): ?array {
                    $balance = $document->balanceDue((float) $document->total);

                    return $balance <= 0 ? null : [
                        'source' => 'support_document',
                        'source_id' => $document->id,
                        'third_party' => $document->supplier?->name,
                        'label' => $document->consecutive.' · '.$document->supplier?->name.' · '.$document->document_date->format('d/m/Y').' · Saldo $'.$money($balance),
                        'detail' => 'Aplicación a documento soporte '.$document->consecutive,
                        'amount' => $balance,
                        'side' => 'debit',
                    ];
                })->filter();
            $rows = $purchaseRows->concat($supportRows)->values();
        } elseif (str_starts_with($code, '2505') && $voucherType === 'egreso' && (! $thirdParty || $thirdParty->is_employee)) {
            $payrollLines = PayrollLine::query()
                ->when($thirdParty, fn ($query) => $query->where('third_party_id', $thirdParty->id))
                ->whereHas('payrollRun', fn ($query) => $query->whereNotNull('accounting_voucher_id'))
                ->with(['payrollRun', 'employee'])
                ->orderBy('id')
                ->get();
            $paidByEmployee = AccountingVoucherLine::query()
                ->where('chart_of_account_id', $account->id)
                ->whereHas('voucher', fn ($query) => $query->where('voucher_type', 'egreso')->whereNotNull('third_party'))
                ->with('voucher:id,third_party')
                ->get()
                ->groupBy(fn (AccountingVoucherLine $line) => $line->voucher->third_party)
                ->map(fn ($lines) => (float) $lines->sum('debit') - (float) $lines->sum('credit'));

            $rows = $payrollLines->map(function (PayrollLine $line) use (&$paidByEmployee, $money): ?array {
                $name = $line->employee?->name;
                $paid = (float) ($paidByEmployee[$name] ?? 0);
                $deduction = min((float) $line->net_pay, max(0, $paid));
                $paidByEmployee[$name] = $paid - $deduction;
                $balance = round((float) $line->net_pay - $deduction, 2);

                return $balance <= 0 ? null : [
                    'source' => 'payroll_line',
                    'source_id' => $line->id,
                    'third_party' => $name,
                    'label' => 'Nómina '.$line->payrollRun->period.' · '.$name.' · Saldo $'.$money($balance),
                    'detail' => 'Pago de nómina '.$line->payrollRun->period.' · '.$name,
                    'amount' => $balance,
                    'side' => 'debit',
                ];
            })->filter()->values();
        } elseif ($thirdParty) {
            $isDebitNature = in_array($account->nature, ['debit', 'debito'], true);
            $balance = (float) AccountingVoucherLine::query()
                ->where('chart_of_account_id', $account->id)
                ->whereHas('voucher', fn ($query) => $query->where('third_party', $thirdParty->name))
                ->selectRaw('COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0) as balance')
                ->value('balance');
            $normalBalance = $isDebitNature ? $balance : -$balance;
            if (abs($normalBalance) >= 0.01) {
                $rows->push([
                    'source' => 'ledger',
                    'source_id' => null,
                    'third_party' => $thirdParty->name,
                    'label' => ($normalBalance > 0 ? 'Saldo pendiente' : 'Saldo a favor').' · '.$account->code.' · $'.$money(abs($normalBalance)),
                    'detail' => 'Saldo contable '.$account->code.' · '.$thirdParty->name,
                    'amount' => abs($normalBalance),
                    'side' => $normalBalance > 0 ? ($isDebitNature ? 'credit' : 'debit') : ($isDebitNature ? 'debit' : 'credit'),
                ]);
            }
        }

        return response()->json(['data' => $rows]);
    }

    public function store(Request $request)
    {
        $fixedVoucherType = $request->route('voucherType');
        if ($fixedVoucherType) {
            $request->merge(['voucher_type' => $fixedVoucherType]);
        }

        $commercialDocument = null;
        if ($request->filled('commercial_document_id') && filter_var($request->input('commercial_document_id'), FILTER_VALIDATE_INT) !== false) {
            $commercialDocument = CommercialDocument::query()->findOrFail($request->integer('commercial_document_id'));
        }

        $data = $request->validate([
            'voucher_type' => ['required', Rule::in(array_keys(self::VOUCHER_TYPES))],
            'voucher_date' => 'required|date',
            'consecutive' => [$fixedVoucherType ? 'nullable' : 'required', 'string', 'max:50', Rule::unique('accounting_vouchers', 'consecutive')->where('company_id', session('company_id'))],
            'commercial_document_id' => ['nullable', 'integer', Rule::requiredIf(in_array($request->input('voucher_type'), ['nota_credito_cliente', 'nota_debito_proveedor'], true))],
            'third_party' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:2000',
            'lines' => 'required|array|min:2',
            'lines.*.chart_of_account_id' => 'required|exists:chart_of_accounts,id',
            'lines.*.detail' => 'nullable|string|max:255',
            'lines.*.debit' => 'nullable|numeric|min:0',
            'lines.*.credit' => 'nullable|numeric|min:0',
            'lines.*.source_type' => ['nullable', Rule::in(['sale', 'purchase', 'support_document', 'payroll_line'])],
            'lines.*.source_id' => ['nullable', 'integer', 'required_with:lines.*.source_type'],
        ]);
        foreach ($data['lines'] as $index => $line) {
            if (filled($line['source_type'] ?? null) !== filled($line['source_id'] ?? null)) {
                throw ValidationException::withMessages([
                    'lines.'.$index.'.source_id' => 'El documento origen debe estar completo.',
                ]);
            }
        }
        $module = $this->periodModule($data['voucher_type']);
        if ($module) {
            $this->periodService->assertWritable($module, $data['voucher_date']);
        }

        if ($fixedVoucherType) {
            $data['consecutive'] = self::nextInternalConsecutive($fixedVoucherType);
        }

        $lines = collect($data['lines']);

        $totalDebit = round($lines->sum(fn (array $line): float => (float) ($line['debit'] ?? 0)), 2);
        $totalCredit = round($lines->sum(fn (array $line): float => (float) ($line['credit'] ?? 0)), 2);
        if ($totalDebit <= 0 || $totalDebit !== $totalCredit) {
            return back()->withInput()->withErrors(['lines' => 'El comprobante debe cuadrar: débito y crédito deben ser iguales y mayores que cero.']);
        }

        if ($request->filled('commercial_document_id')) {
            $commercialDocument ??= CommercialDocument::query()->findOrFail($request->integer('commercial_document_id'));
            $expectedDocumentType = match ($data['voucher_type']) {
                'nota_credito_cliente' => 'customer_credit_note',
                'nota_debito_cliente' => 'customer_debit_note',
                'nota_credito_proveedor' => 'supplier_credit_note',
                'nota_debito_proveedor' => 'supplier_debit_note',
                default => abort(422, 'El comprobante indicado no admite una nota comercial.'),
            };

            abort_unless($commercialDocument->document_type === $expectedDocumentType, 422, 'El tipo de comprobante no corresponde a la nota.');
            abort_if($commercialDocument->status !== 'draft' || $commercialDocument->accountingVoucher()->exists(), 409);

            if (round($totalDebit, 2) !== round((float) $commercialDocument->total, 2)) {
                return back()->withInput()->withErrors(['lines' => 'El débito y el crédito deben coincidir con el total de la nota.']);
            }

        }

        $voucher = DB::transaction(function () use ($data, $lines, $commercialDocument): AccountingVoucher {
            $voucher = $this->accountingEntryService->post($data, $lines, $commercialDocument);
            $this->applyVoucherLineSources($voucher, $lines, $data['voucher_type']);

            return $voucher;
        });

        return $commercialDocument
            ? redirect()->route('accounting.vouchers.index', ['preview' => $voucher->id])->with('success', 'Nota contabilizada correctamente.')
            : back()->with('success', 'Comprobante contable guardado correctamente.')->with('preview_voucher_id', $voucher->id);
    }

    private function applyVoucherLineSources(AccountingVoucher $voucher, $lines, string $voucherType): void
    {
        $voucher->loadMissing('lines.account');
        $appliedPayrollLines = [];
        foreach ($lines as $line) {
            $sourceType = $line['source_type'] ?? null;
            $sourceId = $line['source_id'] ?? null;
            if (! $sourceType || ! $sourceId) {
                continue;
            }

            $account = ChartOfAccount::query()->findOrFail($line['chart_of_account_id']);
            $debit = round((float) ($line['debit'] ?? 0), 2);
            $credit = round((float) ($line['credit'] ?? 0), 2);
            $amount = 0.0;
            $payable = null;

            if ($sourceType === 'sale') {
                abort_unless($voucherType === 'recibo_caja' && str_starts_with($account->code, '1305') && $credit > 0, 422, 'Una factura de cliente debe aplicarse con crédito a cartera desde un recibo de caja.');
                $payable = Sale::query()->lockForUpdate()->findOrFail($sourceId);
                $amount = $credit;
            } elseif (in_array($sourceType, ['purchase', 'support_document'], true)) {
                abort_unless($voucherType === 'egreso' && in_array(substr($account->code, 0, 4), ['2205', '2335'], true) && $debit > 0, 422, 'Una deuda de proveedor debe aplicarse con débito a proveedores desde un egreso.');
                $payable = $sourceType === 'purchase'
                    ? Purchase::query()->lockForUpdate()->findOrFail($sourceId)
                    : SupportDocument::query()->lockForUpdate()->findOrFail($sourceId);
                $amount = $debit;
            } elseif ($sourceType === 'payroll_line') {
                abort_unless($voucherType === 'egreso' && str_starts_with($account->code, '2505') && $debit > 0, 422, 'El pago a empleado debe debitar la cuenta de salarios por pagar desde un egreso.');
                $payrollLine = PayrollLine::query()->with('payrollRun')->lockForUpdate()->findOrFail($sourceId);
                abort_unless($payrollLine->payrollRun?->accounting_voucher_id, 422, 'La nómina debe estar contabilizada antes de registrar su pago.');
                $employee = $payrollLine->employee;
                abort_unless($employee, 404);
                $employeeLines = PayrollLine::query()
                    ->where('third_party_id', $payrollLine->third_party_id)
                    ->whereHas('payrollRun', fn ($query) => $query->whereNotNull('accounting_voucher_id'))
                    ->orderBy('payroll_run_id')
                    ->orderBy('id')
                    ->get();
                $paid = (float) AccountingVoucherLine::query()
                    ->where('chart_of_account_id', $account->id)
                    ->whereHas('voucher', fn ($query) => $query->where('third_party', $employee->name)->where('voucher_type', 'egreso')->whereKeyNot($voucher->id))
                    ->selectRaw('COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0) as balance')
                    ->value('balance');
                $priorPayrollPayables = $employeeLines->takeWhile(fn (PayrollLine $candidate): bool => $candidate->id !== $payrollLine->id)->sum('net_pay');
                $paidForThisLine = max(0, (float) $paid - (float) $priorPayrollPayables);
                $alreadyAppliedInVoucher = $appliedPayrollLines[$payrollLine->id] ?? 0;
                $available = max(0, round((float) $payrollLine->net_pay - $paidForThisLine - $alreadyAppliedInVoucher, 2));
                abort_if($debit > $available, 422, 'El pago supera el saldo pendiente de esta línea de nómina.');
                $appliedPayrollLines[$payrollLine->id] = $alreadyAppliedInVoucher + $debit;
                $amount = $debit;
                $detail = trim((string) ($line['detail'] ?? ''));
                $expectedDetail = $employee->name;
                abort_unless($expectedDetail && str_contains(mb_strtolower($detail), mb_strtolower($expectedDetail)), 422, 'El detalle del pago debe identificar al empleado seleccionado.');
            }

            if ($payable) {
                $balance = match (true) {
                    $payable instanceof Purchase => $payable->balanceDue((float) $payable->total_pagar),
                    default => $payable->balanceDue((float) $payable->total),
                };
                abort_if($amount > $balance + 0.01, 422, 'El valor aplicado supera el saldo pendiente del documento.');

                $counterLine = $voucher->lines->first(fn (AccountingVoucherLine $voucherLine): bool => (int) $voucherLine->chart_of_account_id === (int) $account->id);
                $counterAmountSide = $sourceType === 'sale' ? 'credit' : 'debit';
                abort_unless((float) $counterLine?->{$counterAmountSide} >= $amount, 422, 'La línea contable vinculada debe cubrir el pago registrado.');
                $bankLine = $voucher->lines
                    ->first(fn (AccountingVoucherLine $voucherLine): bool => (int) $voucherLine->chart_of_account_id !== (int) $account->id
                        && str_starts_with($voucherLine->account?->code ?? '', '11'));
                $paymentMethodId = $bankLine
                    ? PaymentMethod::query()->where('chart_of_account_id', $bankLine->chart_of_account_id)->value('id')
                    : null;

                $payable->payments()->create([
                    'company_id' => (int) session('company_id'),
                    'amount' => $amount,
                    'payment_date' => $voucher->voucher_date->toDateString(),
                    'payment_method_id' => $paymentMethodId,
                    'method' => 'Comprobante '.$voucher->consecutive,
                    'notes' => 'Pago aplicado desde comprobante contable '.$voucher->consecutive,
                    'accounting_voucher_id' => $voucher->id,
                    'created_by' => auth()->id(),
                ]);
            }
        }
    }

    public function destroy(AccountingVoucher $voucher)
    {
        $module = $this->periodModule($voucher->voucher_type);
        if ($module) {
            $this->periodService->assertWritable($module, $voucher->voucher_date->toDateString());
        }

        abort_if($voucher->commercial_document_id, 409, 'No se puede eliminar un comprobante vinculado a una nota contabilizada.');
        DB::transaction(function () use ($voucher): void {
            $voucher = AccountingVoucher::query()->lockForUpdate()->findOrFail($voucher->id);
            $payments = Payment::query()->where('accounting_voucher_id', $voucher->id)->lockForUpdate()->get();
            $paymentIds = $payments->modelKeys();

            abort_if(
                BankStatement::query()->where('accounting_voucher_id', $voucher->id)->exists()
                    || ($paymentIds !== [] && BankStatement::query()->where('matched_type', 'payment')->whereIn('matched_id', $paymentIds)->exists())
                    || CashRegisterMovement::query()->where('accounting_voucher_id', $voucher->id)->exists()
                    || ($paymentIds !== [] && CashRegisterMovement::query()->whereIn('payment_id', $paymentIds)->exists()),
                409,
                'Este comprobante está vinculado a una conciliación o arqueo. Anúlalo desde ese módulo para conservar el historial.',
            );

            foreach ($payments as $payment) {
                $payment->update(['deleted_by' => auth()->id()]);
                $payment->delete();
            }

            $voucher->update(['deleted_by' => auth()->id()]);
            $voucher->delete();
        }, 3);

        return back()->with('success', 'Comprobante cancelado y conservado en auditoría. Los pagos vinculados se anularon y la cartera quedó restablecida.');
    }

    public function accounting(AccountingVoucher $voucher)
    {
        $voucher->load('lines.account', 'creator');
        $company = Company::find(session('company_id'));

        return view('accounting.vouchers.accounting', compact('voucher', 'company'));
    }

    public function edit(AccountingVoucher $voucher)
    {
        $voucher->load('lines.account');
        $linkedDocument = $this->hasLinkedDocument($voucher);
        $statements = BankStatement::query()->where('accounting_voucher_id', $voucher->id)->get();
        $lockedLines = $linkedDocument || $statements->contains(fn (BankStatement $statement): bool => $statement->matched_type !== 'manual');
        $accounts = ChartOfAccount::query()->where('active', true)->where('allows_posting', true)->orderBy('code')->get();
        $version = $this->voucherVersion($voucher);
        $payment = Payment::query()->where('accounting_voucher_id', $voucher->id)->first();

        return view('accounting.vouchers.edit', compact('voucher', 'accounts', 'version', 'lockedLines', 'payment'));
    }

    public function adjustPayment(Request $request, AccountingVoucher $voucher)
    {
        $data = $request->validate([
            'version' => 'required|string|size:64',
            'adjustment_total' => 'required|numeric|gt:0|decimal:0,2',
            'adjustment_account_id' => 'required|integer',
        ]);
        DB::transaction(function () use ($voucher, $data): void {
            $voucher = AccountingVoucher::query()->lockForUpdate()->findOrFail($voucher->id);
            $voucher->load('lines.account');
            abort_unless(hash_equals($this->voucherVersion($voucher), $data['version']), 409, 'El comprobante cambió. Vuelve a abrirlo antes de guardar.');
            $payments = Payment::query()->where('accounting_voucher_id', $voucher->id)->lockForUpdate()->get();
            if ($payments->count() !== 1) {
                throw ValidationException::withMessages(['adjustment_total' => 'El comprobante debe estar vinculado a un único pago.']);
            }
            $payment = $payments->first();
            $document = match ($payment->payable_type) {
                Sale::class => Sale::query()->lockForUpdate()->findOrFail($payment->payable_id),
                Purchase::class => Purchase::query()->lockForUpdate()->findOrFail($payment->payable_id),
                SupportDocument::class => SupportDocument::query()->lockForUpdate()->findOrFail($payment->payable_id),
                default => throw ValidationException::withMessages(['adjustment_total' => 'Este pago no admite ajustes de factura.']),
            };
            $isIncome = $document instanceof Sale;
            $adjustment = round((float) $data['adjustment_total'], 2);
            $total = (float) ($document instanceof Purchase ? $document->total_pagar : $document->total);
            if ($adjustment > round($document->balanceDue($total), 2)) {
                throw ValidationException::withMessages(['adjustment_total' => 'El ajuste supera el saldo pendiente de la factura.']);
            }
            $counterAccounts = $voucher->lines->filter(fn ($line): bool => str_starts_with($line->account?->code ?? '', $isIncome ? '1305' : '2205'))
                ->pluck('chart_of_account_id')->unique()->values();
            if ($counterAccounts->count() !== 1) {
                throw ValidationException::withMessages(['adjustment_total' => 'No se pudo identificar una única cuenta de cartera o proveedores en el comprobante.']);
            }
            $counterAccountId = (int) $counterAccounts->first();
            $counterLines = $voucher->lines->where('chart_of_account_id', $counterAccountId);
            $counterAmount = $isIncome ? $counterLines->sum('credit') - $counterLines->sum('debit') : $counterLines->sum('debit') - $counterLines->sum('credit');
            $applied = round((float) $payment->amount + (float) $payment->withholding_total + (float) $payment->adjustment_total, 2);
            if (round($counterAmount, 2) !== $applied || ! ChartOfAccount::query()->whereKey($counterAccountId)->where('active', true)->where('allows_posting', true)->exists()) {
                throw ValidationException::withMessages(['adjustment_total' => 'La cuenta de cartera o proveedores no coincide con el pago registrado.']);
            }
            $account = ChartOfAccount::query()->whereKey($data['adjustment_account_id'])->where('active', true)->where('allows_posting', true)->first();
            $bankId = $payment->paymentMethod?->chart_of_account_id;
            if (! $account || $account->id === $counterAccountId || $account->id === $bankId) {
                throw ValidationException::withMessages(['adjustment_account_id' => 'Selecciona una cuenta auxiliar activa distinta de banco y cartera o proveedores.']);
            }
            $this->periodService->assertWritable($isIncome ? 'income' : 'expenses', $voucher->voucher_date->toDateString());
            $statements = BankStatement::query()->where('accounting_voucher_id', $voucher->id)->lockForUpdate()->get();
            foreach ($statements as $statement) {
                abort_if($statement->matched_type !== 'payment' || $statement->matched_id !== $payment->id, 409, 'La conciliación de este comprobante requiere revisión.');
                $bankLines = $voucher->lines->where('chart_of_account_id', $payment->paymentMethod?->chart_of_account_id);
                $bankAmount = $isIncome ? $bankLines->sum('debit') - $bankLines->sum('credit') : $bankLines->sum('credit') - $bankLines->sum('debit');
                abort_if((int) $statement->payment_method_id !== (int) $payment->payment_method_id || round($bankAmount, 2) !== (float) $statement->amount, 409, 'El comprobante no coincide con el extracto conciliado.');
                $this->periodService->assertWritable('bank', $statement->transaction_date->toDateString());
            }
            $voucher->lines()->createMany([
                ['chart_of_account_id' => $account->id, 'detail' => 'Ajuste de diferencia en pago', 'debit' => $isIncome ? $adjustment : 0, 'credit' => $isIncome ? 0 : $adjustment],
                ['chart_of_account_id' => $counterAccountId, 'detail' => 'Aplicación de ajuste a factura', 'debit' => $isIncome ? 0 : $adjustment, 'credit' => $isIncome ? $adjustment : 0],
            ]);
            $payment->update(['adjustment_total' => round((float) $payment->adjustment_total + $adjustment, 2)]);
            $voucher->update(['total_debit' => round((float) $voucher->total_debit + $adjustment, 2), 'total_credit' => round((float) $voucher->total_credit + $adjustment, 2)]);
        });

        return redirect()->route('accounting.vouchers.accounting', $voucher)->with('success', 'Ajuste aplicado al saldo de la factura.');
    }

    public function update(Request $request, AccountingVoucher $voucher)
    {
        $data = $request->validate([
            'version' => 'required|string|size:64',
            'voucher_date' => 'required|date',
            'third_party' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:2000',
            'lines' => 'required|array|min:2',
            'lines.*.chart_of_account_id' => 'required|integer',
            'lines.*.detail' => 'nullable|string|max:255',
            'lines.*.debit' => 'required|numeric|min:0|decimal:0,2',
            'lines.*.credit' => 'required|numeric|min:0|decimal:0,2',
        ]);

        DB::transaction(function () use ($voucher, $data): void {
            $voucher = AccountingVoucher::query()->lockForUpdate()->findOrFail($voucher->id);
            $voucher->load('lines.account');
            abort_unless(hash_equals($this->voucherVersion($voucher), $data['version']), 409, 'El comprobante cambió. Vuelve a abrirlo antes de guardar.');
            $statements = BankStatement::query()->where('accounting_voucher_id', $voucher->id)->orderBy('id')->lockForUpdate()->get();
            $linkedDocument = $this->hasLinkedDocument($voucher);
            $lockedLines = $linkedDocument || $statements->contains(fn (BankStatement $statement): bool => $statement->matched_type !== 'manual');
            $module = $this->periodModule($voucher->voucher_type);
            foreach (array_unique([$voucher->voucher_date->toDateString(), $data['voucher_date']]) as $date) {
                foreach ($module ? [$module] : ['purchases', 'income', 'expenses'] as $periodModule) {
                    $this->periodService->assertWritable($periodModule, $date);
                }
                if ($statements->isNotEmpty()) {
                    $this->periodService->assertWritable('bank', $date);
                }
            }
            foreach ($statements as $statement) {
                $this->periodService->assertWritable('bank', $statement->transaction_date->toDateString());
            }

            $lines = collect($data['lines'])->map(fn (array $line): array => [
                'chart_of_account_id' => (int) $line['chart_of_account_id'],
                'detail' => $line['detail'] ?? null,
                'debit' => round((float) $line['debit'], 2),
                'credit' => round((float) $line['credit'], 2),
            ]);
            $original = $voucher->lines->map(fn ($line): array => [
                'chart_of_account_id' => (int) $line->chart_of_account_id,
                'debit' => (float) $line->debit,
                'credit' => (float) $line->credit,
            ])->values()->all();
            $financial = $lines->map(fn (array $line): array => [
                'chart_of_account_id' => $line['chart_of_account_id'], 'debit' => $line['debit'], 'credit' => $line['credit'],
            ])->values()->all();
            if ($lockedLines) {
                if ($financial !== $original || $data['voucher_date'] !== $voucher->voucher_date->toDateString()
                    || ($data['third_party'] ?? null) !== $voucher->third_party) {
                    throw ValidationException::withMessages(['lines' => 'Este comprobante está vinculado a otro documento o pago. Solo puedes cambiar la descripción y los detalles.']);
                }
                foreach ($voucher->lines->values() as $index => $line) {
                    $line->update(['detail' => $lines[$index]['detail']]);
                }
            } else {
                foreach ($lines as $line) {
                    if (($line['debit'] > 0) === ($line['credit'] > 0)
                        || ! ChartOfAccount::query()->whereKey($line['chart_of_account_id'])->where('active', true)->where('allows_posting', true)->exists()) {
                        throw ValidationException::withMessages(['lines' => 'Cada línea debe usar una cuenta auxiliar activa y tener solo débito o crédito.']);
                    }
                }
                if (round($lines->sum('debit'), 2) <= 0 || round($lines->sum('debit'), 2) !== round($lines->sum('credit'), 2)) {
                    throw ValidationException::withMessages(['lines' => 'El comprobante debe cuadrar: débito y crédito deben ser iguales y mayores que cero.']);
                }
                foreach ($statements as $statement) {
                    $bankAccountId = $statement->paymentMethod?->chart_of_account_id;
                    $bankLines = $lines->where('chart_of_account_id', $bankAccountId);
                    $bankAmount = $statement->transaction_type === 'credit' ? $bankLines->sum('debit') - $bankLines->sum('credit') : $bankLines->sum('credit') - $bankLines->sum('debit');
                    if (! $bankAccountId || round($bankAmount, 2) !== (float) $statement->amount) {
                        throw ValidationException::withMessages(['lines' => 'La cuenta y el valor bancario deben seguir coincidiendo con el extracto conciliado.']);
                    }
                }
                $voucher->lines()->delete();
                $voucher->lines()->createMany($lines->all());
                $voucher->total_debit = round($lines->sum('debit'), 2);
                $voucher->total_credit = round($lines->sum('credit'), 2);
                $voucher->voucher_date = $data['voucher_date'];
                $voucher->third_party = $data['third_party'] ?? null;
            }
            $voucher->description = $data['description'] ?? null;
            $voucher->save();
        });

        return redirect()->route('accounting.vouchers.accounting', $voucher)->with('success', 'Comprobante actualizado correctamente.');
    }

    private function hasLinkedDocument(AccountingVoucher $voucher): bool
    {
        if ($voucher->commercial_document_id || in_array($voucher->voucher_type, ['venta', 'compra', 'documento_soporte', 'nomina'], true)) {
            return true;
        }
        foreach (['payments', 'sales', 'purchases', 'support_documents', 'payroll_runs', 'opening_balance_invoices', 'cash_register_movements', 'cash_register_expenses'] as $table) {
            if (DB::table($table)->where('accounting_voucher_id', $voucher->id)->exists()) {
                return true;
            }
            if (DB::table('opening_balance_invoices')
                ->whereIn('accounting_voucher_line_id', $voucher->lines()->select('id'))
                ->exists()) {
                return true;
            }
        }

        return false;
    }

    private function voucherVersion(AccountingVoucher $voucher): string
    {
        return hash('sha256', json_encode([
            $voucher->voucher_date->toDateString(), $voucher->third_party, $voucher->description,
            $voucher->total_debit, $voucher->total_credit,
            $voucher->lines->map(fn ($line): array => [$line->id, $line->chart_of_account_id, $line->detail, $line->debit, $line->credit])->all(),
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * Devuelve el comprobante en JSON para mostrarlo en el modal de "asiento contable"
     * reutilizado por los demás módulos (Compras, Ventas, Nómina, Documento soporte).
     */
    public function json(AccountingVoucher $voucher)
    {
        $voucher->load('lines.account');

        return response()->json([
            'consecutive' => $voucher->consecutive,
            'voucher_type' => $voucher->voucher_type,
            'voucher_date' => $voucher->voucher_date->toDateString(),
            'third_party' => $voucher->third_party,
            'description' => $voucher->description,
            'total_debit' => (float) $voucher->total_debit,
            'total_credit' => (float) $voucher->total_credit,
            'lines' => $voucher->lines->map(fn ($line) => [
                'account' => $line->account->code.' - '.$line->account->name,
                'detail' => $line->detail,
                'debit' => (float) $line->debit,
                'credit' => (float) $line->credit,
            ]),
        ]);
    }

    public function statement(AccountingVoucher $voucher)
    {
        return view('accounting.vouchers.statement', compact('voucher'));
    }

    public function email(Request $request, AccountingVoucher $voucher)
    {
        $data = $request->validate(['email' => 'required|email']);
        abort_unless(in_array($voucher->voucher_type, ['egreso', 'recibo_caja'], true), 422, 'Solo recibos de caja y egresos pueden enviarse por correo.');
        $voucher->load('lines.account');
        $body = "Comprobante: {$voucher->consecutive}\nTipo: {$voucher->voucher_type}\nFecha: {$voucher->voucher_date}\nTercero: {$voucher->third_party}\nTotal: {$voucher->total_debit}\n\n{$voucher->description}\n\nDetalle:\n";
        foreach ($voucher->lines as $line) {
            $body .= $line->account->code.' - '.$line->account->name.' | Debito: '.$line->debit.' | Credito: '.$line->credit."\n";
        }
        Mail::raw($body, function ($message) use ($data, $voucher) {
            $message->to($data['email'])->subject('Comprobante '.$voucher->consecutive);
        });

        return back()->with('success', 'Comprobante enviado al correo del tercero.');
    }

    public function importTemplate(): Response
    {
        $rows = [
            ['Fecha', 'Tercero/Proveedor', 'Concepto', 'Valor del servicio', 'Cuenta gasto (código PUC)', 'Cuenta por pagar (código PUC)', 'IVA %', 'Cuenta IVA descontable (código PUC)', 'Retención %', 'Cuenta retención por pagar (código PUC)'],
            [now()->toDateString(), 'Contratista Ejemplo S.A.S.', 'Servicios de consultoría', '1000000', '513530', '220525', '19', '240805', '11', '236540'],
        ];

        $content = collect($rows)
            ->map(fn (array $row) => collect($row)->map(fn ($value) => '"'.str_replace('"', '""', (string) $value).'"')->implode(';'))
            ->implode("\r\n");

        return response("\xEF\xBB\xBF".$content, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="plantilla-migracion-comprobantes.csv"',
        ]);
    }

    public function import(Request $request)
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:10240'],
        ]);

        $rows = SpreadsheetReader::rows($data['file']->getRealPath(), $data['file']->getClientOriginalExtension());
        array_shift($rows);

        abort_if(count($rows) > 500, 422, 'La plantilla admite máximo 500 registros por carga.');

        $created = 0;
        $errors = [];

        foreach ($rows as $index => $row) {
            $rowNumber = $index + 2;
            $date = trim((string) ($row[0] ?? ''));
            $thirdParty = trim((string) ($row[1] ?? ''));
            $concept = trim((string) ($row[2] ?? ''));
            $amount = (float) str_replace(',', '', (string) ($row[3] ?? 0));
            $expenseCode = trim((string) ($row[4] ?? ''));
            $payableCode = trim((string) ($row[5] ?? ''));
            $ivaRate = (float) ($row[6] ?? 0);
            $ivaCode = trim((string) ($row[7] ?? ''));
            $retentionRate = (float) ($row[8] ?? 0);
            $retentionCode = trim((string) ($row[9] ?? ''));

            if ($date === '' || $amount <= 0 || $expenseCode === '' || $payableCode === '') {
                $errors[] = "Fila {$rowNumber}: datos incompletos, se omitió.";

                continue;
            }

            try {
                $this->periodService->assertWritable('expenses', $date);
                $expenseAccountId = $this->findPostingAccount($expenseCode);
                $payableAccountId = $this->findPostingAccount($payableCode);
                $ivaAccountId = $ivaRate > 0 ? $this->findPostingAccount($ivaCode) : null;
                $retentionAccountId = $retentionRate > 0 ? $this->findPostingAccount($retentionCode) : null;

                $ivaAmount = round($amount * $ivaRate / 100, 2);
                $retentionAmount = round($amount * $retentionRate / 100, 2);

                $lines = collect([
                    ['chart_of_account_id' => $expenseAccountId, 'detail' => $concept, 'debit' => $amount, 'credit' => 0],
                ]);
                if ($ivaAmount > 0) {
                    $lines->push(['chart_of_account_id' => $ivaAccountId, 'detail' => 'IVA descontable', 'debit' => $ivaAmount, 'credit' => 0]);
                }
                $lines->push(['chart_of_account_id' => $payableAccountId, 'detail' => 'Cuenta por pagar '.$thirdParty, 'debit' => 0, 'credit' => round($amount + $ivaAmount - $retentionAmount, 2)]);
                if ($retentionAmount > 0) {
                    $lines->push(['chart_of_account_id' => $retentionAccountId, 'detail' => 'Retención en la fuente por pagar', 'debit' => 0, 'credit' => $retentionAmount]);
                }

                $this->accountingEntryService->post([
                    'voucher_type' => 'ajuste_contable',
                    'consecutive' => 'SERV-'.now()->format('YmdHis').'-'.$rowNumber,
                    'voucher_date' => $date,
                    'third_party' => $thirdParty,
                    'description' => 'Causación de servicio migrada: '.$concept,
                ], $lines);

                $created++;
            } catch (Throwable $e) {
                $errors[] = "Fila {$rowNumber}: ".$e->getMessage();
            }
        }

        $message = "Migración completada: {$created} comprobantes creados.";
        if ($errors !== []) {
            $message .= ' Errores: '.implode(' | ', array_slice($errors, 0, 5)).(count($errors) > 5 ? ' (y '.(count($errors) - 5).' más)' : '');
        }

        return back()->with('success', $message);
    }

    private function periodModule(string $voucherType): ?string
    {
        return match ($voucherType) {
            'recibo_caja', 'nota_credito_cliente', 'nota_debito_cliente' => 'income',
            'nota_credito_proveedor', 'nota_debito_proveedor' => 'purchases',
            'egreso', 'ajuste_contable' => 'expenses',
            default => null,
        };
    }

    private function findPostingAccount(string $code): int
    {
        $accountId = ChartOfAccount::query()
            ->where('code', $code)
            ->where('active', true)
            ->where('allows_posting', true)
            ->value('id');

        abort_unless($accountId, 422, "La cuenta PUC {$code} no existe o no permite contabilización directa.");

        return $accountId;
    }
}
