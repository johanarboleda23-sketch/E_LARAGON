<?php

namespace App\Http\Controllers;

use App\Models\ChartOfAccount;
use App\Models\Company;
use App\Models\PaymentMethod;
use App\Models\Purchase;
use App\Models\SupportDocument;
use App\Models\ThirdParty;
use App\Services\FinancialReportService;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ReportCenterController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        if ($request->hasAny(['from', 'to', 'type'])) {
            return app(ReportController::class)->index($request);
        }

        return view('reports.home', ['reportDefinitions' => FinancialReportService::REPORTS]);
    }

    public function cashBank(): View
    {
        $companyId = (int) session('company_id');
        $accountIds = PaymentMethod::query()->whereNotNull('chart_of_account_id')->pluck('chart_of_account_id');
        $balances = DB::table('accounting_voucher_lines as lines')
            ->join('accounting_vouchers as vouchers', 'vouchers.id', '=', 'lines.accounting_voucher_id')
            ->where('lines.company_id', $companyId)
            ->where('vouchers.company_id', $companyId)
            ->whereNull('vouchers.deleted_at')
            ->select('lines.chart_of_account_id')
            ->selectRaw('SUM(lines.debit) as debit_total, SUM(lines.credit) as credit_total')
            ->groupBy('lines.chart_of_account_id');

        $accounts = ChartOfAccount::query()
            ->where('active', true)
            ->where('allows_posting', true)
            ->where(function ($query) use ($accountIds): void {
                $query->where('code', 'like', '1105%')
                    ->orWhere('code', 'like', '1110%');
                if ($accountIds->isNotEmpty()) {
                    $query->orWhereIn('id', $accountIds);
                }
            })
            ->leftJoinSub($balances, 'account_balances', function (JoinClause $join): void {
                $join->on('chart_of_accounts.id', '=', 'account_balances.chart_of_account_id');
            })
            ->select('chart_of_accounts.*')
            ->selectRaw('COALESCE(account_balances.debit_total, 0) as debit_total')
            ->selectRaw('COALESCE(account_balances.credit_total, 0) as credit_total')
            ->selectRaw('COALESCE(account_balances.debit_total, 0) - COALESCE(account_balances.credit_total, 0) as balance')
            ->orderBy('code')
            ->get();

        return view('reports.cash-bank', compact('accounts'));
    }

    public function certificates(): View
    {
        $thirdParties = ThirdParty::query()
            ->where(fn ($query) => $query->where('is_supplier', true)->orWhere('is_customer', true))
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'is_supplier', 'is_customer']);

        return view('reports.certificates', compact('thirdParties'));
    }

    public function sendCertificate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'third_party_id' => ['required', 'integer', Rule::exists('third_parties', 'id')->where('company_id', (int) session('company_id'))],
            'email' => ['required', 'email', 'max:255'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $thirdParty = ThirdParty::query()->findOrFail($data['third_party_id']);
        $transactions = $this->withholdingTransactions($thirdParty, $data['from'], $data['to']);

        if ($transactions->isEmpty()) {
            return back()->withErrors(['third_party_id' => 'No hay retenciones registradas para este tercero en el período seleccionado.'])->withInput();
        }

        $company = Company::find(session('company_id'));
        $total = $transactions->sum('amount');
        $body = "Resumen de retenciones\nEmpresa: ".($company?->name ?? 'Empresa')."\nTercero: {$thirdParty->name}\nPeríodo: {$data['from']} al {$data['to']}\n\n";
        foreach ($transactions as $transaction) {
            $body .= "{$transaction['date']} | {$transaction['type']} {$transaction['document']} | Retención: $".number_format($transaction['amount'], 2, ',', '.')."\n";
        }
        $body .= "\nTotal de retenciones: $".number_format($total, 2, ',', '.');

        Mail::raw($body, function ($message) use ($data, $thirdParty): void {
            $message->to($data['email'])->subject('Resumen de retenciones · '.$thirdParty->name);
        });

        return to_route('reports.certificates')->with('success', 'Resumen de retenciones enviado por correo.');
    }

    public function requestCertificate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'third_party_id' => ['required', 'integer', Rule::exists('third_parties', 'id')->where('company_id', (int) session('company_id'))],
            'email' => ['required', 'email', 'max:255'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $thirdParty = ThirdParty::query()->findOrFail($data['third_party_id']);
        $company = Company::find(session('company_id'));
        $body = "Cordial saludo,\n\nSolicitamos el certificado de retenciones practicadas a ".($company?->name ?? 'nuestra empresa')." durante el período {$data['from']} al {$data['to']}.\n\nAgradecemos enviarlo a este correo.\n\nSaludos,\n".($company?->name ?? '');

        Mail::raw($body, function ($message) use ($data, $thirdParty): void {
            $message->to($data['email'])->subject('Solicitud de certificado de retenciones · '.$thirdParty->name);
        });

        return to_route('reports.certificates')->with('success', 'Solicitud de certificado enviada por correo.');
    }

    /**
     * @return Collection<int, array{date: string, type: string, document: string, amount: float}>
     */
    private function withholdingTransactions(ThirdParty $thirdParty, string $from, string $to)
    {
        $purchases = Purchase::query()
            ->where('provider', $thirdParty->name)
            ->whereBetween('purchase_date', [$from, $to])
            ->where('retefuente', '>', 0)
            ->get(['purchase_date', 'invoice_number', 'retefuente'])
            ->map(fn (Purchase $purchase): array => [
                'date' => $purchase->purchase_date->toDateString(),
                'type' => 'Compra',
                'document' => $purchase->invoice_number,
                'amount' => (float) $purchase->retefuente,
            ]);

        $supportDocuments = SupportDocument::query()
            ->where('third_party_id', $thirdParty->id)
            ->whereBetween('document_date', [$from, $to])
            ->where('retention_total', '>', 0)
            ->get(['document_date', 'consecutive', 'retention_total'])
            ->map(fn (SupportDocument $document): array => [
                'date' => $document->document_date->toDateString(),
                'type' => 'Documento soporte',
                'document' => $document->consecutive,
                'amount' => (float) $document->retention_total,
            ]);

        return $purchases->concat($supportDocuments)->sortBy('date')->values();
    }
}
