<x-app-layout>
	<x-slot name="header">
		<div class="flex flex-wrap items-center justify-between gap-3">
			<h2 class="text-xl font-bold text-gray-800">Estados financieros</h2>
			<a href="{{ route('reports.index') }}" class="rounded border px-3 py-2 text-xs">Volver a reportes</a>
		</div>
	</x-slot>

	<div class="min-h-screen bg-gray-50 p-5">
		<div class="mx-auto max-w-7xl space-y-5">
			<section class="rounded-xl bg-white p-5 shadow-sm">
				<p class="text-sm font-bold text-gray-800">{{ $report['company']->name }}</p>
				<p class="mt-1 text-xs text-gray-500">Las cifras se calculan con los comprobantes contables y las cuentas PUC de la empresa activa.</p>

				<form method="GET" action="{{ route('reports.financial-statements.index') }}" class="mt-4 grid gap-3 md:grid-cols-4">
					<div>
						<label for="from" class="mb-1 block text-xs font-semibold">Desde</label>
						<input id="from" type="date" name="from" value="{{ old('from', $report['from']) }}" class="w-full rounded border-gray-300 text-sm">
					</div>
					<div>
						<label for="to" class="mb-1 block text-xs font-semibold">Hasta</label>
						<input id="to" type="date" name="to" value="{{ old('to', $report['to']) }}" class="w-full rounded border-gray-300 text-sm">
					</div>
					<button class="self-end rounded bg-[#227c70] px-3 py-2 text-sm font-bold text-white">Consultar</button>
					<div class="flex flex-wrap items-end gap-2">
						<a href="{{ route('reports.financial-statements.excel', request()->query()) }}" class="rounded bg-emerald-600 px-3 py-2 text-xs font-bold text-white">Descargar Excel</a>
						<a href="{{ route('reports.financial-statements.pdf', request()->query()) }}" class="rounded bg-red-600 px-3 py-2 text-xs font-bold text-white">Descargar PDF</a>
					</div>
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
			</section>

			@include('reports.partials.financial-statements-content')
		</div>
	</div>
</x-app-layout>
