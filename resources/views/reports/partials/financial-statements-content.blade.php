<section class="financial-statement mb-5 rounded-xl border border-gray-200 bg-white p-5">
	<h2 class="mb-3 text-lg font-bold text-gray-800">1. Estado de situación financiera al {{ $report['to'] }}</h2>
	<p class="note mb-3 text-xs text-gray-500">La utilidad o pérdida del ejercicio se calcula desde el inicio del año hasta la fecha de corte.</p>
	<table class="financial-table w-full border-collapse text-sm">
		<thead>
			<tr><th>Código PUC</th><th>Cuenta</th><th class="amount text-right">Saldo</th></tr>
		</thead>
		<tbody>
			<tr class="total"><td colspan="3">ACTIVOS</td></tr>
			@foreach ($report['balanceSheet']['assets']['accounts'] as $account)
				<tr><td>{{ $account['code'] }}</td><td>{{ $account['name'] }}</td><td class="amount text-right">${{ number_format($account['closing'], 2, ',', '.') }}</td></tr>
			@endforeach
			<tr class="total"><td colspan="2">TOTAL ACTIVOS</td><td class="amount text-right">${{ number_format($report['balanceSheet']['totalAssets'], 2, ',', '.') }}</td></tr>
			<tr class="total"><td colspan="3">PASIVOS</td></tr>
			@foreach ($report['balanceSheet']['liabilities']['accounts'] as $account)
				<tr><td>{{ $account['code'] }}</td><td>{{ $account['name'] }}</td><td class="amount text-right">${{ number_format($account['closing'], 2, ',', '.') }}</td></tr>
			@endforeach
			<tr class="total"><td colspan="2">TOTAL PASIVOS</td><td class="amount text-right">${{ number_format($report['balanceSheet']['totalLiabilities'], 2, ',', '.') }}</td></tr>
			<tr class="total"><td colspan="3">PATRIMONIO</td></tr>
			@foreach ($report['balanceSheet']['equity']['accounts'] as $account)
				<tr><td>{{ $account['code'] }}</td><td>{{ $account['name'] }}</td><td class="amount text-right">${{ number_format($account['closing'], 2, ',', '.') }}</td></tr>
			@endforeach
			<tr><td colspan="2">Resultado acumulado del ejercicio al corte</td><td class="amount text-right">${{ number_format($report['balanceSheet']['currentYearResult'], 2, ',', '.') }}</td></tr>
			<tr class="total"><td colspan="2">TOTAL PATRIMONIO</td><td class="amount text-right">${{ number_format($report['balanceSheet']['totalEquity'], 2, ',', '.') }}</td></tr>
			<tr class="total"><td colspan="2">Diferencia (activos - pasivos - patrimonio)</td><td class="amount text-right">${{ number_format($report['balanceSheet']['difference'], 2, ',', '.') }}</td></tr>
		</tbody>
	</table>
</section>

<section class="financial-statement mb-5 rounded-xl border border-gray-200 bg-white p-5">
	<h2 class="mb-3 text-lg font-bold text-gray-800">2. Estado de resultados</h2>
	<p class="note mb-3 text-xs text-gray-500">Período: {{ $report['from'] }} al {{ $report['to'] }}</p>
	<table class="financial-table w-full border-collapse text-sm">
		<thead>
			<tr><th>Código PUC</th><th>Cuenta</th><th class="amount text-right">Movimiento del período</th></tr>
		</thead>
		<tbody>
			<tr class="total"><td colspan="3">INGRESOS</td></tr>
			@foreach ($report['incomeStatement']['revenues']['accounts'] as $account)
				<tr><td>{{ $account['code'] }}</td><td>{{ $account['name'] }}</td><td class="amount text-right">${{ number_format($account['period'], 2, ',', '.') }}</td></tr>
			@endforeach
			<tr class="total"><td colspan="2">TOTAL INGRESOS</td><td class="amount text-right">${{ number_format($report['incomeStatement']['revenues']['total'], 2, ',', '.') }}</td></tr>
			<tr class="total"><td colspan="3">COSTOS</td></tr>
			@foreach ($report['incomeStatement']['costs']['accounts'] as $account)
				<tr><td>{{ $account['code'] }}</td><td>{{ $account['name'] }}</td><td class="amount text-right">${{ number_format($account['period'], 2, ',', '.') }}</td></tr>
			@endforeach
			<tr class="total"><td colspan="2">TOTAL COSTOS</td><td class="amount text-right">${{ number_format($report['incomeStatement']['costs']['total'], 2, ',', '.') }}</td></tr>
			<tr class="total"><td colspan="2">UTILIDAD BRUTA</td><td class="amount text-right">${{ number_format($report['incomeStatement']['grossProfit'], 2, ',', '.') }}</td></tr>
			<tr class="total"><td colspan="3">GASTOS</td></tr>
			@foreach ($report['incomeStatement']['expenses']['accounts'] as $account)
				<tr><td>{{ $account['code'] }}</td><td>{{ $account['name'] }}</td><td class="amount text-right">${{ number_format($account['period'], 2, ',', '.') }}</td></tr>
			@endforeach
			<tr class="total"><td colspan="2">TOTAL GASTOS</td><td class="amount text-right">${{ number_format($report['incomeStatement']['expenses']['total'], 2, ',', '.') }}</td></tr>
			<tr class="total"><td colspan="2">RESULTADO DEL PERÍODO</td><td class="amount text-right">${{ number_format($report['incomeStatement']['netIncome'], 2, ',', '.') }}</td></tr>
		</tbody>
	</table>
