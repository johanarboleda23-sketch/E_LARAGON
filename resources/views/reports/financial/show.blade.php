<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-[0.24em] text-[#d96b4c]">Reportes financieros / {{ $definition['group'] }}</p>
                <h2 class="mt-1 text-2xl font-black tracking-tight text-[#192522]">{{ $result['title'] }}</h2>
                <p class="mt-1 text-xs font-semibold text-[#71807a]">{{ $result['subtitle'] }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('reports.financial.excel', ['report' => $key] + $query) }}" class="rounded-xl bg-[#227c70] px-4 py-2.5 text-sm font-bold text-white transition hover:bg-[#1a5f55]">Descargar Excel</a>
                <button type="button" onclick="window.print()" class="rounded-xl border border-[#d7dfd8] bg-white px-4 py-2.5 text-sm font-bold text-[#192522] transition hover:bg-[#f3f5f1]">Imprimir</button>
                <a href="{{ route('reports.index') }}" class="rounded-xl border border-[#d7dfd8] bg-white px-4 py-2.5 text-sm font-bold text-[#227c70] transition hover:bg-[#f3f5f1]">Volver a reportes</a>
            </div>
        </div>
    </x-slot>

    <main class="min-h-screen bg-[#f3f5f1] px-4 py-8 sm:px-8">
        <div class="mx-auto max-w-[1600px] space-y-5">
            @if ($errors->any())
                <div role="alert" class="rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
            @endif

            <form method="GET" action="{{ route('reports.financial.show', $key) }}" class="grid gap-3 rounded-2xl border border-[#d7dfd8] bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-6">
                @php $filterNames = $definition['filters']; @endphp
                @if (in_array('dates', $filterNames, true))
                    <label class="grid gap-1 text-xs font-bold text-[#52635b]">Desde
                        <input type="date" name="from" value="{{ $filters['from'] }}" class="rounded-lg border-[#cbd6cf] text-sm">
                    </label>
                @endif
                @if (in_array('dates', $filterNames, true) || in_array('as_of', $filterNames, true))
                    <label class="grid gap-1 text-xs font-bold text-[#52635b]">{{ in_array('as_of', $filterNames, true) ? 'Fecha de corte' : 'Hasta' }}
                        <input type="date" name="to" value="{{ $filters['to'] }}" class="rounded-lg border-[#cbd6cf] text-sm">
                    </label>
                @endif
                @if (in_array('accounts', $filterNames, true))
                    <label class="grid gap-1 text-xs font-bold text-[#52635b]">Cuenta desde
                        <input type="text" name="account_from" value="{{ $filters['account_from'] }}" placeholder="Ej: 1110" class="rounded-lg border-[#cbd6cf] text-sm">
                    </label>
                    <label class="grid gap-1 text-xs font-bold text-[#52635b]">Cuenta hasta
                        <input type="text" name="account_to" value="{{ $filters['account_to'] }}" placeholder="Igual a la inicial" class="rounded-lg border-[#cbd6cf] text-sm">
                    </label>
                @endif
                @if (in_array('third_party', $filterNames, true))
                    <label class="grid gap-1 text-xs font-bold text-[#52635b]">Tercero
                        <input type="text" name="third_party" value="{{ $filters['third_party'] }}" placeholder="Nombre o documento" class="rounded-lg border-[#cbd6cf] text-sm">
                    </label>
                @endif
                @if (in_array('item', $filterNames, true))
                    <label class="grid gap-1 text-xs font-bold text-[#52635b]">Producto
                        <input type="text" name="item" value="{{ $filters['item'] }}" placeholder="Nombre o código" class="rounded-lg border-[#cbd6cf] text-sm">
                    </label>
                @endif
                @if (in_array('credit_days', $filterNames, true))
                    <label class="grid gap-1 text-xs font-bold text-[#52635b]">Días de crédito
                        <input type="number" min="0" max="365" name="credit_days" value="{{ $filters['credit_days'] }}" class="rounded-lg border-[#cbd6cf] text-sm">
                    </label>
                @endif
                <button class="self-end rounded-lg bg-[#192522] px-4 py-2.5 text-sm font-bold text-white">Actualizar</button>
            </form>

            @if (in_array('credit_days', $definition['filters'], true))
                <p class="text-xs text-[#71807a]">Las facturas no guardan fecha de vencimiento: se calcula como fecha del documento más los días de crédito indicados. Los saldos iniciales usan su propio vencimiento.</p>
            @endif

            @include('reports.financial._table', ['result' => $result])
        </div>
    </main>
</x-app-layout>
