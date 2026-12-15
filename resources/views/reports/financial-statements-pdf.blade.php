<!doctype html>
<html lang="es">
<head>
	<meta charset="UTF-8">
	<title>Estados financieros {{ $report['from'] }} - {{ $report['to'] }}</title>
	<style>
		@page { margin: 22px; }
		body { color: #1f2937; font-family: DejaVu Sans, sans-serif; font-size: 10px; }
		h1 { color: #134e4a; font-size: 20px; margin-bottom: 4px; }
		h2 { color: #134e4a; font-size: 15px; margin: 0 0 10px; }
		h3 { color: #374151; font-size: 11px; margin: 12px 0 4px; }
		p { margin: 4px 0; }
		.financial-statement { page-break-after: always; }
		.financial-statement:last-child { page-break-after: auto; }
		.financial-table { border-collapse: collapse; margin: 4px 0 10px; width: 100%; }
		.financial-table th, .financial-table td { border: 1px solid #d1d5db; padding: 5px; }
		.financial-table th { background: #f3f4f6; text-align: left; }
		.amount { text-align: right; white-space: nowrap; }
		.total { background: #f9fafb; font-weight: bold; }
		.note { color: #6b7280; font-size: 9px; }
	</style>
</head>
<body>
	<h1>Estados financieros</h1>
	<p><strong>{{ $report['company']->name }}</strong></p>
	<p>Período: {{ $report['from'] }} al {{ $report['to'] }}</p>
	@include('reports.partials.financial-statements-content')
</body>
</html>
