<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-[0.24em] text-[#d96b4c]">Reportes financieros</p>
                <h2 class="mt-1 text-2xl font-black tracking-tight text-[#192522]">Caja y bancos</h2>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('reports.cash-banks.excel', ['from' => $filters['from'], 'to' => $filters['to']] + ($selected ? ['method' => $selected->id] : [])) }}" class="rounded-xl bg-[#227c70] px-4 py-2.5 text-sm font-bold text-white transition hover:bg-[#1a5f55]">Descargar Excel</a>
                <a href="{{ route('reports.index') }}" class="rounded-xl border border-[#d7dfd8] bg-white px-4 py-2.5 text-sm font-bold text-[#227c70] transition hover:bg-[#f3f5f1]">Volver a reportes</a>
            </div>
        </div>
    </x-slot>

    <main class="min-h-screen bg-[#f3f5f1] px-4 py-8 sm:px-8">
        <div class="mx-auto max-w-7xl space-y-6">
            @if ($errors->any())
                <div role="alert" class="rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
            @endif

            <form method="GET" action="{{ route('reports.cash-banks') }}" class="flex flex-wrap items-end gap-3 rounded-2xl border border-[#d7dfd8] bg-white p-4 shadow-sm">
                @if ($selected)<input type="hidden" name="method" value="{{ $selected->id }}">@endif
                <label class="grid gap-1 text-xs font-bold text-[#52635b]">Desde
                    <input type="date" name="from" value="{{ $filters['from'] }}" class="rounded-lg border-[#cbd6cf] text-sm">
                </label>
                <label class="grid gap-1 text-xs font-bold text-[#52635b]">Hasta
                    <input type="date" name="to" value="{{ $filters['to'] }}" class="rounded-lg border-[#cbd6cf] text-sm">
                </label>
                <button class="rounded-lg bg-[#192522] px-4 py-2.5 text-sm font-bold text-white">Consultar</button>
            </form>

            <section aria-labelledby="cash-summary-title">
                <h3 id="cash-summary-title" class="mb-3 text-lg font-black text-[#192522]">Saldos por caja y banco</h3>
                @if (count($summary['rows']) === 0)
                    <p class="rounded-xl border border-[#d7dfd8] bg-white p-6 text-sm text-[#71807a]">Asocia formas de pago a una cuenta PUC en Administración para verlas aquí.</p>
                @else
                    <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                        @foreach ($summary['rows'] as $row)
                            <a href="{{ route('reports.cash-banks', ['from' => $filters['from'], 'to' => $filters['to'], 'method' => $row['id']]) }}"
                               class="rounded-2xl border bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md {{ $selected?->id === $row['id'] ? 'border-[#227c70] ring-2 ring-[#227c70]/20' : 'border-[#d7dfd8]' }}">
                                <p class="text-xs font-bold text-[#71807a]">{{ $row['account'] }}</p>
                                <p class="mt-1 text-base font-black text-[#192522]">{{ $row['name'] }}</p>
                                <p class="mt-3 text-2xl font-black {{ $row['closing'] >= 0 ? 'text-[#227c70]' : 'text-red-600' }}">${{ number_format($row['closing'], 2, ',', '.') }}</p>
                                <dl class="mt-3 grid grid-cols-3 gap-2 text-[11px] text-[#52635b]">
                                    <div><dt>Anterior</dt><dd class="font-bold">{{ number_format($row['opening'], 2, ',', '.') }}</dd></div>
                                    <div><dt>Ingresos</dt><dd class="font-bold">{{ number_format($row['debit'], 2, ',', '.') }}</dd></div>
                                    <div><dt>Egresos</dt><dd class="font-bold">{{ number_format($row['credit'], 2, ',', '.') }}</dd></div>
                                </dl>
                            </a>
                        @endforeach
                    </div>
                    <div class="mt-4">@include('reports.financial._table', ['result' => $summary])</div>
                @endif
            </section>

            @if ($selected && $movements)
                <section aria-labelledby="cash-movements-title">
                    <h3 id="cash-movements-title" class="mb-3 text-lg font-black text-[#192522]">Movimientos de {{ $selected->is_cash ? 'caja' : 'banco' }}: {{ $selected->name }}</h3>
                    @include('reports.financial._table', ['result' => $movements])
                </section>
            @endif
        </div>
    </main>
</x-app-layout>
