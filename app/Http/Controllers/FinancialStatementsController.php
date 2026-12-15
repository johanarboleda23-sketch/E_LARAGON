<?php

namespace App\Http\Controllers;

use App\Services\FinancialStatementsReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class FinancialStatementsController extends Controller
{
    public function index(Request $request, FinancialStatementsReportService $reportService): View
    {
        $filters = $this->filters($request);
        $report = $reportService->generate((int) session('company_id'), $filters['from'], $filters['to']);

        return view('reports.financial-statements', compact('report'));
    }

    public function excel(Request $request, FinancialStatementsReportService $reportService): BinaryFileResponse
    {
        $filters = $this->filters($request);
        $report = $reportService->generate((int) session('company_id'), $filters['from'], $filters['to']);
        $path = tempnam(sys_get_temp_dir(), 'financial-statements-');

        if ($path === false) {
            throw new \RuntimeException('No fue posible preparar el archivo Excel.');
        }

        $writer = new Writer;

        try {
            $writer->openToFile($path);

            foreach ($this->spreadsheetRows($report) as $row) {
                $writer->addRow(Row::fromValues($row));
            }

            $writer->close();
        } catch (Throwable $exception) {
            if (is_file($path)) {
                unlink($path);
            }

            throw $exception;
        }

        $filename = sprintf('estados-financieros-%s-%s.xlsx', $filters['from'], $filters['to']);

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    public function pdf(Request $request, FinancialStatementsReportService $reportService): Response
    {
        $filters = $this->filters($request);
        $report = $reportService->generate((int) session('company_id'), $filters['from'], $filters['to']);
        $filename = sprintf('estados-financieros-%s-%s.pdf', $filters['from'], $filters['to']);

        return Pdf::loadView('reports.financial-statements-pdf', compact('report'))
            ->setPaper('letter', 'landscape')
            ->download($filename);
    }

    /**
     * @return array{from: string, to: string}
     */
    private function filters(Request $request): array
    {
        return validator([
            'from' => $request->query('from', now()->startOfMonth()->toDateString()),
            'to' => $request->query('to', now()->toDateString()),
        ], [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ], [
            'from.required' => 'Indica la fecha inicial.',
            'from.date_format' => 'La fecha inicial debe tener el formato AAAA-MM-DD.',
            'to.required' => 'Indica la fecha final.',
            'to.date_format' => 'La fecha final debe tener el formato AAAA-MM-DD.',
            'to.after_or_equal' => 'La fecha final debe ser igual o posterior a la fecha inicial.',
        ])->validate();
    }

    /**
     * @param  array<string, mixed>  $report
     * @return \Generator<int, array<int, string|int|float|null>>
     */
    private function spreadsheetRows(array $report): \Generator
    {
        $balanceSheet = $report['balanceSheet'];
        $incomeStatement = $report['incomeStatement'];
        $cashFlow = $report['cashFlow'];
        $changesEquity = $report['changesEquity'];

        yield ['ESTADOS FINANCIEROS'];
        yield ['Empresa', $report['company']->name];
        yield ['Período', $report['from'].' al '.$report['to']];
        yield [];
        yield ['ESTADO DE SITUACIÓN FINANCIERA', 'Al '.$report['to']];
        yield ['ACTIVOS'];
        yield ['Código PUC', 'Cuenta', 'Saldo'];

        foreach ($balanceSheet['assets']['accounts'] as $account) {
            yield [$account['code'], $account['name'], $account['closing']];
        }

        yield ['TOTAL ACTIVOS', '', $balanceSheet['totalAssets']];
        yield ['PASIVOS'];

        foreach ($balanceSheet['liabilities']['accounts'] as $account) {
            yield [$account['code'], $account['name'], $account['closing']];
        }

        yield ['TOTAL PASIVOS', '', $balanceSheet['totalLiabilities']];
        yield ['PATRIMONIO'];

        foreach ($balanceSheet['equity']['accounts'] as $account) {
            yield [$account['code'], $account['name'], $account['closing']];
        }

        yield ['Resultado acumulado del ejercicio al corte', '', $balanceSheet['currentYearResult']];
        yield ['TOTAL PATRIMONIO', '', $balanceSheet['totalEquity']];
        yield ['Diferencia (activos - pasivos - patrimonio)', '', $balanceSheet['difference']];
        yield [];
        yield ['ESTADO DE RESULTADOS', $report['from'].' al '.$report['to']];
        yield ['INGRESOS'];

        foreach ($incomeStatement['revenues']['accounts'] as $account) {
            yield [$account['code'], $account['name'], $account['period']];
        }

        yield ['TOTAL INGRESOS', '', $incomeStatement['revenues']['total']];
        yield ['COSTOS'];

        foreach ($incomeStatement['costs']['accounts'] as $account) {
            yield [$account['code'], $account['name'], $account['period']];
        }

        yield ['TOTAL COSTOS', '', $incomeStatement['costs']['total']];
        yield ['UTILIDAD BRUTA', '', $incomeStatement['grossProfit']];
        yield ['GASTOS'];

        foreach ($incomeStatement['expenses']['accounts'] as $account) {
            yield [$account['code'], $account['name'], $account['period']];
        }

        yield ['TOTAL GASTOS', '', $incomeStatement['expenses']['total']];
        yield ['RESULTADO DEL PERÍODO', '', $incomeStatement['netIncome']];
        yield [];
        yield ['ESTADO DE FLUJO DE EFECTIVO', $report['from'].' al '.$report['to']];
        yield ['Saldo inicial de efectivo y equivalentes', $cashFlow['opening']];
        yield ['Flujo de actividades de operación', $cashFlow['operating']];
        yield ['Flujo de actividades de inversión', $cashFlow['investing']];
        yield ['Flujo de actividades de financiación', $cashFlow['financing']];
        yield ['Variación neta del efectivo', $cashFlow['netChange']];
        yield ['Saldo final contabilizado', $cashFlow['closing']];
        yield ['Diferencia de conciliación', $cashFlow['reconciliationDifference']];
        yield ['Código PUC', 'Cuenta de efectivo', 'Saldo inicial', 'Saldo al corte'];

        foreach ($cashFlow['accounts'] as $account) {
            yield [$account['code'], $account['name'], $account['opening'], $account['closing']];
        }

        yield [];
        yield ['ESTADO DE CAMBIOS EN EL PATRIMONIO', $report['from'].' al '.$report['to']];
        yield ['Código PUC', 'Cuenta', 'Saldo inicial', 'Movimiento', 'Saldo al corte'];

        foreach ($changesEquity['accounts'] as $account) {
            yield [$account['code'], $account['name'], $account['opening'], $account['period'], $account['closing']];
        }

        yield ['Resultados de períodos anteriores no cerrados', '', $changesEquity['openingAccumulatedResult']];
        yield ['Patrimonio inicial', '', $changesEquity['opening']];
        yield ['Movimientos en cuentas patrimoniales', '', $changesEquity['accountMovements']];
        yield ['Resultado del período', '', $changesEquity['periodResult']];
        yield ['PATRIMONIO AL CIERRE', '', $changesEquity['closing']];
    }
}
