<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-[0.2em] text-[#d96b4c]">Reportes / Listado</p>
                <h2 class="mt-1 text-2xl font-black text-[#192522]">Reporte de impuestos</h2>
            </div>
            <a href="{{ route('reports.list') }}" class="rounded-lg border border-[#d7dfd8] bg-white px-4 py-2.5 text-sm font-bold text-[#227c70]">Listado de reportes</a>
        </div>
    </x-slot>

    <main class="min-h-[calc(100vh-65px)] bg-[#f3f5f1] px-4 py-8 sm:px-8">
        <div class="mx-auto max-w-7xl">
            <form method="GET" action="{{ route('reports.taxes') }}" class="rounded-lg border border-[#d7dfd8] bg-white p-5">
                <div class="grid gap-4 lg:grid-cols-12 lg:items-end">
                    <label class="grid gap-1 text-xs font-bold text-[#52635b] lg:col-span-3">DE
                        <select name="account_from" class="rounded-lg border-[#cbd6cf] text-sm">
                            <option value="">Primera cuenta</option>
                            @foreach ($accounts as $account)
                                <option value="{{ $account->id }}" @selected((string) request('account_from') === (string) $account->id)>{{ $account->code }} · {{ $account->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="grid gap-1 text-xs font-bold text-[#52635b] lg:col-span-3">HASTA
                        <select name="account_to" class="rounded-lg border-[#cbd6cf] text-sm">
                            <option value="">Última cuenta</option>
                            @foreach ($accounts as $account)
                                <option value="{{ $account->id }}" @selected((string) request('account_to') === (string) $account->id)>{{ $account->code }} · {{ $account->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="grid gap-1 text-xs font-bold text-[#52635b] lg:col-span-2">Período
                        <select id="tax-period" class="rounded-lg border-[#cbd6cf] text-sm">
                            <option value="custom">Rango personalizado</option>
                            <option value="year">Por año</option>
                            <option value="month">Por mes</option>
                            <option value="day">Por día</option>
                        </select>
                    </label>
                    <label class="grid gap-1 text-xs font-bold text-[#52635b] lg:col-span-1">Desde<input id="tax-from" type="date" name="from" value="{{ $from }}" class="rounded-lg border-[#cbd6cf] text-sm" required></label>
                    <label class="grid gap-1 text-xs font-bold text-[#52635b] lg:col-span-1">Hasta<input id="tax-to" type="date" name="to" value="{{ $to }}" class="rounded-lg border-[#cbd6cf] text-sm" required></label>
                    <button class="rounded-lg bg-[#227c70] px-4 py-2.5 text-sm font-bold text-white lg:col-span-2">Buscar</button>
                </div>
            </form>

            @if ($errors->any())
                <div role="alert" class="mt-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
            @endif

            <div class="mt-5 flex justify-end">
                <a href="{{ route('reports.taxes.excel', request()->query()) }}" class="rounded-lg bg-[#192522] px-4 py-2.5 text-sm font-bold text-white">Descargar Excel</a>
            </div>

            <div class="mt-4 overflow-x-auto rounded-lg border border-[#d7dfd8] bg-white">
                <table class="w-full min-w-[900px] text-left text-sm">
                    <thead class="bg-[#192522] text-xs uppercase tracking-wider text-white"><tr><th class="p-3">Fecha</th><th class="p-3">Comprobante</th><th class="p-3">Tercero</th><th class="p-3">Cuenta PUC</th><th class="p-3">Detalle</th><th class="p-3 text-right">Débito</th><th class="p-3 text-right">Crédito</th></tr></thead>
                    <tbody class="divide-y divide-[#e6ede8]">
                        @forelse ($rows as $row)
                            <tr><td class="p-3">{{ $row->date }}</td><td class="p-3">{{ $row->document }}</td><td class="p-3">{{ $row->third_party }}</td><td class="p-3">{{ $row->code }} · {{ $row->account }}</td><td class="p-3">{{ $row->detail }}</td><td class="p-3 text-right">${{ number_format((float) $row->debit, 2) }}</td><td class="p-3 text-right">${{ number_format((float) $row->credit, 2) }}</td></tr>
                        @empty
                            <tr><td colspan="7" class="p-8 text-center text-[#71807a]">No hay movimientos contables para los filtros seleccionados.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <script>
        document.getElementById('tax-period').addEventListener('change', (event) => {
            const today = new Date();
            const format = (date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
            const start = new Date(today.getFullYear(), today.getMonth(), today.getDate());
            const end = new Date(start);
            if (event.target.value === 'year') {
                start.setMonth(0, 1);
                end.setMonth(11, 31);
            } else if (event.target.value === 'month') {
                start.setDate(1);
                end.setMonth(end.getMonth() + 1, 0);
            }
            document.getElementById('tax-from').value = format(start);
            document.getElementById('tax-to').value = format(end);
        });
    </script>
</x-app-layout>