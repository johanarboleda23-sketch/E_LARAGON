<?php

namespace App\Http\Controllers;

use App\Models\AccountingVoucher;
use App\Models\BankStatement;
use App\Models\CashRegisterExpense;
use App\Models\CashRegisterMovement;
use App\Models\CashRegisterSession;
use App\Models\ChartOfAccount;
use App\Models\DeliveryRoute;
use App\Models\DeliveryStop;
use App\Models\DeliveryStopReturn;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleDetail;
use App\Services\AccountingEntryService;
use App\Services\AccountingPeriodService;
use App\Services\InventoryUnitService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CashRegisterController extends Controller
{
    public function __construct(
        private readonly AccountingEntryService $accountingEntryService,
        private readonly InventoryUnitService $inventoryUnitService,
        private readonly AccountingPeriodService $periodService,
    ) {}

    private const SETTLEMENT_ACTIONS = [
        '1105' => '1105 EFECTIVO',
        '1120' => '1120 BANCO / TRANSFERENCIA',
        '1305' => '1305 CRÉDITO',
        'return_total' => 'DEVOLUCIÓN TOTAL',
        'return_partial' => 'DEVOLUCIÓN PARCIAL',
        'exchange' => 'CRUCE DE PRODUCTOS',
        'reschedule' => 'VOLVER A PROGRAMAR',
        'collection' => 'COBRO DE CARTERA',
        'remove' => 'QUITAR FACTURA DEL LOTE',
    ];

    private const DENOMINATIONS = [
        'bill_100000' => 100000,
        'bill_50000' => 50000,
        'bill_20000' => 20000,
        'bill_10000' => 10000,
        'bill_5000' => 5000,
        'bill_2000' => 2000,
        'bill_1000' => 1000,
        'coin_1000' => 1000,
        'coin_500' => 500,
        'coin_200' => 200,
        'coin_100' => 100,
        'coin_50' => 50,
    ];

    public function index(Request $request): View
    {
        $fundType = $request->query('fund_type', 'general');
        abort_unless(is_string($fundType) && array_key_exists($fundType, CashRegisterSession::FUND_TYPES), 404);
        $selectedVoucherId = $request->integer('preview') ?: $request->session()->get('preview_accounting_voucher_id');
        $selectedVoucher = $selectedVoucherId
            ? AccountingVoucher::with(['lines.account', 'creator'])->findOrFail($selectedVoucherId)
            : null;

        $openSession = CashRegisterSession::query()
            ->where('fund_type', $fundType)
            ->where('status', 'open')
            ->first();
        if ($openSession) {
            $openSession->recalculateExpectedCash();
            $openSession->load([
                'expenses',
                'movements.paymentMethod',
                'movements.sale.paymentMethod',
                'movements.sale.payments.paymentMethod',
                'movements.sale.creditNotes',
                'movements.sale.debitNotes',
            ]);
        }
        $dailySaleMovements = $openSession
            ? $openSession->movements
                ->where('movement_type', 'daily_sale')
                ->where('is_included', true)
                ->sortBy('id')
                ->unique('sale_id')
                ->values()
            : collect();
        $excludedDailySaleMovements = $openSession
            ? $openSession->movements
                ->where('movement_type', 'daily_sale')
                ->where('is_included', false)
                ->sortBy('id')
                ->unique('sale_id')
                ->values()
            : collect();
        $payableProviders = $openSession
            ? Purchase::query()
                ->whereNotNull('provider')
                ->where('provider', '<>', '')
                ->where('purchases.total_pagar', '>', function (Builder $query): void {
                    $query->selectRaw('COALESCE(SUM(payments.amount + payments.withholding_total + payments.adjustment_total), 0)')
                        ->from('payments')
                        ->whereNull('payments.deleted_at')
                        ->whereColumn('payments.payable_id', 'purchases.id')
                        ->where('payments.payable_type', (new Purchase)->getMorphClass());

                    if (session()->has('company_id')) {
                        $query->where('payments.company_id', session('company_id'));
                    }
                })
                ->distinct()
                ->orderBy('provider')
                ->pluck('provider')
            : collect();

        $recentSessions = CashRegisterSession::query()
            ->where('fund_type', $fundType)
            ->where('status', 'closed')
            ->with('accountingVoucher')
            ->latest('closed_at')
            ->take(15)
            ->get();

        $routes = DeliveryRoute::query()->latest('route_date')->latest('id')->get();
        $selectedRouteId = $request->integer('route_id') ?: null;
        $selectedRoute = $selectedRouteId
            ? DeliveryRoute::query()->find($selectedRouteId)
            : null;
        $deliveryStops = $selectedRoute
            ? $selectedRoute->stops()->with(['sale.details.item', 'sale.paymentMethod.account', 'paymentMethod.account', 'returns'])->get()
            : collect();
        $availableSales = Sale::query()
            ->whereNotIn('id', DeliveryStop::query()->whereNotNull('sale_id')->select('sale_id'))
            ->latest('sale_date')
            ->get();
        $receivableSales = Sale::query()
            ->with(['payments', 'creditNotes', 'debitNotes'])
            ->latest('sale_date')
            ->take(100)
            ->get()
            ->filter(fn (Sale $sale): bool => $sale->balanceDue((float) $sale->total) > 0);
        $availableItems = Item::query()->with('unitConversions')->where('type', 'producto')->orderBy('name')->get();
        $paymentMethods = PaymentMethod::query()->with('account')->orderBy('name')->get();

        return view('cash-register.index', [
            'fundType' => $fundType,
            'fundTypes' => CashRegisterSession::FUND_TYPES,
            'openSession' => $openSession,
            'payableProviders' => $payableProviders,
            'recentSessions' => $recentSessions,
            'routes' => $routes,
            'selectedRoute' => $selectedRoute,
            'selectedRouteId' => $selectedRouteId,
            'deliveryStops' => $deliveryStops,
            'availableSales' => $availableSales,
            'receivableSales' => $receivableSales,
            'availableItems' => $availableItems,
            'paymentMethods' => $paymentMethods,
            'settlementActions' => self::SETTLEMENT_ACTIONS,
            'selectedVoucher' => $selectedVoucher,
            'dailySaleMovements' => $dailySaleMovements,
            'excludedDailySaleMovements' => $excludedDailySaleMovements,
        ]);
    }

    public function importDailySales(Request $request, CashRegisterSession $cashRegisterSession): RedirectResponse
    {
        $data = $request->validate([
            'sale_date' => ['required', 'date', 'before_or_equal:today'],
        ]);
        $saleDate = Carbon::parse($data['sale_date'])->toDateString();
        $this->periodService->assertWritable('income', $saleDate);

        $totals = DB::transaction(function () use ($cashRegisterSession, $saleDate): array {
            $session = CashRegisterSession::query()->lockForUpdate()->findOrFail($cashRegisterSession->id);
            abort_unless($session->isOpen(), 422, 'La sesión de caja ya está cerrada.');
            abort_if(
                $saleDate < $session->opened_at->toDateString(),
                422,
                'La fecha de las facturas no puede ser anterior a la apertura de caja.',
            );

            $sales = Sale::query()
                ->whereDate('sale_date', $saleDate)
                ->with(['paymentMethod.account', 'payments.paymentMethod.account', 'creditNotes', 'debitNotes'])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $totals = [
                'invoices' => 0,
                'cash' => 0.0,
                'bank' => 0.0,
                'credit' => 0.0,
            ];

            foreach ($sales as $sale) {
                $existingMovements = CashRegisterMovement::query()
                    ->where('sale_id', $sale->id)
                    ->whereIn('movement_type', ['collection', 'receivable_collection', 'daily_sale'])
                    ->get();
                $existingPaymentIds = $existingMovements->pluck('payment_id')->filter()->all();
                $createdMovement = false;

                if ($sale->payments->isEmpty()) {
                    $hasPriorReceipt = $existingMovements->contains(
                        fn (CashRegisterMovement $movement): bool => in_array($movement->movement_type, ['collection', 'receivable_collection'], true)
                            || ($movement->movement_type === 'daily_sale' && $movement->payment_id === null),
                    );

                    if ($hasPriorReceipt) {
                        continue;
                    }

                    $amount = $sale->balanceDue((float) $sale->total);
                    if ($amount <= 0) {
                        continue;
                    }

                    $method = $this->resolveCashMethod($sale->paymentMethod);
                    if ($method !== null) {
                        $payment = $sale->payments()->create([
                            'amount' => $amount,
                            'payment_date' => $saleDate,
                            'payment_method_id' => $sale->payment_method_id,
                            'method' => $method,
                            'notes' => 'Importado al arqueo diario',
                            'created_by' => auth()->id(),
                        ]);
                        $voucher = $this->postCashPayment($payment, $sale, $method, $sale->paymentMethod);
                        $paymentMethod = $this->cashMovementMethod($method, $sale->paymentMethod);
                        $session->movements()->create([
                            'company_id' => $session->company_id,
                            'sale_id' => $sale->id,
                            'payment_id' => $payment->id,
                            'payment_method_id' => $sale->payment_method_id,
                            'accounting_voucher_id' => $voucher->id,
                            'created_by' => auth()->id(),
                            'movement_type' => 'daily_sale',
                            'payment_method' => $paymentMethod,
                            'amount' => $amount,
                            'notes' => 'Factura '.$sale->invoice_number,
                        ]);
                        $totals[$paymentMethod] += $amount;
                        $createdMovement = true;
                    } else {
                        $this->createDailySaleCreditMovement($session, $sale, $amount);
                        $totals['credit'] += $amount;
                        $createdMovement = true;
                    }
                } else {
                    foreach ($sale->payments as $payment) {
                        if (in_array($payment->id, $existingPaymentIds, true)) {
                            continue;
                        }

                        $paymentMethodRecord = $payment->paymentMethod ?? $sale->paymentMethod;
                        $method = $this->resolveCashMethod($paymentMethodRecord, $payment->method);
                        if ($method === null) {
                            $session->movements()->create([
                                'company_id' => $session->company_id,
                                'sale_id' => $sale->id,
                                'payment_id' => $payment->id,
                                'payment_method_id' => $sale->payment_method_id,
                                'created_by' => auth()->id(),
                                'movement_type' => 'daily_sale',
                                'payment_method' => 'credit',
                                'amount' => $payment->amount,
                                'notes' => 'Pago sin medio de caja identificable · '.$sale->invoice_number,
                            ]);
                            $totals['credit'] += (float) $payment->amount;
                        } else {
                            $voucher = $this->postCashPayment($payment, $sale, $method, $paymentMethodRecord);
                            $paymentMethod = $this->cashMovementMethod($method, $paymentMethodRecord);
                            $session->movements()->create([
                                'company_id' => $session->company_id,
                                'sale_id' => $sale->id,
                                'payment_id' => $payment->id,
                                'payment_method_id' => $payment->payment_method_id ?? $sale->payment_method_id,
                                'accounting_voucher_id' => $voucher->id,
                                'created_by' => auth()->id(),
                                'movement_type' => 'daily_sale',
                                'payment_method' => $paymentMethod,
                                'amount' => $payment->amount,
                                'notes' => 'Factura '.$sale->invoice_number,
                            ]);
                            $totals[$paymentMethod] += (float) $payment->amount;
                        }

                        $createdMovement = true;
                    }

                    $balance = $sale->balanceDue((float) $sale->total);
                    $hasCreditMovement = $existingMovements->contains(
                        fn (CashRegisterMovement $movement): bool => $movement->movement_type === 'daily_sale'
                            && $movement->payment_method === 'credit'
                            && $movement->payment_id === null,
                    );
                    if ($balance > 0 && ! $hasCreditMovement) {
                        $this->createDailySaleCreditMovement($session, $sale, $balance);
                        $totals['credit'] += $balance;
                        $createdMovement = true;
                    }
                }

                if ($createdMovement) {
                    $totals['invoices']++;
                }
            }

            $session->recalculateExpectedCash();
            $session->save();

            return $totals;
        });

        return back()->with(
            'success',
            "Facturas procesadas: {$totals['invoices']}. Efectivo: $".number_format($totals['cash'], 2)
                .' · Banco: $'.number_format($totals['bank'], 2)
                .' · Crédito/sin recaudo: $'.number_format($totals['credit'], 2).'.',
        );
    }

    public function setDailySaleMovementIncluded(Request $request, CashRegisterSession $cashRegisterSession, CashRegisterMovement $movement): RedirectResponse
    {
        $data = $request->validate(['included' => ['required', 'boolean']]);

        DB::transaction(function () use ($cashRegisterSession, $movement, $data): void {
            $session = CashRegisterSession::query()->lockForUpdate()->findOrFail($cashRegisterSession->id);
            abort_unless($session->isOpen(), 422, 'Solo puedes modificar facturas de una sesión de caja abierta.');

            $movement = CashRegisterMovement::query()->lockForUpdate()->findOrFail($movement->id);
            abort_unless(
                (int) $movement->cash_register_session_id === (int) $session->id && $movement->movement_type === 'daily_sale',
                404,
                'El movimiento no pertenece a esta importación diaria.',
            );

            if (! (bool) $data['included']) {
                $reconciledVoucher = $movement->accounting_voucher_id
                    && BankStatement::query()
                        ->where('accounting_voucher_id', $movement->accounting_voucher_id)
                        ->where('status', 'reconciled')
                        ->exists();
                $reconciledPayment = $movement->payment_id
                    && BankStatement::query()
                        ->where('matched_type', 'payment')
                        ->where('matched_id', $movement->payment_id)
                        ->where('status', 'reconciled')
                        ->exists();
                abort_if($reconciledVoucher || $reconciledPayment, 409, 'El recaudo ya está conciliado y no se puede excluir del arqueo.');
            }

            $movement->update(['is_included' => (bool) $data['included']]);
            $session->recalculateExpectedCash();
            $session->save();
        }, 3);

        return back()->with('success', $data['included']
            ? 'La factura se volvió a incluir en el arqueo.'
            : 'La factura se excluyó del arqueo. El pago y su comprobante contable se conservaron.');
    }

    public function supplierInvoices(Request $request): JsonResponse
    {
        abort_unless(
            CashRegisterSession::query()->where('status', 'open')->exists(),
            422,
            'Abre una sesión de caja para registrar pagos a proveedores.',
        );

        $data = $request->validate([
            'provider' => ['required', 'string', 'max:255'],
        ]);

        $invoices = Purchase::query()
            ->where('provider', $data['provider'])
            ->with(['payments', 'adjustmentNotes'])
            ->orderByDesc('purchase_date')
            ->orderByDesc('id')
            ->get()
            ->map(function (Purchase $purchase): array {
                return [
                    'id' => $purchase->id,
                    'invoice_number' => $purchase->invoice_number,
                    'purchase_date' => $purchase->purchase_date->format('d/m/Y'),
                    'balance_due' => $purchase->balanceDue((float) $purchase->total_pagar),
                ];
            })
            ->filter(fn (array $invoice): bool => $invoice['balance_due'] > 0)
            ->values();

        return response()->json(['invoices' => $invoices]);
    }

    public function open(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'fund_type' => ['required', 'string', 'in:'.implode(',', array_keys(CashRegisterSession::FUND_TYPES))],
            'opening_balance' => ['required', 'numeric', 'min:0'],
        ]);

        $alreadyOpen = CashRegisterSession::where('fund_type', $data['fund_type'])->where('status', 'open')->exists();
        abort_if($alreadyOpen, 422, 'Ya hay una sesión de esta caja abierta. Ciérrala antes de abrir una nueva.');

        CashRegisterSession::create([
            'fund_type' => $data['fund_type'],
            'status' => 'open',
            'opened_at' => now(),
            'opening_balance' => $data['opening_balance'],
            'opened_by' => auth()->id(),
        ]);

        return redirect()->route('cash-register.index', ['fund_type' => $data['fund_type']])->with('success', 'Caja abierta correctamente.');
    }

    public function close(Request $request, CashRegisterSession $cashRegisterSession): RedirectResponse
    {
        $data = $request->validate([
            'counted_cash' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
            ...collect(self::DENOMINATIONS)->mapWithKeys(
                fn (int $value, string $field): array => [$field => ['nullable', 'integer', 'min:0', 'max:100000']]
            )->all(),
        ]);

        $voucherId = DB::transaction(function () use ($cashRegisterSession, $data): ?int {
            $cashRegisterSession = CashRegisterSession::query()->lockForUpdate()->findOrFail($cashRegisterSession->id);
            abort_unless($cashRegisterSession->isOpen(), 422, 'Esta sesión ya está cerrada.');
            $cashRegisterSession->closed_at = now();
            $cashRegisterSession->recalculateExpectedCash();

            $countedFromDenominations = 0;
            foreach (self::DENOMINATIONS as $field => $value) {
                $count = (int) ($data[$field] ?? 0);
                $cashRegisterSession->{$field} = $count;
                $countedFromDenominations += $count * $value;
            }

            $cashRegisterSession->counted_cash = $countedFromDenominations > 0
                ? $countedFromDenominations
                : (float) $data['counted_cash'];
            $cashRegisterSession->difference = round($cashRegisterSession->counted_cash - $cashRegisterSession->expected_cash, 2);
            $cashRegisterSession->notes = $data['notes'] ?? null;
            $cashRegisterSession->status = 'closed';
            $cashRegisterSession->closed_by = auth()->id();
            $cashRegisterSession->save();

            if (abs((float) $cashRegisterSession->difference) < 0.01) {
                return null;
            }

            $this->periodService->assertWritable(
                $cashRegisterSession->difference > 0 ? 'income' : 'expenses',
                $cashRegisterSession->closed_at->toDateString(),
            );

            $cashAccountId = $this->postingAccountId('1105');
            $adjustmentAccountId = $this->postingAccountId($cashRegisterSession->difference > 0 ? '4205' : '5195');
            abort_unless($cashAccountId && $adjustmentAccountId, 422, 'Configura las cuentas PUC 1105 y 4205/5195 para legalizar la diferencia de caja.');

            $amount = abs((float) $cashRegisterSession->difference);
            $isSurplus = $cashRegisterSession->difference > 0;
            $voucher = $this->accountingEntryService->post([
                'voucher_type' => 'legalizacion_caja',
                'consecutive' => $this->nextLegalizationConsecutive($cashRegisterSession->closed_at),
                'voucher_date' => $cashRegisterSession->closed_at->toDateString(),
                'third_party' => 'Caja '.$cashRegisterSession->fund_type,
                'description' => 'Legalización de caja '.$cashRegisterSession->id,
            ], new Collection([
                [
                    'chart_of_account_id' => $isSurplus ? $cashAccountId : $adjustmentAccountId,
                    'detail' => $isSurplus ? 'Sobrante de caja' : 'Faltante de caja',
                    'debit' => $amount,
                    'credit' => 0,
                ],
                [
                    'chart_of_account_id' => $isSurplus ? $adjustmentAccountId : $cashAccountId,
                    'detail' => $isSurplus ? 'Ingreso por sobrante de caja' : 'Ajuste por faltante de caja',
                    'debit' => 0,
                    'credit' => $amount,
                ],
            ]));
            $cashRegisterSession->update(['accounting_voucher_id' => $voucher->id]);

            return $voucher->id;
        });
        $cashRegisterSession->refresh();

        $message = abs($cashRegisterSession->difference) < 0.01
            ? '¡Caja cuadrada perfectamente!'
            : ($cashRegisterSession->difference > 0
                ? 'Caja cerrada con sobrante de $'.number_format($cashRegisterSession->difference, 2).'.'
                : 'Caja cerrada con faltante de $'.number_format(abs($cashRegisterSession->difference), 2).'.');

        return redirect()->route('cash-register.index', ['fund_type' => $cashRegisterSession->fund_type])
            ->with('success', $message)
            ->with('preview_accounting_voucher_id', $voucherId);
    }

    public function settleBatch(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'route_id' => ['required', 'integer'],
            'session_id' => ['required', 'integer'],
            'stops' => ['nullable', 'array'],
            'stops.*.payment_action' => ['required', 'in:1105,1120,1305,return_total,return_partial,exchange,reschedule,collection,remove'],
            'stops.*.amount_paid' => ['nullable', 'numeric', 'min:0'],
            'stops.*.payment_method_id' => ['nullable', 'integer', Rule::exists('payment_methods', 'id')->where('company_id', (int) session('company_id'))],
            'stops.*.collection_method' => ['nullable', 'in:1105,1120'],
            'stops.*.return_quantities' => ['nullable', 'array'],
            'stops.*.return_quantities.*' => ['nullable', 'numeric', 'min:0'],
            'stops.*.replacement_item_id' => ['nullable', 'integer'],
            'stops.*.replacement_unit_conversion_id' => ['nullable', 'integer', 'exists:item_unit_conversions,id'],
            'stops.*.replacement_quantity' => ['nullable', 'numeric', 'gt:0'],
            'route_date' => ['nullable', 'date_format:Y-m-d'],
            'expenses' => ['nullable', 'array'],
            'expenses.*.category' => ['required', 'in:combustible,proveedor,transferencia,otro'],
            'expenses.*.concept' => ['required', 'string', 'max:255'],
            'expenses.*.amount' => ['required', 'numeric', 'min:0.01'],
        ]);
        $stops = collect($data['stops'] ?? []);
        $selectedMethodIds = $stops->pluck('payment_method_id')->filter()->map(fn ($id): int => (int) $id)->unique();
        $settlementPaymentMethodIds = PaymentMethod::query()
            ->with('account')
            ->whereIn('id', $selectedMethodIds)
            ->get()
            ->filter(fn (PaymentMethod $paymentMethod): bool => $this->resolveCashMethod($paymentMethod) !== null)
            ->modelKeys();
        $hasIncome = $stops->contains(fn (array $stop): bool => (float) ($stop['amount_paid'] ?? 0) > 0
            && (in_array($stop['payment_action'] ?? null, ['1105', '1120', 'collection'], true)
                || in_array((int) ($stop['payment_method_id'] ?? 0), $settlementPaymentMethodIds, true)));
        if ($hasIncome) {
            $this->periodService->assertWritable('income', now()->toDateString());
        }
        if (! empty($data['expenses'])) {
            $this->periodService->assertWritable('expenses', now()->toDateString());
        }

        $route = DeliveryRoute::query()->findOrFail($data['route_id']);
        $session = CashRegisterSession::query()->findOrFail($data['session_id']);
        abort_unless($session->isOpen(), 422, 'La sesión de caja ya está cerrada.');

        $previewVoucherId = DB::transaction(function () use ($data, $route, $session): ?int {
            $lastVoucherId = null;
            $session = CashRegisterSession::query()->lockForUpdate()->findOrFail($session->id);
            abort_unless($session->isOpen(), 422, 'La sesión de caja ya está cerrada.');
            foreach ($data['stops'] ?? [] as $stopId => $stopData) {
                $stop = $route->stops()->with('sale')->lockForUpdate()->findOrFail($stopId);
                if (! $stop->sale) {
                    continue;
                }
                $sale = Sale::query()->lockForUpdate()->findOrFail($stop->sale_id);

                $action = $stopData['payment_action'];
                $selectedPaymentMethod = isset($stopData['payment_method_id'])
                    ? PaymentMethod::query()->with('account')->findOrFail($stopData['payment_method_id'])
                    : null;
                if ($action === 'remove') {
                    $stop->update(['sale_id' => null, 'payment_action' => null, 'collected_amount' => 0, 'payment_method' => null, 'payment_method_id' => null]);

                    continue;
                }

                if ($action === 'reschedule') {
                    abort_unless(! empty($data['route_date']), 422, 'Selecciona la nueva fecha de la ruta.');
                    $route->update(['route_date' => $data['route_date']]);
                    $stop->update(['payment_action' => $action]);

                    continue;
                }

                if (in_array($action, ['return_total', 'return_partial', 'exchange'], true)) {
                    if ($action === 'return_total') {
                        $detailRows = $stop->sale->details()->get();
                        $quantities = $detailRows->mapWithKeys(function (SaleDetail $detail) use ($stop): array {
                            $returned = (float) $stop->returns()->where('sale_detail_id', $detail->id)->sum('quantity');

                            return [$detail->id => max(0, (float) $detail->quantity - $returned)];
                        })->all();
                    } else {
                        $quantities = $stopData['return_quantities'] ?? [];
                    }
                    abort_unless(collect($quantities)->contains(fn ($quantity): bool => (float) $quantity > 0), 422, 'Selecciona al menos un producto y una cantidad.');
                    $returnedValue = $action === 'exchange'
                        ? $this->returnedValue($stop, $quantities)
                        : 0;
                    $this->restockDeliveryStop($stop, $quantities);

                    if ($action === 'exchange') {
                        $replacementItem = Item::query()->lockForUpdate()->findOrFail($stopData['replacement_item_id'] ?? 0);
                        $replacementQuantity = (float) ($stopData['replacement_quantity'] ?? 0);
                        $replacementUnit = $this->inventoryUnitService->snapshot(
                            $replacementItem,
                            isset($stopData['replacement_unit_conversion_id']) ? (int) $stopData['replacement_unit_conversion_id'] : null,
                            'stops',
                        );
                        $replacementBaseQuantity = round($replacementQuantity * $replacementUnit['unit_factor'], 4);
                        abort_if($replacementQuantity <= 0, 422, 'Indica la cantidad del producto de reemplazo.');
                        abort_if((float) $replacementItem->stock < $replacementBaseQuantity, 422, 'No hay existencias suficientes del producto de reemplazo.');
                        $stockBefore = (float) $replacementItem->stock;
                        $replacementItem->decrement('stock', $replacementBaseQuantity);
                        $replacementItem->refresh();
                        InventoryMovement::create([
                            'company_id' => $replacementItem->company_id,
                            'item_id' => $replacementItem->id,
                            'type' => 'salida',
                            'quantity' => $replacementBaseQuantity,
                            'stock_before' => $stockBefore,
                            'stock_after' => $replacementItem->stock,
                            'reason' => 'Cruce de productos en factura '.$stop->sale->invoice_number,
                        ]);
                        $conversionSalePrice = $replacementUnit['unit_conversion_id']
                            ? $replacementItem->unitConversions()->findOrFail($replacementUnit['unit_conversion_id'])->sale_price
                            : null;
                        $replacementSalePrice = $conversionSalePrice ?? ((float) $replacementItem->sale_price * $replacementUnit['unit_factor']);
                        $replacementValue = (float) $replacementSalePrice * $replacementQuantity;
                        $difference = round($replacementValue - $returnedValue, 2);
                        if (abs($difference) >= 0.01) {
                            $adjustmentMethod = $stopData['collection_method'] ?? null;
                            abort_unless(in_array($adjustmentMethod, ['1105', '1120'], true), 422, 'Selecciona la cuenta para ajustar la diferencia del cruce.');
                            $voucher = $this->postExchangeAdjustment($stop, $difference, $adjustmentMethod);
                            $lastVoucherId = $voucher->id;
                            $session->movements()->create([
                                'company_id' => $session->company_id,
                                'delivery_stop_id' => $stop->id,
                                'sale_id' => $stop->sale_id,
                                'accounting_voucher_id' => $voucher->id,
                                'created_by' => auth()->id(),
                                'movement_type' => 'exchange_difference',
                                'payment_method' => $adjustmentMethod === '1105' ? 'cash' : 'bank',
                                'amount' => abs($difference),
                                'notes' => 'Diferencia por cruce de productos factura '.$stop->sale->invoice_number,
                            ]);
                        }
                    }

                    $stop->update(['payment_action' => $action, 'collected_amount' => 0]);

                    continue;
                }

                $method = $action === 'collection'
                    ? ($selectedPaymentMethod ? $this->resolveCashMethod($selectedPaymentMethod) : ($stopData['collection_method'] ?? null))
                    : $action;
                if ($selectedPaymentMethod && in_array($action, ['1105', '1120', '1305'], true)) {
                    $method = $this->resolveCashMethod($selectedPaymentMethod);
                    if ($method === null) {
                        abort_unless($this->isCreditPaymentMethod($selectedPaymentMethod), 422, 'La forma de pago seleccionada no tiene una cuenta PUC de caja o banco configurada.');
                        $method = '1305';
                        $action = '1305';
                    } else {
                        $action = $selectedPaymentMethod->is_cash || str_starts_with($method, '1105') ? '1105' : '1120';
                    }
                }
                if ($action === 'collection') {
                    abort_unless(is_string($method) && str_starts_with($method, '11'), 422, 'Selecciona una forma de pago de caja o banco para el cobro de cartera.');
                }
                $amount = $method === '1305' ? 0 : (float) ($stopData['amount_paid'] ?? 0);
                $movement = $session->movements()
                    ->where('delivery_stop_id', $stop->id)
                    ->whereIn('movement_type', ['collection', 'receivable_collection'])
                    ->first();
                $existingPayment = $movement?->payment;
                $balance = $sale->balanceDue((float) $sale->total)
                    + (float) ($existingPayment?->amount ?? 0);
                abort_if($amount > $balance + 0.01, 422, 'El recaudo supera el saldo pendiente de la factura.');
                $movementAmount = $method === '1305' ? $balance : $amount;
                $hasConfiguredPaymentAccount = $selectedPaymentMethod?->account?->active
                    && $selectedPaymentMethod->account->allows_posting
                    && in_array((int) $selectedPaymentMethod->account->class, [1, 2], true);
                $accountingVoucher = null;

                if (is_string($method) && $method !== '1305' && $amount > 0
                    && (str_starts_with($method, '11') || $hasConfiguredPaymentAccount)) {
                    $paymentData = [
                        'amount' => $amount,
                        'payment_date' => now()->toDateString(),
                        'method' => $method,
                        'notes' => 'Recaudo de lote '.$route->code,
                        'created_by' => auth()->id(),
                    ];
                    if ($existingPayment) {
                        $this->removeAccountingVoucher($movement?->accounting_voucher_id);
                        $existingPayment->update($paymentData);
                    } else {
                        $existingPayment = $sale->payments()->create($paymentData);
                    }
                    $accountingVoucher = $this->postCashPayment($existingPayment, $sale, $method, $selectedPaymentMethod);
                    $lastVoucherId = $accountingVoucher->id;
                } elseif ($existingPayment) {
                    $this->removeAccountingVoucher($movement?->accounting_voucher_id);
                    $existingPayment->delete();
                    $existingPayment = null;
                }

                $stop->update([
                    'payment_action' => $action,
                    'collected_amount' => $amount,
                    'payment_method' => $method,
                    'payment_method_id' => $selectedPaymentMethod?->id,
                ]);

                $movementType = $action === 'collection' ? 'receivable_collection' : 'collection';
                $movementData = [
                    'company_id' => $session->company_id,
                    'sale_id' => $stop->sale_id,
                    'payment_id' => $existingPayment?->id,
                    'payment_method_id' => $selectedPaymentMethod?->id,
                    'accounting_voucher_id' => $accountingVoucher?->id,
                    'movement_type' => $movementType,
                    'created_by' => auth()->id(),
                    'payment_method' => $method === '1305' ? 'credit' : $this->cashMovementMethod((string) $method, $selectedPaymentMethod),
                    'amount' => $movementAmount,
                    'notes' => 'Factura '.$sale->invoice_number,
                ];
                if ($movement) {
                    $movement->update($movementData);
                } else {
                    $session->movements()->create([
                        ...$movementData,
                        'delivery_stop_id' => $stop->id,
                    ]);
                }
            }

            foreach ($session->expenses as $existingExpense) {
                $this->periodService->assertWritable('expenses', $existingExpense->expense_date->toDateString());
                $this->removeAccountingVoucher($existingExpense->accounting_voucher_id);
            }
            $session->expenses()->delete();
            foreach ($data['expenses'] ?? [] as $expense) {
                $expenseRecord = $session->expenses()->create([
                    'company_id' => $session->company_id,
                    'created_by' => auth()->id(),
                    'expense_date' => now()->toDateString(),
                    ...$expense,
                ]);
                $voucher = $this->postExpense($expenseRecord);
                $lastVoucherId = $voucher->id;
                $expenseRecord->update(['accounting_voucher_id' => $voucher->id]);
            }

            $session->recalculateExpectedCash();
            $session->save();

            return $lastVoucherId;
        });

        return redirect()->route('cash-register.index', [
            'fund_type' => $session->fund_type,
            'route_id' => $route->id,
        ])->with('success', 'Liquidación del lote guardada.')
            ->with('preview_accounting_voucher_id', $previewVoucherId);
    }

    /**
     * @param  array<int|string, int|float|string>  $quantities
     */
    private function restockDeliveryStop(DeliveryStop $stop, array $quantities): void
    {
        abort_unless($stop->sale?->skip_dian, 422, 'Las devoluciones y cruces solo están habilitados para facturas internas no enviadas a la DIAN.');

        $details = SaleDetail::query()
            ->where('sale_id', $stop->sale_id)
            ->with('item')
            ->lockForUpdate()
            ->get();

        foreach ($quantities as $detailId => $quantity) {
            $quantity = (float) $quantity;
            if ($quantity <= 0) {
                continue;
            }

            $detail = $details->firstWhere('id', (int) $detailId);
            abort_unless($detail && $detail->item, 422, 'El producto no pertenece a la factura del lote.');
            $alreadyReturned = (float) $stop->returns()->where('sale_detail_id', $detail->id)->sum('quantity');
            abort_if($quantity > (float) $detail->quantity - $alreadyReturned, 422, 'La cantidad devuelta supera la cantidad pendiente.');

            $item = Item::query()->lockForUpdate()->findOrFail($detail->item_id);
            $baseQuantity = round($quantity * (float) $detail->unit_factor, 4);
            $stockBefore = (float) $item->stock;
            $item->increment('stock', $baseQuantity);
            $item->refresh();
            DeliveryStopReturn::create([
                'company_id' => $item->company_id,
                'delivery_stop_id' => $stop->id,
                'sale_detail_id' => $detail->id,
                'created_by' => auth()->id(),
                'quantity' => $quantity,
            ]);
            InventoryMovement::create([
                'company_id' => $item->company_id,
                'item_id' => $item->id,
                'type' => 'entrada',
                'quantity' => $baseQuantity,
                'stock_before' => $stockBefore,
                'stock_after' => $item->stock,
                'reason' => 'Devolución de lote por factura '.$stop->sale_id,
            ]);
        }
    }

    /**
     * @param  array<int|string, int|float|string>  $quantities
     */
    private function returnedValue(DeliveryStop $stop, array $quantities): float
    {
        $details = SaleDetail::query()
            ->where('sale_id', $stop->sale_id)
            ->get()
            ->keyBy('id');

        return round(collect($quantities)->sum(function ($quantity, $detailId) use ($details): float {
            $detail = $details->get((int) $detailId);
            if (! $detail) {
                return 0;
            }
            $unitPrice = (float) $detail->unit_price;
            $discount = (float) $detail->discount_percentage;
            $tax = (float) $detail->iva_percentage;

            return (float) $quantity * $unitPrice * (1 - $discount / 100) * (1 + $tax / 100);
        }), 2);
    }

    private function postExchangeAdjustment(DeliveryStop $stop, float $difference, string $method): AccountingVoucher
    {
        $cashAccountId = $this->postingAccountId($method);
        $incomeAccountId = $this->postingAccountId('4135');
        abort_unless($cashAccountId && $incomeAccountId, 422, 'Configura las cuentas PUC para contabilizar la diferencia del cruce.');
        $amount = abs($difference);
        $positiveDifference = $difference > 0;

        return $this->accountingEntryService->post([
            'voucher_type' => $positiveDifference ? 'recibo_caja' : 'egreso',
            'consecutive' => 'CRUCE-'.$stop->id.'-'.Str::ulid(),
            'voucher_date' => now()->toDateString(),
            'third_party' => $stop->sale?->customer_name,
            'description' => 'Diferencia de cruce de productos, factura '.$stop->sale?->invoice_number,
        ], new Collection([
            [
                'chart_of_account_id' => $positiveDifference ? $cashAccountId : $incomeAccountId,
                'detail' => $positiveDifference ? 'Diferencia recibida por cruce' : 'Diferencia devuelta por cruce',
                'debit' => $amount,
                'credit' => 0,
            ],
            [
                'chart_of_account_id' => $positiveDifference ? $incomeAccountId : $cashAccountId,
                'detail' => 'Cruce de productos factura '.$stop->sale?->invoice_number,
                'debit' => 0,
                'credit' => $amount,
            ],
        ]));
    }

    private function postSupplierPayment(Payment $payment, Purchase $purchase): AccountingVoucher
    {
        $paymentAccountId = $this->postingAccountId((string) $payment->method);
        $payableAccountId = $this->postingAccountId('2205');
        abort_unless($paymentAccountId && $payableAccountId, 422, 'Configura las cuentas PUC 1105/1120 y 2205 para contabilizar el abono al proveedor.');

        return $this->accountingEntryService->post([
            'voucher_type' => 'egreso',
            'consecutive' => 'PROV-ARQ-'.$payment->id.'-'.Str::ulid(),
            'voucher_date' => $payment->payment_date,
            'third_party' => $purchase->provider,
            'description' => 'Abono a factura de proveedor '.$purchase->invoice_number,
        ], new Collection([
            [
                'chart_of_account_id' => (int) $payableAccountId,
                'detail' => 'Abono a factura '.$purchase->invoice_number,
                'debit' => (float) $payment->amount,
                'credit' => 0,
            ],
            [
                'chart_of_account_id' => (int) $paymentAccountId,
                'detail' => $payment->method === '1105' ? 'Pago en efectivo' : 'Pago por banco / transferencia',
                'debit' => 0,
                'credit' => (float) $payment->amount,
            ],
        ]));
    }

    private function postCashPayment(Payment $payment, Sale $sale, string $method, ?PaymentMethod $paymentMethod = null): AccountingVoucher
    {
        $debitAccountId = $paymentMethod?->account?->active && $paymentMethod->account->allows_posting
            ? (int) $paymentMethod->chart_of_account_id
            : $this->postingAccountId($method);
        $receivableAccountId = $this->postingAccountId('1305');
        abort_unless($debitAccountId && $receivableAccountId, 422, 'Configura las cuentas PUC 1105/1120 y 1305 para contabilizar el recaudo.');

        return $this->accountingEntryService->post([
            'voucher_type' => 'recibo_caja',
            'consecutive' => 'ARQ-'.$payment->id.'-'.Str::ulid(),
            'voucher_date' => $payment->payment_date,
            'third_party' => $sale->customer_name,
            'description' => 'Recaudo factura '.$sale->invoice_number,
        ], new Collection([
            [
                'chart_of_account_id' => (int) $debitAccountId,
                'detail' => 'Recaudo '.$payment->method.' factura '.$sale->invoice_number,
                'debit' => (float) $payment->amount,
                'credit' => 0,
            ],
            [
                'chart_of_account_id' => (int) $receivableAccountId,
                'detail' => 'Abono a cartera factura '.$sale->invoice_number,
                'debit' => 0,
                'credit' => (float) $payment->amount,
            ],
        ]));
    }

    private function resolveCashMethod(?PaymentMethod $paymentMethod, ?string $storedMethod = null): ?string
    {
        $storedMethod = trim((string) $storedMethod);
        if (in_array($storedMethod, ['1105', '1120'], true) || preg_match('/^11\d{2}$/', $storedMethod) === 1) {
            return $storedMethod;
        }

        $accountCode = $paymentMethod?->account?->code;
        if ($paymentMethod?->is_cash) {
            return $accountCode ?: '1105';
        }
        if ($accountCode === '1105') {
            return '1105';
        }
        if ($accountCode && str_starts_with($accountCode, '11')) {
            return $accountCode;
        }
        if ($accountCode && str_starts_with($accountCode, '1305')) {
            return null;
        }
        if ($accountCode && in_array((int) $paymentMethod?->account?->class, [1, 2], true)
            && $paymentMethod->account->active && $paymentMethod->account->allows_posting) {
            return $accountCode;
        }

        $name = Str::lower(Str::ascii($paymentMethod?->name ?? $storedMethod));
        if (Str::contains($name, ['efectivo', 'caja'])) {
            return '1105';
        }
        if (Str::contains($name, ['banco', 'transfer', 'tarjeta', 'pse'])) {
            return '1120';
        }

        return null;
    }

    private function isCreditPaymentMethod(PaymentMethod $paymentMethod): bool
    {
        $accountCode = $paymentMethod->account?->code;
        $name = Str::lower(Str::ascii($paymentMethod->name));

        return ($accountCode && str_starts_with($accountCode, '1305'))
            || Str::contains($name, ['credito', 'crédito']);
    }

    private function cashMovementMethod(string $method, ?PaymentMethod $paymentMethod): string
    {
        if (str_starts_with($method, '1105') || $paymentMethod?->is_cash) {
            return 'cash';
        }

        return str_starts_with($method, '11') ? 'bank' : 'other';
    }

    private function createDailySaleCreditMovement(CashRegisterSession $session, Sale $sale, float $amount): void
    {
        $session->movements()->create([
            'company_id' => $session->company_id,
            'sale_id' => $sale->id,
            'payment_method_id' => $sale->payment_method_id,
            'created_by' => auth()->id(),
            'movement_type' => 'daily_sale',
            'payment_method' => 'credit',
            'amount' => $amount,
            'notes' => 'Saldo pendiente factura '.$sale->invoice_number,
        ]);
    }

    private function nextLegalizationConsecutive(Carbon $closedAt): string
    {
        $year = $closedAt->format('Y');
        $prefix = 'LC-'.$year.'-';
        $lastConsecutive = AccountingVoucher::query()
            ->where('consecutive', 'like', $prefix.'%')
            ->lockForUpdate()
            ->orderByDesc('id')
            ->value('consecutive');

        $lastNumber = $lastConsecutive
            ? (int) preg_replace('/^'.preg_quote($prefix, '/').'/', '', (string) $lastConsecutive)
            : 0;

        return $prefix.str_pad((string) ($lastNumber + 1), 4, '0', STR_PAD_LEFT);
    }

    private function removeAccountingVoucher(?int $voucherId): void
    {
        if (! $voucherId) {
            return;
        }

        $voucher = AccountingVoucher::query()->find($voucherId);
        if ($voucher) {
            $voucher->lines()->delete();
            $voucher->delete();
        }
    }

    private function postExpense(CashRegisterExpense $expense): AccountingVoucher
    {
        [$debitCode, $creditCode, $voucherType] = match ($expense->category) {
            'combustible' => ['5135', '1105', 'egreso'],
            'proveedor' => ['2205', '1105', 'egreso'],
            'transferencia' => ['1120', '1105', 'egreso'],
            default => ['5195', '1105', 'egreso'],
        };
        $debitAccountId = $this->postingAccountId($debitCode);
        $creditAccountId = $this->postingAccountId($creditCode);
        abort_unless($debitAccountId && $creditAccountId, 422, 'Configura las cuentas PUC necesarias para contabilizar el gasto.');

        return $this->accountingEntryService->post([
            'voucher_type' => $voucherType,
            'consecutive' => 'GASTO-'.$expense->id.'-'.Str::ulid(),
            'voucher_date' => now()->toDateString(),
            'description' => 'Gasto de arqueo: '.$expense->concept,
        ], new Collection([
            [
                'chart_of_account_id' => $debitAccountId,
                'detail' => $expense->concept,
                'debit' => (float) $expense->amount,
                'credit' => 0,
            ],
            [
                'chart_of_account_id' => $creditAccountId,
                'detail' => $expense->category === 'transferencia' ? 'Traslado de caja a banco' : 'Salida de caja',
                'debit' => 0,
                'credit' => (float) $expense->amount,
            ],
        ]));
    }

    private function postingAccountId(string $code): ?int
    {
        $exact = ChartOfAccount::query()
            ->where('code', $code)
            ->where('active', true)
            ->where('allows_posting', true)
            ->value('id');
        if ($exact) {
            return (int) $exact;
        }

        $fallback = $code === '1120' ? '1110' : $code;

        return ChartOfAccount::query()
            ->where('code', 'like', $fallback.'%')
            ->where('active', true)
            ->where('allows_posting', true)
            ->orderBy('code')
            ->value('id');
    }

    public function attachInvoice(Request $request, DeliveryRoute $route): RedirectResponse
    {
        $data = $request->validate([
            'sale_id' => ['required', 'integer', Rule::exists('sales', 'id')->where('company_id', (int) session('company_id'))],
        ]);
        $sale = Sale::query()->findOrFail($data['sale_id']);
        abort_if(DeliveryStop::query()->where('sale_id', $sale->id)->exists(), 422, 'Esta factura ya está asignada a un lote.');

        DeliveryStop::create([
            'company_id' => $route->company_id,
            'delivery_route_id' => $route->id,
            'sale_id' => $sale->id,
            'sequence' => (int) $route->stops()->max('sequence') + 1,
            'customer_name' => $sale->customer_name,
            'address' => '',
            'difficulty_score' => 50,
            'status' => 'pending',
        ]);

        return back()->with('success', 'Factura agregada al lote sin modificar sus productos ni inventario.');
    }

    public function removeInvoice(DeliveryStop $stop): RedirectResponse
    {
        abort_unless($stop->sale_id, 404);
        $stop->update(['sale_id' => null, 'payment_action' => null, 'collected_amount' => 0, 'payment_method' => null]);

        return back()->with('success', 'Factura retirada del lote; la factura y el inventario no fueron modificados.');
    }

    public function returnProducts(Request $request, DeliveryStop $stop): RedirectResponse
    {
        $data = $request->validate([
            'return_type' => ['required', 'in:return_total,return_partial'],
            'items' => ['required_if:return_type,return_partial', 'array'],
            'items.*.sale_detail_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
        ]);

        abort_unless($stop->sale_id, 422, 'La parada no tiene una factura asociada.');
        DB::transaction(function () use ($data, $stop): void {
            $details = SaleDetail::query()->where('sale_id', $stop->sale_id)->get();
            $quantities = $data['return_type'] === 'return_total'
                ? $details->mapWithKeys(function (SaleDetail $detail) use ($stop): array {
                    $returned = (float) $stop->returns()->where('sale_detail_id', $detail->id)->sum('quantity');

                    return [$detail->id => max(0, (float) $detail->quantity - $returned)];
                })->all()
                : collect($data['items'])->mapWithKeys(fn (array $row): array => [(int) $row['sale_detail_id'] => (float) $row['quantity']])->all();
            $this->restockDeliveryStop($stop, $quantities);
        });

        return back()->with('success', 'Los productos seleccionados regresaron al inventario. La factura no fue modificada ni enviada a la DIAN.');
    }

    public function reschedule(Request $request, DeliveryRoute $route): RedirectResponse
    {
        $data = $request->validate(['route_date' => ['required', 'date_format:Y-m-d']]);
        $route->update(['route_date' => $data['route_date']]);

        return back()->with('success', 'La fecha de toda la ruta fue reprogramada.');
    }

    public function collectReceivable(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'sale_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'payment_method' => ['required', 'in:1105,1120'],
            'session_id' => ['required', 'integer'],
        ]);
        $this->periodService->assertWritable('income', now()->toDateString());
        $sale = Sale::query()->findOrFail($data['sale_id']);
        $session = CashRegisterSession::query()->findOrFail($data['session_id']);

        $voucherId = DB::transaction(function () use ($data, $sale, $session): int {
            $lockedSession = CashRegisterSession::query()->lockForUpdate()->findOrFail($session->id);
            abort_unless($lockedSession->isOpen(), 422, 'La sesión de caja ya está cerrada.');
            $sale = Sale::query()->lockForUpdate()->findOrFail($sale->id);
            $balance = $sale->balanceDue((float) $sale->total);
            abort_if($data['amount'] > $balance + 0.01, 422, 'El recaudo supera el saldo pendiente de la factura.');
            $payment = $sale->payments()->create([
                'amount' => $data['amount'],
                'payment_date' => now()->toDateString(),
                'method' => $data['payment_method'],
                'notes' => 'Cobro de cartera',
                'created_by' => auth()->id(),
            ]);
            $accountingVoucher = $this->postCashPayment($payment, $sale, $data['payment_method']);
            $lockedSession->movements()->create([
                'company_id' => $lockedSession->company_id,
                'sale_id' => $sale->id,
                'payment_id' => $payment->id,
                'accounting_voucher_id' => $accountingVoucher->id,
                'created_by' => auth()->id(),
                'movement_type' => 'collection',
                'payment_method' => $data['payment_method'] === '1105' ? 'cash' : 'bank',
                'amount' => $data['amount'],
                'notes' => 'Cobro de cartera '.$sale->invoice_number,
            ]);
            $lockedSession->recalculateExpectedCash();
            $lockedSession->save();

            return $accountingVoucher->id;
        });

        return back()->with('success', 'Cobro de cartera registrado sin afectar el inventario.')
            ->with('preview_accounting_voucher_id', $voucherId);
    }

    public function storeSupplierPayment(Request $request, CashRegisterSession $cashRegisterSession): RedirectResponse
    {
        $data = $request->validate([
            'purchase_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'payment_method' => ['required', 'in:1105,1120'],
        ]);
        $this->periodService->assertWritable('expenses', now()->toDateString());

        $voucherId = DB::transaction(function () use ($data, $cashRegisterSession): int {
            $cashRegisterSession = CashRegisterSession::query()->lockForUpdate()->findOrFail($cashRegisterSession->id);
            abort_unless($cashRegisterSession->isOpen(), 422, 'La sesión de caja ya está cerrada.');

            $purchase = Purchase::query()->lockForUpdate()->findOrFail($data['purchase_id']);
            $amount = round((float) $data['amount'], 2);
            $balance = round($purchase->balanceDue((float) $purchase->total_pagar), 2);
            abort_if(
                $amount > $balance,
                422,
                'El abono supera el saldo pendiente de la factura ($'.number_format($balance, 2).').',
            );

            $payment = $purchase->payments()->create([
                'amount' => $amount,
                'payment_date' => now()->toDateString(),
                'method' => $data['payment_method'],
                'notes' => 'Abono registrado desde arqueo de caja',
                'created_by' => auth()->id(),
            ]);
            $accountingVoucher = $this->postSupplierPayment($payment, $purchase);

            $cashRegisterSession->movements()->create([
                'company_id' => $cashRegisterSession->company_id,
                'payment_id' => $payment->id,
                'accounting_voucher_id' => $accountingVoucher->id,
                'created_by' => auth()->id(),
                'movement_type' => 'supplier_payment',
                'payment_method' => $data['payment_method'] === '1105' ? 'cash' : 'bank',
                'amount' => $amount,
                'notes' => 'Abono a factura '.$purchase->invoice_number,
            ]);

            $cashRegisterSession->recalculateExpectedCash();
            $cashRegisterSession->save();

            return $accountingVoucher->id;
        });

        return back()->with('success', 'Abono a proveedor registrado y aplicado a la factura.')
            ->with('preview_accounting_voucher_id', $voucherId);
    }

    public function storeExpense(Request $request, CashRegisterSession $cashRegisterSession): RedirectResponse
    {
        $data = $request->validate([
            'category' => ['required', 'in:combustible,proveedor,transferencia,otro'],
            'concept' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0.01'],
        ]);
        $this->periodService->assertWritable('expenses', now()->toDateString());

        $voucherId = DB::transaction(function () use ($data, $cashRegisterSession): int {
            $cashRegisterSession = CashRegisterSession::query()->lockForUpdate()->findOrFail($cashRegisterSession->id);
            abort_unless($cashRegisterSession->isOpen(), 422, 'La sesión de caja ya está cerrada.');
            $expense = $cashRegisterSession->expenses()->create([
                ...$data,
                'company_id' => $cashRegisterSession->company_id,
                'created_by' => auth()->id(),
                'expense_date' => now()->toDateString(),
            ]);
            $voucher = $this->postExpense($expense);
            $expense->update(['accounting_voucher_id' => $voucher->id]);
            $cashRegisterSession->recalculateExpectedCash();
            $cashRegisterSession->save();

            return $voucher->id;
        });

        return back()->with('success', 'Gasto registrado y contabilizado.')
            ->with('preview_accounting_voucher_id', $voucherId);
    }
}
