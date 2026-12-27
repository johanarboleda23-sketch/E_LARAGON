<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <div><p class="text-[11px] font-bold uppercase tracking-[0.24em] text-[#d96b4c]">Reportes financieros</p><h2 class="mt-1 text-2xl font-black text-[#192522]">Reportes auxiliares</h2></div>
            <a href="{{ route('reports.index') }}" class="rounded-lg border border-[#d7dfd8] bg-white px-4 py-2.5 text-sm font-bold text-[#227c70]">← Reportes</a>
        </div>
    </x-slot>

    <main class="min-h-[calc(100vh-65px)] bg-[#f3f5f1] px-4 py-8 sm:px-8">
        <div class="mx-auto max-w-7xl">
            <section class="rounded-lg bg-white p-5 shadow-sm">
                <form method="GET" action="{{ route('reports.auxiliary') }}" class="grid gap-3 md:grid-cols-4">
                    <label class="text-xs font-bold text-[#52635b]">Desde<input type="date" name="from" value="{{ $from }}" class="mt-1 w-full rounded-lg border-[#cbd6cf] text-sm"></label>
                    <label class="text-xs font-bold text-[#52635b]">Hasta<input type="date" name="to" value="{{ $to }}" class="mt-1 w-full rounded-lg border-[#cbd6cf] text-sm"></label>
                    <label class="text-xs font-bold text-[#52635b]">Informe
                        <select name="type" class="mt-1 w-full rounded-lg border-[#cbd6cf] text-sm">
                            <option value="all" @selected($type === 'all')>Todos los movimientos</option>
                            <option value="accounting" @selected($type === 'accounting')>Comprobantes detallados / movimientos PUC</option>
                            <option value="sales" @selected($type === 'sales')>Informe de ventas</option>
                            <option value="purchases" @selected($type === 'purchases')>Informe de compras</option>
                            <option value="payroll" @selected($type === 'payroll')>Informe de nómina</option>
                            <option value="third_parties" @selected($type === 'third_parties')>Informe detallado de terceros</option>
                            <option value="costs" @selected($type === 'costs')>Informe de costos y márgenes</option>
                            <option value="taxes" @selected($type === 'taxes')>Impuestos</option>
                        </select>
                    </label>
                    <button class="mt-auto rounded-lg bg-[#227c70] px-4 py-2.5 text-sm font-bold text-white">Consultar</button>

                    <label class="text-xs font-bold text-[#52635b]">Cuenta PUC desde
                        <input type="text" name="account_from" list="puc-options" value="{{ $accountFrom }}" placeholder="Código o nombre" class="mt-1 w-full rounded-lg border-[#cbd6cf] text-sm">
                    </label>
                    <label class="text-xs font-bold text-[#52635b]">Cuenta PUC hasta
                        <input type="text" name="account_to" list="puc-options" value="{{ $accountTo }}" placeholder="Código o nombre" class="mt-1 w-full rounded-lg border-[#cbd6cf] text-sm">
                    </label>
                    <label class="text-xs font-bold text-[#52635b]">Tercero o producto
                        <input type="text" name="third_party" value="{{ $thirdParty }}" placeholder="Nombre, documento o código" class="mt-1 w-full rounded-lg border-[#cbd6cf] text-sm">
                    </label>
                    <datalist id="puc-options">
                        @foreach ($accounts as $account)
                            <option value="{{ $account->code }} - {{ $account->name }}"></option>
                            <option value="{{ $account->code }}"></option>
                        @endforeach
                    </datalist>
                </form>
            </section>

            @if ($errors->any())
                <div role="alert" class="mt-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
            @endif

            <div class="mt-5 flex flex-wrap gap-2">
                <a href="{{ route('reports.excel', request()->query()) }}" class="rounded-lg bg-emerald-600 px-4 py-2.5 text-xs font-bold text-white">Descargar Excel</a>
                <a href="{{ route('reports.pdf', request()->query()) }}" target="_blank" class="rounded-lg border border-[#d7dfd8] bg-white px-4 py-2.5 text-xs font-bold text-[#192522]">Ver / guardar PDF</a>
            </div>

            <section class="mt-5 overflow-x-auto rounded-lg border border-[#d7dfd8] bg-white">
                <table class="w-full min-w-[760px] text-left text-sm">
                    <thead class="bg-[#192522] text-xs uppercase text-white"><tr><th class="p-3">Fecha</th><th class="p-3">Tipo</th><th class="p-3">Documento / código</th><th class="p-3">Tercero / concepto</th><th class="p-3 text-right">Valor / costo</th></tr></thead>
                    <tbody class="divide-y divide-[#e6ede8]">
                        @forelse ($rows as $row)
                            <tr><td class="p-3">{{ $row['date'] }}</td><td class="p-3">{{ $row['type'] }}</td><td class="p-3 font-semibold">{{ $row['document'] }}</td><td class="p-3">{{ $row['third_party'] }}</td><td class="p-3 text-right font-bold text-[#227c70]">${{ number_format($row['total'], 2, ',', '.') }}</td></tr>
                        @empty
                            <tr><td colspan="5" class="p-8 text-center text-[#71807a]">No hay información en las fechas seleccionadas.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </section>
        </div>
    </main>
</x-app-layout>
