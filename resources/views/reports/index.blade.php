<x-app-layout>
	<x-slot name="header">
		<div class="flex items-center justify-between">
			<h2 class="text-xl font-bold text-gray-800">Reportes e informes</h2>
			<a href="{{ route('dashboard') }}" class="rounded border px-3 py-2 text-xs">Tablero</a>
		</div>
	</x-slot>

	<div class="min-h-screen bg-gray-50 p-5">
		<div class="mx-auto max-w-7xl rounded-xl bg-white p-5 shadow-sm">
			<section class="mb-6" aria-labelledby="financial-reports-title"
				x-data="{ open: false, current: null, groups: @js($reportGroups), urls: @js($reportUrls),
					pick(report) { this.current = report; this.open = false; this.$nextTick(() => this.$refs.dialog.showModal()); },
					uses(filter) { return this.current && this.current.filters.includes(filter); },
					show() { return this.urls.show.replace('__KEY__', this.current.key); },
					excel() { return this.urls.excel.replace('__KEY__', this.current.key); } }"
				@keydown.escape.window="open = false">
				<div class="mb-4 flex flex-wrap items-end justify-between gap-2">
					<div>
						<p class="text-[11px] font-bold uppercase tracking-[0.18em] text-[#8b9992]">Centro de informes</p>
						<h3 id="financial-reports-title" class="mt-1 text-xl font-black text-[#192522]">Reportes financieros</h3>
					</div>
					<span class="text-xs font-medium text-[#71807a]">Elige un reporte, indica cuentas, tercero y fechas, y descárgalo en Excel.</span>
				</div>
				<div class="grid gap-5 md:grid-cols-2">
					<a href="{{ route('reports.cash-banks') }}" class="group flex min-h-40 flex-col rounded-2xl border border-[#d7e8e2] bg-white p-6 shadow-sm transition hover:-translate-y-1 hover:border-[#227c70] hover:shadow-lg focus:outline-none focus:ring-2 focus:ring-[#227c70]">
						<span class="flex h-11 w-11 items-center justify-center rounded-xl bg-[#edf7f4] text-xl text-[#227c70]" aria-hidden="true">$</span>
						<h4 class="mt-4 text-lg font-black text-[#192522]">Caja / Bancos</h4>
						<p class="mt-1 text-sm leading-6 text-[#71807a]">Saldos y movimientos de cada caja y cuenta bancaria, con descarga en Excel.</p>
						<span class="mt-auto pt-3 text-sm font-bold text-[#227c70]">Abrir módulo <span class="transition group-hover:translate-x-1" aria-hidden="true">&rarr;</span></span>
					</a>
					<div class="relative flex min-h-40 flex-col rounded-2xl border border-[#d7dfd8] bg-white p-6 shadow-sm">
						<span class="flex h-11 w-11 items-center justify-center rounded-xl bg-[#f1f4f2] text-xl text-[#192522]" aria-hidden="true">&#9636;</span>
						<h4 class="mt-4 text-lg font-black text-[#192522]">Lista de reportes</h4>
						<p class="mt-1 text-sm leading-6 text-[#71807a]">Auxiliares, libro diario, balance general, ventas, compras, terceros, cartera y más.</p>
						<button type="button" @click="open = !open" :aria-expanded="open" aria-haspopup="true" class="mt-auto inline-flex items-center justify-between gap-2 rounded-xl bg-[#227c70] px-4 py-2.5 text-sm font-bold text-white transition hover:bg-[#1a5f55] focus:outline-none focus:ring-2 focus:ring-[#227c70] focus:ring-offset-2">
							<span>Seleccionar reporte</span>
							<svg class="h-4 w-4 transition" :class="open ? 'rotate-180' : ''" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.17l3.71-3.94a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
						</button>
						<div x-show="open" style="display:none" x-transition.origin.top @click.outside="open = false" class="absolute left-4 right-4 top-full z-30 mt-2 max-h-[70vh] overflow-y-auto rounded-2xl border border-[#d7dfd8] bg-white p-2 shadow-2xl" role="menu">
							<template x-for="group in groups" :key="group.name">
								<div class="py-1">
									<p class="px-3 pb-1 pt-2 text-[10px] font-bold uppercase tracking-[0.18em] text-[#8b9992]" x-text="group.name"></p>
									<template x-for="report in group.reports" :key="report.key">
										<button type="button" role="menuitem" @click="pick(report)" class="block w-full rounded-xl px-3 py-2 text-left transition hover:bg-[#edf7f4] focus:bg-[#edf7f4] focus:outline-none">
											<span class="block text-sm font-bold text-[#192522]" x-text="report.label"></span>
											<span class="block text-xs text-[#71807a]" x-text="report.description"></span>
										</button>
									</template>
								</div>
							</template>
						</div>
					</div>
				</div>

				<datalist id="report-account-options">
					@foreach ($retentionAccounts as $account)<option value="{{ $account->code }}">{{ $account->name }}</option>@endforeach
				</datalist>
				<datalist id="report-third-party-options">
					@foreach ($thirdPartyNames as $name)<option value="{{ $name }}"></option>@endforeach
				</datalist>

				<dialog x-ref="dialog" aria-labelledby="report-dialog-title" class="w-full max-w-xl rounded-2xl border border-[#d7dfd8] bg-white p-0 shadow-2xl backdrop:bg-black/50">
					<form method="GET" :action="current ? show() : '#'" class="p-6">
						<div class="flex items-start justify-between gap-4">
							<div>
								<p class="text-[10px] font-bold uppercase tracking-[0.18em] text-[#227c70]" x-text="current?.group"></p>
								<h4 id="report-dialog-title" class="mt-1 text-lg font-black text-[#192522]" x-text="current?.label"></h4>
								<p class="mt-1 text-xs text-[#71807a]" x-text="current?.description"></p>
							</div>
							<button type="button" @click="$refs.dialog.close()" aria-label="Cerrar" class="text-2xl leading-none text-gray-400 hover:text-gray-600">&times;</button>
						</div>
						<div class="mt-5 grid gap-3 sm:grid-cols-2">
							<label class="grid gap-1 text-xs font-bold text-[#52635b]" x-show="uses('dates')">Fecha desde
								<input type="date" name="from" value="{{ now()->startOfYear()->toDateString() }}" :disabled="!uses('dates')" class="rounded-lg border-[#cbd6cf] text-sm">
							</label>
							<label class="grid gap-1 text-xs font-bold text-[#52635b]" x-show="uses('dates') || uses('as_of')"><span x-text="uses('as_of') ? 'Fecha de corte' : 'Fecha hasta'"></span>
								<input type="date" name="to" value="{{ now()->toDateString() }}" :disabled="!(uses('dates') || uses('as_of'))" class="rounded-lg border-[#cbd6cf] text-sm">
							</label>
							<label class="grid gap-1 text-xs font-bold text-[#52635b]" x-show="uses('accounts')">Cuenta contable desde
								<input type="text" name="account_from" list="report-account-options" placeholder="Ej: 1110" :disabled="!uses('accounts')" class="rounded-lg border-[#cbd6cf] text-sm">
							</label>
							<label class="grid gap-1 text-xs font-bold text-[#52635b]" x-show="uses('accounts')">Cuenta contable hasta
								<input type="text" name="account_to" list="report-account-options" placeholder="Vacío = solo la inicial" :disabled="!uses('accounts')" class="rounded-lg border-[#cbd6cf] text-sm">
							</label>
							<label class="grid gap-1 text-xs font-bold text-[#52635b] sm:col-span-2" x-show="uses('third_party')">Tercero
								<input type="text" name="third_party" list="report-third-party-options" placeholder="Nombre o documento (vacío = todos)" :disabled="!uses('third_party')" class="rounded-lg border-[#cbd6cf] text-sm">
							</label>
							<label class="grid gap-1 text-xs font-bold text-[#52635b] sm:col-span-2" x-show="uses('item')">Producto
			\t			<input type="text" name="item" placeholder="Nombre o código (vacío = todos)" :disabled="!uses('item')" class="rounded-lg border-[#cbd6cf] text-sm">
						</label>
						<label class="grid gap-1 text-xs font-bold text-[#52635b]" x-show="uses('credit_days')">Días de crédito
								<input type="number" min="0" max="365" name="credit_days" value="30" :disabled="!uses('credit_days')" class="rounded-lg border-[#cbd6cf] text-sm">
							</label>
						</div>
						<p class="mt-3 text-xs text-[#71807a]" x-show="current && !uses('dates') && !uses('as_of')">Este reporte muestra el estado actual y no requiere fechas.</p>
						<div class="mt-6 flex flex-wrap justify-end gap-2">
							<button type="button" @click="$refs.dialog.close()" class="rounded-lg border border-[#d7dfd8] px-4 py-2.5 text-sm font-bold text-[#52635b]">Cancelar</button>
							<button type="submit" :formaction="current ? excel() : '#'" class="rounded-lg border border-[#227c70] px-4 py-2.5 text-sm font-bold text-[#227c70]">Descargar Excel</button>
							<button type="submit" class="rounded-lg bg-[#227c70] px-4 py-2.5 text-sm font-bold text-white">Ver reporte</button>
						</div>
					</form>
				</dialog>
			</section>

			@if (session('success'))
				<div role="status" class="mb-4 rounded-md border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('success') }}</div>
			@endif
			@if (session('error'))
				<div role="alert" class="mb-4 rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-800">{{ session('error') }}</div>
			@endif
			<form method="GET" action="{{ route('reports.index') }}" class="grid gap-3 md:grid-cols-4">
				<div>
					<label class="mb-1 block text-xs font-semibold">Desde</label>
					<input type="date" name="from" value="{{ old('from', $from) }}" class="w-full rounded border-gray-300 text-sm">
				</div>
				<div>
					<label class="mb-1 block text-xs font-semibold">Hasta</label>
					<input type="date" name="to" value="{{ old('to', $to) }}" class="w-full rounded border-gray-300 text-sm">
				</div>
				<div>
					<label class="mb-1 block text-xs font-semibold">Módulo</label>
					<select name="type" class="w-full rounded border-gray-300 text-sm">
						<option value="all" @selected(old('type', $type) === 'all')>Todos</option>
						<option value="purchases" @selected(old('type', $type) === 'purchases')>Compras</option>
						<option value="sales" @selected(old('type', $type) === 'sales')>Ventas</option>
						<option value="support" @selected(old('type', $type) === 'support')>Documentos soporte</option>
						<option value="payroll" @selected(old('type', $type) === 'payroll')>Nómina</option>
						<option value="commercial" @selected(old('type', $type) === 'commercial')>Comprobantes comerciales (cotizaciones, órdenes, notas)</option>
						<option value="accounting" @selected(old('type', $type) === 'accounting')>Movimientos PUC</option>
						<option value="taxes" @selected(old('type', $type) === 'taxes')>Impuestos (IVA y retefuente)</option>
					</select>
				</div>
				<button class="self-end rounded bg-pink-600 px-3 py-2 text-sm font-bold text-white">Consultar</button>
				<div>
					<label class="mb-1 block text-xs font-semibold">Cuenta PUC desde</label>
					<input type="text" name="account_from" value="{{ old('account_from', $accountFrom) }}" placeholder="Ej: 2365" class="w-full rounded border-gray-300 text-sm">
				</div>
				<div>
					<label class="mb-1 block text-xs font-semibold">Cuenta PUC hasta</label>
					<input type="text" name="account_to" value="{{ old('account_to', $accountTo) }}" placeholder="Ej: 2365" class="w-full rounded border-gray-300 text-sm">
				</div>
				<div>
					<label class="mb-1 block text-xs font-semibold">Tercero (contiene)</label>
					<input type="text" name="third_party" value="{{ old('third_party', $thirdParty) }}" placeholder="Ej: Proveedor S.A.S" class="w-full rounded border-gray-300 text-sm">
				</div>
				<p class="col-span-2 self-end text-xs text-gray-500">La cuenta PUC aplica solo al módulo "Movimientos PUC" (usa la misma cuenta en ambos campos para consultar una sola, o déjalas vacías para ver todos los movimientos auxiliares). El filtro de tercero también aplica a ese módulo, para ver el movimiento auxiliar de una sola persona o empresa.</p>
			</form>

			@if ($errors->any())
				<div role="alert" class="mt-3 rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-700">
					<ul class="list-inside list-disc space-y-1">
						@foreach ($errors->all() as $error)
							<li>{{ $error }}</li>
						@endforeach
					</ul>
				</div>
			@endif

			<div class="mt-5 flex flex-wrap gap-2">
				<a href="{{ route('reports.excel', request()->query()) }}" class="rounded bg-emerald-600 px-3 py-2 text-xs font-bold text-white">⇩ Descargar Excel</a>
				<a href="{{ route('reports.pdf', request()->query()) }}" target="_blank" class="rounded bg-red-600 px-3 py-2 text-xs font-bold text-white">▣ Ver / guardar PDF</a>
			</div>

			<section class="mt-6 rounded-2xl border border-[#d7dfd8] bg-[#f8faf8] p-5" aria-labelledby="retention-certificates-title">
				<div class="flex flex-wrap items-end justify-between gap-4">
					<div>
						<p class="text-[10px] font-bold uppercase tracking-[0.18em] text-[#227c70]">Gestión tributaria</p>
						<h3 id="retention-certificates-title" class="mt-1 text-lg font-black text-[#192522]">Certificados de retención</h3>
						<p class="mt-1 max-w-3xl text-xs leading-relaxed text-[#71807a]">Selecciona las cuentas de retención aplicables a cada tipo de documento. Los valores incluyen reversos contables.</p>
						<p class="mt-1 text-xs text-[#b65338]">Los terceros se identifican por nombre en el comprobante. Revisa destinatarios y valores antes de enviar.</p>
					</div>
					<form method="GET" action="{{ route('reports.index') }}" class="flex items-end gap-2">
						<label class="grid gap-1 text-xs font-bold text-[#52635b]">Año gravable
							<input name="retention_year" type="number" min="2000" max="2100" value="{{ $retentionYear }}" class="w-32 rounded-lg border-[#cbd6cf] text-sm" required>
						</label>
						<button class="rounded-lg border border-[#227c70] px-4 py-2.5 text-xs font-bold text-[#227c70]">Consultar año</button>
					</form>
				</div>
				<div class="mt-4 flex flex-wrap gap-2">
					<form id="retention-customer-form" method="POST" action="{{ route('retention-certificates.generate') }}" class="grid gap-2">
						@csrf <input type="hidden" name="kind" value="customer"><input type="hidden" name="taxable_year" value="{{ $retentionYear }}">
						<label class="grid gap-1 text-xs font-bold text-[#52635b]">Cuentas para certificados a clientes
							<select name="account_ids[]" multiple required class="h-28 min-w-64 rounded-lg border-[#cbd6cf] text-sm">
								@foreach ($retentionAccounts as $account)<option value="{{ $account->id }}">{{ $account->code }} | {{ $account->name }}</option>@endforeach
							</select>
						</label>
						<button class="rounded-lg bg-[#227c70] px-4 py-2.5 text-xs font-bold text-white">Generar certificados a clientes</button>
					</form>
					<form method="POST" action="{{ route('retention-certificates.generate') }}" class="grid gap-2">
						@csrf <input type="hidden" name="kind" value="supplier"><input type="hidden" name="taxable_year" value="{{ $retentionYear }}">
						<label class="grid gap-1 text-xs font-bold text-[#52635b]">Cuentas para solicitudes a proveedores
							<select name="account_ids[]" multiple required class="h-28 min-w-64 rounded-lg border-[#cbd6cf] text-sm">
								@foreach ($retentionAccounts as $account)<option value="{{ $account->id }}">{{ $account->code }} | {{ $account->name }}</option>@endforeach
							</select>
						</label>
						<button class="rounded-lg border border-[#227c70] px-4 py-2.5 text-xs font-bold text-[#227c70]">Generar solicitudes a proveedores</button>
					</form>
					<form method="POST" action="{{ route('retention-certificates.send-all') }}" onsubmit="return confirm('¿Enviar los certificados pendientes a los clientes del año {{ $retentionYear }}?')">
						@csrf <input type="hidden" name="kind" value="customer"><input type="hidden" name="taxable_year" value="{{ $retentionYear }}">
						<button class="rounded-lg bg-[#192522] px-4 py-2.5 text-xs font-bold text-white">Enviar certificados a clientes</button>
					</form>
					<form method="POST" action="{{ route('retention-certificates.send-all') }}" onsubmit="return confirm('¿Enviar las solicitudes pendientes a los proveedores del año {{ $retentionYear }}?')">
						@csrf <input type="hidden" name="kind" value="supplier"><input type="hidden" name="taxable_year" value="{{ $retentionYear }}">
						<button class="rounded-lg border border-[#192522] px-4 py-2.5 text-xs font-bold text-[#192522]">Enviar solicitudes a proveedores</button>
					</form>
				</div>
				<div class="mt-5 overflow-x-auto rounded-xl border border-[#d7dfd8] bg-white">
					<table class="w-full min-w-[900px] text-left text-xs">
						<thead class="bg-[#192522] uppercase tracking-wider text-white"><tr><th class="p-3">Tercero</th><th class="p-3">Tipo</th><th class="p-3">Correo</th><th class="p-3 text-right">Valor</th><th class="p-3">Estado</th><th class="p-3 text-right">Acciones</th></tr></thead>
						<tbody class="divide-y divide-[#e6ede8]">
							@forelse ($retentionCertificates as $certificate)
								<tr><td class="p-3 font-bold text-[#192522]">{{ $certificate->third_party_name }}{{ $certificate->third_party_document ? ' · '.$certificate->third_party_document : '' }}</td><td class="p-3">{{ $certificate->kind === 'customer' ? 'Certificado cliente' : 'Solicitud proveedor' }}</td><td class="p-3 {{ blank($certificate->recipient_email) ? 'font-bold text-red-600' : 'text-[#52635b]' }}">{{ $certificate->recipient_email ?: 'Sin correo registrado' }}</td><td class="p-3 text-right font-bold text-[#227c70]">${{ number_format($certificate->total_amount, 2, ',', '.') }}</td><td class="p-3"><span class="rounded-full px-2 py-1 text-[10px] font-bold {{ $certificate->status === 'sent' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">{{ $certificate->status === 'sent' ? 'Enviado' : 'Borrador' }}</span></td><td class="p-3"><div class="flex justify-end gap-1"><a href="{{ route('retention-certificates.edit', $certificate) }}" class="rounded border border-[#d7dfd8] px-2 py-1 font-bold text-[#52635b]">Editar</a><a href="{{ route('retention-certificates.download', $certificate) }}" target="_blank" class="rounded border border-[#d7dfd8] px-2 py-1 font-bold text-[#227c70]">Descargar</a>@if($certificate->recipient_email)<form method="POST" action="{{ route('retention-certificates.send', $certificate) }}">@csrf<button class="rounded bg-[#227c70] px-2 py-1 font-bold text-white">Enviar</button></form>@endif<form method="POST" action="{{ route('retention-certificates.destroy', $certificate) }}" onsubmit="return confirm('¿Eliminar este registro?')">@csrf @method('DELETE')<button class="rounded border border-red-200 px-2 py-1 font-bold text-red-600">Eliminar</button></form></div></td></tr>
							@empty
								<tr><td colspan="6" class="p-6 text-center text-[#71807a]">Todavía no hay certificados generados para {{ $retentionYear }}.</td></tr>
							@endforelse
						</tbody>
					</table>
				</div>
			</section>

			@if (in_array($type, ['accounting', 'taxes'], true) && $rows->isNotEmpty())
				<div class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
					@foreach ($rows->groupBy('type') as $group => $items)
						<div class="rounded-lg border border-gray-200 bg-gray-50 p-3">
							<p class="text-xs font-semibold text-gray-500">{{ $group }}</p>
							<p class="mt-1 text-lg font-bold text-gray-800">${{ number_format($items->sum('total'), 2) }}</p>
						</div>
					@endforeach
				</div>
			@endif

			<div class="mt-5 overflow-x-auto">
				<table class="w-full text-left text-sm">
					<thead class="border-b bg-gray-50 text-xs uppercase">
						<tr>
							<th class="p-2">Fecha</th>
							<th class="p-2">Tipo</th>
							<th class="p-2">Documento</th>
							<th class="p-2">Tercero</th>
							<th class="p-2 text-right">Total</th>
						</tr>
					</thead>
					<tbody>
						@forelse ($rows as $row)
							<tr class="border-b">
								<td class="p-2">{{ $row['date'] }}</td>
								<td class="p-2">{{ $row['type'] }}</td>
								<td class="p-2">{{ $row['document'] }}</td>
								<td class="p-2">{{ $row['third_party'] }}</td>
								<td class="p-2 text-right">${{ number_format($row['total'], 2) }}</td>
							</tr>
						@empty
							<tr>
								<td colspan="5" class="p-4 text-center text-gray-500">No hay información en el período.</td>
							</tr>
						@endforelse
					</tbody>
				</table>
			</div>
		</div>
	</div>
</x-app-layout>
