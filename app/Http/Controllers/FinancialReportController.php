<?php

namespace App\Http\Controllers;

use App\Models\PaymentMethod;
use App\Services\FinancialReportService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class FinancialReportController extends Controller
{
    public function __construct(private readonly FinancialReportService $reports) {}

    public function show(Request $request, string $report): View
    {
        $definition = $this->definition($report);
        $filters = $this->filters($request);

        return view('reports.financial.show', [
            'key' => $report,
            'definition' => $definition,
            'filters' => $filters,
            'result' => $this->reports->build($report, $filters),
            'query' => $request->query(),
        ]);
    }

    public function excel(Request $request, string $report): BinaryFileResponse
    {
        $this->definition($report);
        $result = $this->reports->build($report, $this->filters($request));

        return $this->spreadsheet($result['title'], $result['subtitle'], $result['columns'], $result['rows'], $result['totals'], $report);
    }

    public function cashBanks(Request $request): View
    {
        $filters = $this->periodFilters($request);
        $methods = $this->reports->cashBankMethods();
        $selected = $request->filled('method') ? $methods->firstWhere('id', $request->integer('method')) : null;

        return view('reports.cash-banks', [
            'filters' => $filters,
            'summary' => $this->reports->cashBankSummary($filters['from'], $filters['to']),
            'selected' => $selected,
            'movements' => $selected ? $this->reports->cashBankMovements($selected, $filters['from'], $filters['to']) : null,
        ]);
    }

    public function cashBanksExcel(Request $request): BinaryFileResponse
    {
        $filters = $this->periodFilters($request);
        $subtitle = 'Del '.date('d/m/Y', strtotime($filters['from'])).' al '.date('d/m/Y', strtotime($filters['to']));

        if ($request->filled('method')) {
            $method = PaymentMethod::query()->whereNotNull('chart_of_account_id')->findOrFail($request->integer('method'));
            $result = $this->reports->cashBankMovements($method, $filters['from'], $filters['to']);

            return $this->spreadsheet('Movimientos de '.($method->is_cash ? 'caja' : 'banco').' - '.$method->name, $subtitle, $result['columns'], $result['rows'], $result['totals'], 'caja-bancos-movimientos');
        }

        $result = $this->reports->cashBankSummary($filters['from'], $filters['to']);

        return $this->spreadsheet('Caja y bancos', $subtitle, $result['columns'], $result['rows'], $result['totals'], 'caja-bancos');
    }

    /**
     * @return array{label: string, group: string, description: string, filters: list<string>}
     */
    private function definition(string $report): array
    {
        abort_unless(array_key_exists($report, FinancialReportService::REPORTS), 404);

        return FinancialReportService::REPORTS[$report];
    }

    /**
     * @return array{from: string, to: string, account_from: ?string, account_to: ?string, third_party: ?string, item: ?string, credit_days: int}
     */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'account_from' => ['nullable', 'string', 'max:20'],
            'account_to' => ['nullable', 'string', 'max:20'],
            'third_party' => ['nullable', 'string', 'max:255'],
            'item' => ['nullable', 'string', 'max:255'],
            'credit_days' => ['nullable', 'integer', 'min:0', 'max:365'],
        ], [
            'from.date_format' => 'La fecha inicial debe tener el formato AAAA-MM-DD.',
            'to.date_format' => 'La fecha final debe tener el formato AAAA-MM-DD.',
            'to.after_or_equal' => 'La fecha final debe ser igual o posterior a la fecha inicial.',
        ]);

        return [
            'from' => $data['from'] ?? now()->startOfYear()->toDateString(),
            'to' => $data['to'] ?? now()->toDateString(),
            'account_from' => $data['account_from'] ?? null,
            'account_to' => $data['account_to'] ?? null,
            'third_party' => $data['third_party'] ?? null,
            'item' => $data['item'] ?? null,
            'credit_days' => (int) ($data['credit_days'] ?? 30),
        ];
    }

    /**
     * @return array{from: string, to: string}
     */
    private function periodFilters(Request $request): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'method' => ['nullable', 'integer'],
        ]);

        return [
            'from' => $data['from'] ?? now()->startOfMonth()->toDateString(),
            'to' => $data['to'] ?? now()->toDateString(),
        ];
    }

    /**
     * @param  list<array{key: string, label: string, type: string}>  $columns
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, float>  $totals
     */
    private function spreadsheet(string $title, string $subtitle, array $columns, array $rows, array $totals, string $name): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'report-').'.xlsx';
        $writer = new Writer;
        foreach ($columns as $index => $column) {
            $writer->getOptions()->setColumnWidth(match ($column['type']) {
                'money' => 18,
                'date', 'int' => 14,
                default => 34,
            }, $index + 1);
        }
        $writer->openToFile($path);

        $bold = (new Style)->setFontBold();
        $header = (new Style)->setFontBold()->setFontColor(Color::WHITE)->setBackgroundColor('227C70');
        $money = (new Style)->setFormat('#,##0.00');
        $moneyBold = (new Style)->setFontBold()->setFormat('#,##0.00');

        $writer->addRow(new Row([Cell::fromValue($title, (new Style)->setFontBold()->setFontSize(14))]));
        $writer->addRow(new Row([Cell::fromValue($subtitle)]));
        $writer->addRow(new Row([Cell::fromValue('')]));
        $writer->addRow(new Row(array_map(fn (array $column) => Cell::fromValue($column['label'], $header), $columns)));

        foreach ($rows as $row) {
            $emphasis = isset($row['_kind']);
            $writer->addRow(new Row(array_map(function (array $column) use ($row, $emphasis, $bold, $money, $moneyBold): Cell {
                $value = $row[$column['key']] ?? null;

                return match ($column['type']) {
                    'money' => $value === null ? Cell::fromValue('') : Cell::fromValue((float) $value, $emphasis ? $moneyBold : $money),
                    'date' => Cell::fromValue($value ? date('d/m/Y', strtotime((string) $value)) : '', $emphasis ? $bold : null),
                    'int' => $value === null ? Cell::fromValue('') : Cell::fromValue((int) $value, $emphasis ? $bold : null),
                    default => Cell::fromValue((string) ($value ?? ''), $emphasis ? $bold : null),
                };
            }, $columns)));
        }

        if ($totals !== []) {
            $writer->addRow(new Row(array_map(function (array $column) use ($columns, $totals, $bold, $moneyBold): Cell {
                if ($column['key'] === $columns[0]['key']) {
                    return Cell::fromValue('TOTAL', $bold);
                }

                return array_key_exists($column['key'], $totals)
                    ? Cell::fromValue((float) $totals[$column['key']], $moneyBold)
                    : Cell::fromValue('');
            }, $columns)));
        }

        $writer->close();

        return response()->download($path, $name.'-'.now()->format('Ymd-His').'.xlsx')->deleteFileAfterSend();
    }
}