</section>

<section class="financial-statement mb-5 rounded-xl border border-gray-200 bg-white p-5">
	<h2 class="mb-3 text-lg font-bold text-gray-800">3. Estado de flujo de efectivo</h2>
	<p class="note mb-3 text-xs text-gray-500">Incluye cuentas PUC de efectivo y equivalentes clase 1 cuyo código inicia en 11. La clasificación usa las clases PUC de las contrapartidas.</p>
	<table class="financial-table w-full border-collapse text-sm">
		<thead>
			<tr><th>Concepto</th><th class="amount text-right">Valor</th></tr>
		</thead>
		<tbody>
			<tr><td>Saldo inicial de efectivo y equivalentes</td><td class="amount text-right">${{ number_format($report['cashFlow']['opening'], 2, ',', '.') }}</td></tr>
			<tr><td>Flujo de actividades de operación</td><td class="amount text-right">${{ number_format($report['cashFlow']['operating'], 2, ',', '.') }}</td></tr>
			<tr><td>Flujo de actividades de inversión</td><td class="amount text-right">${{ number_format($report['cashFlow']['investing'], 2, ',', '.') }}</td></tr>
			<tr><td>Flujo de actividades de financiación</td><td class="amount text-right">${{ number_format($report['cashFlow']['financing'], 2, ',', '.') }}</td></tr>
			<tr class="total"><td>Variación neta del efectivo</td><td class="amount text-right">${{ number_format($report['cashFlow']['netChange'], 2, ',', '.') }}</td></tr>
			<tr class="total"><td>Saldo final contabilizado</td><td class="amount text-right">${{ number_format($report['cashFlow']['closing'], 2, ',', '.') }}</td></tr>
			<tr><td>Diferencia de conciliación</td><td class="amount text-right">${{ number_format($report['cashFlow']['reconciliationDifference'], 2, ',', '.') }}</td></tr>
		</tbody>
	</table>
	<table class="financial-table w-full border-collapse text-sm">
		<thead><tr><th>Código PUC</th><th>Cuenta de efectivo</th><th class="amount text-right">Saldo inicial</th><th class="amount text-right">Saldo al corte</th></tr></thead>
		<tbody>
			@foreach ($report['cashFlow']['accounts'] as $account)
				<tr><td>{{ $account['code'] }}</td><td>{{ $account['name'] }}</td><td class="amount text-right">${{ number_format($account['opening'], 2, ',', '.') }}</td><td class="amount text-right">${{ number_format($account['closing'], 2, ',', '.') }}</td></tr>
			@endforeach
		</tbody>
	</table>
</section>

<section class="financial-statement mb-5 rounded-xl border border-gray-200 bg-white p-5">
	<h2 class="mb-3 text-lg font-bold text-gray-800">4. Estado de cambios en el patrimonio</h2>
	<p class="note mb-3 text-xs text-gray-500">Período: {{ $report['from'] }} al {{ $report['to'] }}</p>
	<table class="financial-table w-full border-collapse text-sm">
		<thead>
			<tr><th>Código PUC</th><th>Cuenta</th><th class="amount text-right">Saldo inicial</th><th class="amount text-right">Movimiento</th><th class="amount text-right">Saldo al corte</th></tr>
		</thead>
		<tbody>
			@foreach ($report['changesEquity']['accounts'] as $account)
				<tr><td>{{ $account['code'] }}</td><td>{{ $account['name'] }}</td><td class="amount text-right">${{ number_format($account['opening'], 2, ',', '.') }}</td><td class="amount text-right">${{ number_format($account['period'], 2, ',', '.') }}</td><td class="amount text-right">${{ number_format($account['closing'], 2, ',', '.') }}</td></tr>
			@endforeach
			<tr><td colspan="2">Resultados de períodos anteriores no cerrados</td><td class="amount text-right">${{ number_format($report['changesEquity']['openingAccumulatedResult'], 2, ',', '.') }}</td><td class="amount text-right">—</td><td class="amount text-right">—</td></tr>
			<tr class="total"><td colspan="2">Patrimonio inicial</td><td class="amount text-right">${{ number_format($report['changesEquity']['opening'], 2, ',', '.') }}</td><td colspan="2"></td></tr>
			<tr><td colspan="2">Movimientos en cuentas patrimoniales</td><td colspan="2" class="amount text-right">${{ number_format($report['changesEquity']['accountMovements'], 2, ',', '.') }}</td><td></td></tr>
			<tr><td colspan="2">Resultado del período</td><td colspan="2" class="amount text-right">${{ number_format($report['changesEquity']['periodResult'], 2, ',', '.') }}</td><td></td></tr>
			<tr class="total"><td colspan="2">PATRIMONIO AL CIERRE</td><td colspan="2"></td><td class="amount text-right">${{ number_format($report['changesEquity']['closing'], 2, ',', '.') }}</td></tr>
		</tbody>
	</table>
</section>
