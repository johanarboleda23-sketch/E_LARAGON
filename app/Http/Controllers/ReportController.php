<?php

namespace App\Http\Controllers;

use App\Models\ChartOfAccount;
use App\Models\PayrollRun;
use App\Models\Purchase;
use App\Models\RetentionCertificate;
use App\Models\Sale;
use App\Models\SupportDocument;
use App\Models\ThirdParty;
use App\Services\FinancialReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    public function __construct(private readonly FinancialReportService $financialReports) {}

    private function data(Request $request): array
    {
        $filters = validator([
            'from' => $request->query('from', now()->startOfMonth()->toDateString()),
            'to' => $request->query('to', now()->toDateString()),
            'type' => $request->query('type', 'all'),
        ], [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'type' => ['required', 'in:all,purchases,sales,support,payroll'],
        ], [
            'from.required' => 'Indica la fecha inicial.',
            'from.date_format' => 'La fecha inicial debe tener el formato AAAA-MM-DD.',
            'to.required' => 'Indica la fecha final.',
            'to.date_format' => 'La fecha final debe tener el formato AAAA-MM-DD.',
            'to.after_or_equal' => 'La fecha final debe ser igual o posterior a la fecha inicial.',
            'type.required' => 'Selecciona un módulo.',
            'type.in' => 'El módulo seleccionado no es válido.',
        ])->validate();

        $from = $filters['from'];
        $to = $filters['to'];
        $type = $filters['type'];
        $rows = collect();

        if (in_array($type, ['all', 'purchases'], true)) {
            Purchase::whereBetween('purchase_date', [$from, $to])->get()->each(fn ($item) => $rows->push(['date' => $item->purchase_date->toDateString(), 'type' => 'Compra', 'document' => $item->invoice_number, 'third_party' => $item->provider, 'total' => $item->total_pagar]));
        }
        if (in_array($type, ['all', 'sales'], true)) {
            Sale::whereBetween('sale_date', [$from, $to])->get()->each(fn ($item) => $rows->push(['date' => $item->sale_date->toDateString(), 'type' => 'Venta', 'document' => $item->invoice_number, 'third_party' => $item->customer_name, 'total' => $item->total]));
        }
        if (in_array($type, ['all', 'support'], true)) {
            SupportDocument::whereBetween('document_date', [$from, $to])->with('supplier')->get()->each(fn ($item) => $rows->push(['date' => $item->document_date->toDateString(), 'type' => 'Documento soporte', 'document' => $item->consecutive, 'third_party' => $item->supplier->name, 'total' => $item->total]));
        }
        if (in_array($type, ['all', 'payroll'], true)) {
            PayrollRun::whereBetween('payment_date', [$from, $to])->get()->each(fn ($item) => $rows->push(['date' => $item->payment_date->toDateString(), 'type' => 'Nómina', 'document' => $item->period, 'third_party' => 'Empleados', 'total' => $item->total_net]));
        }

        return compact('from', 'to', 'type', 'rows');
    }

    public function index(Request $request)
    {
        $report = $this->data($request);

        return view('reports.index', $report);
    }

    public function excel(Request $request)
    {
        $report = $this->data($request);
        $lines = [['Fecha', 'Tipo', 'Documento', 'Tercero', 'Total']];
        foreach ($report['rows'] as $row) {
            $lines[] = [$row['date'], $row['type'], $row['document'], $row['third_party'], number_format($row['total'], 2, '.', '')];
        }
        $content = collect($lines)->map(fn ($line) => collect($line)->map(fn ($value) => '"'.str_replace('"', '""', $value).'"')->implode(';'))->implode("\r\n");

        return response("\xEF\xBB\xBF".$content, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="reporte-'.$report['from'].'-'.$report['to'].'.csv"']);
    }

    public function pdf(Request $request)
    {
        return view('reports.print', $this->data($request));
    }

    public function taxes(Request $request)
    {
        return view('reports.taxes', $this->taxData($request));
    }

    public function taxesExcel(Request $request)
    {
        $report = $this->taxData($request);
        $lines = [['Fecha', 'Comprobante', 'Tercero', 'Código PUC', 'Cuenta', 'Detalle', 'Débito', 'Crédito']];
        foreach ($report['rows'] as $row) {
            $lines[] = [
                $row->date,
                $row->document,
                $row->third_party,
                $row->code,
                $row->account,
                $row->detail,
                number_format((float) $row->debit, 2, '.', ''),
                number_format((float) $row->credit, 2, '.', ''),
            ];
        }
        $content = collect($lines)->map(fn ($line) => collect($line)->map(fn ($value) => '"'.str_replace('"', '""', (string) $value).'"')->implode(';'))->implode("\r\n");

        return response("\xEF\xBB\xBF".$content, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="reporte-impuestos-'.$report['from'].'-'.$report['to'].'.csv"',
        ]);
    }

    private function taxData(Request $request): array
    {
        $companyId = (int) session('company_id');
        $filters = validator([
            'from' => $request->query('from', now()->startOfMonth()->toDateString()),
            'to' => $request->query('to', now()->toDateString()),
            'account_from' => $request->query('account_from'),
            'account_to' => $request->query('account_to'),
        ], [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'account_from' => ['nullable', 'integer', Rule::exists('chart_of_accounts', 'id')->where('company_id', $companyId)],
            'account_to' => ['nullable', 'integer', Rule::exists('chart_of_accounts', 'id')->where('company_id', $companyId)],
        ], [
            'to.after_or_equal' => 'La fecha final debe ser igual o posterior a la fecha inicial.',
            'account_from.exists' => 'La cuenta inicial no pertenece a la empresa activa.',
            'account_to.exists' => 'La cuenta final no pertenece a la empresa activa.',
        ])->validate();

        $accounts = ChartOfAccount::query()
            ->where('active', true)
            ->where('allows_posting', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name']);
        $accountFrom = $accounts->firstWhere('id', (int) ($filters['account_from'] ?? 0));
        $accountTo = $accounts->firstWhere('id', (int) ($filters['account_to'] ?? 0));

        $rows = DB::table('accounting_voucher_lines as lines')
            ->join('accounting_vouchers as vouchers', 'vouchers.id', '=', 'lines.accounting_voucher_id')
            ->join('chart_of_accounts as accounts', 'accounts.id', '=', 'lines.chart_of_account_id')
            ->where('lines.company_id', $companyId)
            ->where('vouchers.company_id', $companyId)
            ->where('accounts.company_id', $companyId)
            ->whereNull('vouchers.deleted_at')
            ->whereBetween('vouchers.voucher_date', [$filters['from'], $filters['to']])
            ->when($accountFrom, fn ($query) => $query->where('accounts.code', '>=', $accountFrom->code))
            ->when($accountTo, fn ($query) => $query->where('accounts.code', '<=', $accountTo->code))
            ->orderBy('vouchers.voucher_date')
            ->orderBy('accounts.code')
            ->select([
                'vouchers.voucher_date as date',
                'vouchers.consecutive as document',
                'vouchers.third_party',
                'accounts.code',
                'accounts.name as account',
                'lines.detail',
                'lines.debit',
                'lines.credit',
            ])
            ->get();

        return [
            'from' => $filters['from'],
            'to' => $filters['to'],
            'accountFrom' => $accountFrom,
            'accountTo' => $accountTo,
            'accounts' => $accounts,
            'rows' => $rows,
        ];
    }
}
