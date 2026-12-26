<?php

namespace App\Http\Controllers;

use App\Models\AccountingVoucher;
use App\Models\ChartOfAccount;
use App\Models\CommercialDocument;
use App\Models\ThirdParty;
use App\Services\AccountingEntryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

class AccountingVoucherController extends Controller
{
    public const VOUCHER_TYPES = [
        'egreso' => 'Egreso',
        'recibo_caja' => 'Recibo de caja',
        'ajuste_contable' => 'Ajuste contable',
        'legalizacion_caja' => 'Legalización de caja',
        'nomina' => 'Nómina',
        'seguridad_social' => 'Pago de seguridad social',
        'provision_empleados' => 'Provisión de empleados',
        'nota_credito_cliente' => 'Nota crédito cliente',
        'nota_debito_proveedor' => 'Nota débito proveedor',
    ];

    public function __construct(private readonly AccountingEntryService $accountingEntryService) {}

    public function index(Request $request)
    {
        $commercialDocument = null;
        $voucherPrefill = [];

        if ($request->filled('commercial_document_id')) {
            $commercialDocument = CommercialDocument::query()->findOrFail($request->integer('commercial_document_id'));
            $voucherType = match ($commercialDocument->document_type) {
                'customer_credit_note' => 'nota_credito_cliente',
                'supplier_debit_note' => 'nota_debito_proveedor',
                default => abort(404),
            };

            if ($commercialDocument->accountingVoucher) {
                return redirect()->route('accounting.vouchers.accounting', $commercialDocument->accountingVoucher);
            }

            abort_if($commercialDocument->status !== 'draft', 409);

            $voucherPrefill = [
                'voucher_type' => $voucherType,
                'voucher_date' => $commercialDocument->document_date->toDateString(),
                'consecutive' => 'CONT-'.$commercialDocument->consecutive,
                'third_party' => $commercialDocument->third_party_name,
                'description' => 'Contabilización manual de '.$commercialDocument->consecutive,
                'amount' => number_format((float) $commercialDocument->total, 2, '.', ''),
            ];
        }

        $accounts = ChartOfAccount::where('active', true)
            ->where('allows_posting', true)
            ->orderBy('code')
            ->get();
        $vouchers = AccountingVoucher::with(['creator', 'lines.account'])
            ->latest()
            ->take(20)
            ->get();
        $customers = ThirdParty::where('is_customer', true)->where('active', true)->orderBy('name')->get();
        $suppliers = ThirdParty::where('is_supplier', true)->where('active', true)->orderBy('name')->get();

        return view('accounting.vouchers.index', compact('accounts', 'vouchers', 'customers', 'suppliers', 'commercialDocument', 'voucherPrefill'));
    }

    public function store(Request $request)
    {
        $commercialDocument = null;
        if ($request->filled('commercial_document_id') && filter_var($request->input('commercial_document_id'), FILTER_VALIDATE_INT) !== false) {
            $commercialDocument = CommercialDocument::query()->findOrFail($request->integer('commercial_document_id'));
        }

        $data = $request->validate([
            'voucher_type' => ['required', Rule::in(['egreso', 'recibo_caja', 'ajuste_contable', 'legalizacion_caja', 'nomina', 'seguridad_social', 'provision_empleados', 'nota_credito_cliente', 'nota_debito_proveedor'])],
            'voucher_date' => 'required|date',
            'consecutive' => 'required|string|max:50|unique:accounting_vouchers,consecutive',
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
            ? redirect()->route('accounting.vouchers.accounting', $voucher)->with('success', 'Nota contabilizada correctamente.')
            : redirect()->route('accounting.vouchers.index')->with('success', 'Comprobante contable guardado correctamente.');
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
        return view('accounting.vouchers.accounting', compact('voucher'));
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
}
